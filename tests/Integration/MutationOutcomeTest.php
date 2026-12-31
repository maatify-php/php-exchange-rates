<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Integration;

use Maatify\ExchangeRates\Exception\ExchangeRatesCodeAlreadyExistsException;
use Maatify\ExchangeRates\Exception\ExchangeRatesExceptionInterface;
use Maatify\ExchangeRates\Exception\ExchangeRatesNotFoundException;
use Maatify\ExchangeRates\Provider\Management\Command\UpdateProviderCommand;
use Maatify\ExchangeRates\Rate\Management\Command\CreateRateCommand;
use Maatify\ExchangeRates\Rate\Management\Command\UpdateRateCommand;
use Maatify\ExchangeRates\Tests\Integration\Support\MariaDbTestCase;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What a write answers when it changes nothing, and when the database refuses it.
 * "Not found" is said only of a row that is missing or deleted.
 */
final class MutationOutcomeTest extends MariaDbTestCase
{
    /** @return array<string, array{\Closure(self, int, int): void}> */
    public static function savesOfTheStoredState(): array
    {
        return [
            'provider, same values'      => [static fn(self $test, int $provider) => $test->providers()->update(new UpdateProviderCommand($provider, 'Europe bank', null))],
            'provider, already active'   => [static fn(self $test, int $provider) => $test->providers()->updateStatus($provider, true)],
            'rate, already active'       => [static fn(self $test, int $provider, int $rate) => $test->rates()->updateStatus($rate, true)],
        ];
    }

    /** @param \Closure(self, int, int): void $save */
    #[DataProvider('savesOfTheStoredState')]
    public function testSavingTheStoredStateSucceedsAndChangesNothing(\Closure $save): void
    {
        $provider = $this->provider('ECB', 'Europe bank');
        $rate     = $this->rate($provider, 'USD', 'EGP', '48');
        $before   = [$this->providerQueries()->getById($provider), $this->rateQueries()->getById($rate)];

        $save($this, $provider, $rate);

        self::assertEquals($before, [$this->providerQueries()->getById($provider), $this->rateQueries()->getById($rate)]);
        self::assertNull($before[0]->updatedAt);
        self::assertFalse($this->pdo->inTransaction());
    }

    public function testStoppingWhatIsAlreadyStoppedSucceeds(): void
    {
        $provider = $this->provider('ECB');
        $rate     = $this->rate($provider, 'USD', 'EGP', '48');

        for ($i = 0; $i < 2; $i++) {
            $this->rates()->updateStatus($rate, false);
            $this->providers()->updateStatus($provider, false);
        }

        self::assertFalse($this->rateQueries()->getById($rate)->isActive);
        self::assertFalse($this->providerQueries()->getById($provider)->isActive);
    }

    /** @return array<string, array{string}> */
    public static function values(): array
    {
        return ['its own value' => ['48'], 'another value' => ['49']];
    }

    #[DataProvider('values')]
    public function testADeletedRateIsNotFoundWhateverValueIsSent(string $value): void
    {
        $rate = $this->rate($this->provider('ECB'), 'USD', 'EGP', '48');
        $this->rates()->softDelete($rate);

        try {
            $this->rates()->updateRate(new UpdateRateCommand($rate, $value));
            self::fail('The deleted rate was accepted.');
        } catch (ExchangeRatesNotFoundException $e) {
            self::assertSame("ExchangeRates: record with id [{$rate}] not found.", $e->getMessage());
        }
        self::assertCount(1, $this->historyOf($rate));
    }

    /** @return array<string, array{int}> */
    public static function missingProviders(): array
    {
        return [
            'never created'                    => [1000],
            'the largest id of the column'     => [4294967295],
            'larger than the column can hold'  => [4294967296],
            'the largest integer of PHP'       => [PHP_INT_MAX],
        ];
    }

    #[DataProvider('missingProviders')]
    public function testTheRepositoryReportsAMissingProviderAsNotFound(int $provider): void
    {
        try {
            $this->rateRepository()->create(new CreateRateCommand($provider, 'USD', 'EGP', '48'));
            self::fail('The missing provider was accepted.');
        } catch (ExchangeRatesNotFoundException $e) {
            self::assertSame("ExchangeRates: record with id [{$provider}] not found.", $e->getMessage());
        }
        self::assertFalse($this->pdo->inTransaction());
    }

    public function testADuplicateKeepsTheDatabaseErrorThatProvesIt(): void
    {
        $provider = $this->provider('ECB');
        $this->rate($provider, 'USD', 'EGP', '48');

        foreach ([fn() => $this->provider('ECB'), fn() => $this->rate($provider, 'USD', 'EGP', '49')] as $create) {
            try {
                $create();
                self::fail('The duplicate was accepted.');
            } catch (ExchangeRatesCodeAlreadyExistsException $e) {
                $previous = $e->getPrevious();
                self::assertInstanceOf(PDOException::class, $previous);
                self::assertSame(1062, $previous->errorInfo[1] ?? null);
            }
        }
    }

    /** @return array<string, array{string, \Closure(self, int): int}> */
    public static function creations(): array
    {
        return [
            'provider' => ['maa_er_providers', static fn(self $test) => $test->provider('CBE')],
            'rate'     => ['maa_er_rates', static fn(self $test, int $provider) => $test->rate($provider, 'USD', 'EGP', '48')],
        ];
    }

    /**
     * SQLSTATE 23000 covers every constraint, so it does not prove a duplicate.
     *
     * @param \Closure(self, int): int $create
     */
    #[DataProvider('creations')]
    public function testAnotherConstraintFailureIsNotCalledADuplicate(string $table, \Closure $create): void
    {
        $provider = $this->provider('ECB');
        $this->pdo->exec(
            "CREATE TRIGGER `refuse_write` BEFORE INSERT ON `{$table}` FOR EACH ROW"
            . " SIGNAL SQLSTATE '23000' SET MYSQL_ERRNO = 4025, MESSAGE_TEXT = 'another constraint'",
        );

        try {
            $create($this, $provider);
            self::fail('The write was not refused.');
        } catch (PDOException $e) {
            self::assertNotInstanceOf(ExchangeRatesExceptionInterface::class, $e);
            self::assertStringContainsString('another constraint', $e->getMessage());
        } finally {
            $this->allow();
        }
        self::assertFalse($this->pdo->inTransaction());
    }

    /** The largest values the commands accept are stored whole, so no accepted value ends in a database error. */
    public function testTheLargestAcceptedValuesAreStored(): void
    {
        $description = str_repeat('ب', 32767) . 'a';
        $provider    = $this->provider('ECB');
        $this->providers()->update(new UpdateProviderCommand($provider, str_repeat('ب', 100), $description));
        $rate = $this->rate($provider, 'USD', 'EGP', '000099999999999999.9999999999', '0001-01-01 00:00:00');
        // A moment may not be in the future, so the latest one the column holds is accepted once it is now.
        $this->clock->moveTo('9999-12-31 23:59:59');
        $this->rates()->updateRate(new UpdateRateCommand($rate, '1', '9999-12-31 23:59:59'));

        self::assertSame($description, $this->providerQueries()->getById($provider)->description);
        self::assertSame([
            ['99999999999999.9999999999', '0001-01-01 00:00:00'],
            ['1.0000000000', '9999-12-31 23:59:59'],
        ], $this->historyOf($rate));
    }
}
