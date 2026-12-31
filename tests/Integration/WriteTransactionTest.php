<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Integration;

use Maatify\ExchangeRates\Exception\ExchangeRatesCodeAlreadyExistsException;
use Maatify\ExchangeRates\Exception\ExchangeRatesStorageException;
use Maatify\ExchangeRates\Exception\ExchangeRatesTransactionException;
use Maatify\ExchangeRates\Provider\Management\Command\CreateProviderCommand;
use Maatify\ExchangeRates\Provider\Management\Command\UpdateProviderCommand;
use Maatify\ExchangeRates\Provider\Management\Service\ProviderCommandService;
use Maatify\ExchangeRates\Rate\Management\Command\CreateRateCommand;
use Maatify\ExchangeRates\Rate\Management\Command\UpdateRateCommand;
use Maatify\ExchangeRates\Rate\Management\Service\RateCommandService;
use Maatify\ExchangeRates\Tests\Integration\Support\InterruptedPdo;
use Maatify\ExchangeRates\Tests\Integration\Support\MariaDbTestCase;
use Maatify\Exceptions\Exception\MaatifyException;
use PHPUnit\Framework\Attributes\DataProvider;

/** Every write is complete by itself: it opens its transaction, ends it, and leaves nothing behind. */
final class WriteTransactionTest extends MariaDbTestCase
{
    private const int MISSING = 1000;

    /** @return array<string, array{\Closure(self): mixed, bool}> */
    public static function writes(): array
    {
        $services = [
            'ProviderCommandService::create'             => [static fn(self $test) => $test->providers()->create(new CreateProviderCommand('New', 'NEW', null))],
            'ProviderCommandService::update'             => [static fn(self $test) => $test->providers()->update(new UpdateProviderCommand(self::MISSING, 'New', null))],
            'ProviderCommandService::updateStatus'       => [static fn(self $test) => $test->providers()->updateStatus(self::MISSING, true)],
            'ProviderCommandService::updateDisplayOrder' => [static fn(self $test) => $test->providers()->updateDisplayOrder(self::MISSING, 1)],
            'ProviderCommandService::softDelete'         => [static fn(self $test) => $test->providers()->softDelete(self::MISSING)],
            'ProviderCommandService::restore'            => [static fn(self $test) => $test->providers()->restore(self::MISSING)],
            'RateCommandService::create'                 => [static fn(self $test) => $test->rates()->create(new CreateRateCommand(self::MISSING, 'USD', 'EGP', '48'))],
            'RateCommandService::updateRate'             => [static fn(self $test) => $test->rates()->updateRate(new UpdateRateCommand(self::MISSING, '48'))],
            'RateCommandService::updateStatus'           => [static fn(self $test) => $test->rates()->updateStatus(self::MISSING, true)],
            'RateCommandService::updateDisplayOrder'     => [static fn(self $test) => $test->rates()->updateDisplayOrder(self::MISSING, 1)],
            'RateCommandService::softDelete'             => [static fn(self $test) => $test->rates()->softDelete(self::MISSING)],
            'RateCommandService::restore'                => [static fn(self $test) => $test->rates()->restore(self::MISSING)],
        ];

        $all = [];
        foreach ($services as $name => [$write]) {
            $all[$name . ', opened by PDO'] = [$write, false];
            $all[$name . ', opened by SQL'] = [$write, true];
        }

        return $all;
    }

    public function testTheListOfWritesIsComplete(): void
    {
        $expected = [];
        foreach ([ProviderCommandService::class, RateCommandService::class] as $service) {
            foreach ((new \ReflectionClass($service))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                if (! $method->isConstructor()) {
                    $expected[] = $method->getDeclaringClass()->getShortName() . '::' . $method->getName();
                }
            }
        }

        self::assertEqualsCanonicalizing(
            $expected,
            array_values(array_unique(array_map(static fn(string $name): string => explode(',', $name)[0], array_keys(self::writes())))),
        );
    }

    /**
     * The rows do not exist, so a write that looked at the data first would answer "not found".
     * The transaction of the caller stays open, with what the caller wrote in it.
     *
     * @param \Closure(self): mixed $write
     */
    #[DataProvider('writes')]
    public function testAWriteIsRefusedInsideATransactionOfTheCaller(\Closure $write, bool $bySql): void
    {
        $provider = $this->provider('ECB');
        $bySql ? $this->pdo->exec('START TRANSACTION') : $this->pdo->beginTransaction();
        $this->pdo->exec("UPDATE `maa_er_providers` SET `name` = 'Written by the caller'");

        try {
            $write($this);
            self::fail('The write was accepted.');
        } catch (ExchangeRatesTransactionException $e) {
            self::assertSame(
                'ExchangeRates: a transaction is already open on this connection. This write opens and commits its own, so commit or roll back first, or write through ExchangeRatesInTransaction.',
                $e->getMessage(),
            );
        }

        self::assertTrue($this->pdo->inTransaction());
        $bySql ? $this->pdo->exec('COMMIT') : $this->pdo->commit();
        self::assertSame('Written by the caller', $this->providerQueries()->getById($provider)->name);
        self::assertSame(1, $this->countRows('maa_er_providers'));
        self::assertSame(0, $this->countRows('maa_er_rates'));
    }

    /**
     * The writes that change an order wait for each other. One that waits too long gives up, and can be sent
     * again. One inside a transaction of the caller is refused at once, without waiting.
     */
    public function testAWriteThatWaitsTooLongForTheOrderGivesUp(): void
    {
        $second  = $this->newConnection();
        $first   = $this->newConnection([], InterruptedPdo::class);
        $refusal = null;
        $waited  = 0;
        $atOnce  = [];
        $first->runBefore('INSERT INTO `maa_er_providers`', function () use ($second, &$refusal, &$waited, &$atOnce): void {
            $started = hrtime(true);
            try {
                $this->rates($second)->updateDisplayOrder(self::MISSING, 1);
            } catch (ExchangeRatesStorageException $e) {
                $refusal = $e;
            }
            $waited = (hrtime(true) - $started) / 1e9;

            $second->beginTransaction();
            foreach ([$this->rates($second), $this->providers($second)] as $service) {
                try {
                    $service->updateDisplayOrder(self::MISSING, 1);
                } catch (MaatifyException $e) {
                    $atOnce[] = $e::class;
                }
            }
            $second->rollBack();
        });

        $this->providers($first)->create(new CreateProviderCommand('First', 'FIRST', null));

        self::assertInstanceOf(ExchangeRatesStorageException::class, $refusal);
        self::assertSame('ExchangeRates: the display order is being changed by another write. Try again.', $refusal->getMessage());
        self::assertTrue($refusal->isRetryable());
        self::assertGreaterThan(4, $waited);
        self::assertLessThan(20, $waited, 'The wait is 5 seconds. The rest is room for a slow machine.');
        self::assertSame([ExchangeRatesTransactionException::class, ExchangeRatesTransactionException::class], $atOnce);
        self::assertFalse($second->inTransaction());

        $this->providers($second)->create(new CreateProviderCommand('Second', 'SECOND', null));
        self::assertSame(2, $this->providerQueries()->getByCode('SECOND')->displayOrder);
    }

    /** @return array<string, array{\Exception}> */
    public static function failures(): array
    {
        return [
            'an error of the database'           => [new \PDOException('SQLSTATE[HY000]: General error: 2006 MySQL server has gone away')],
            'a warning made into an exception'   => [new \ErrorException('MySQL server has gone away')],
        ];
    }

    /** The write is saved before the lock is given back, so a failure there must not hide its result. */
    #[DataProvider('failures')]
    public function testAWriteStandsWhenItsLockCannotBeGivenBack(\Exception $failure): void
    {
        $connection = $this->newConnection([], InterruptedPdo::class);
        $asked      = false;
        $connection->runBefore('RELEASE_LOCK', static function () use ($failure, &$asked): never {
            $asked = true;
            throw $failure;
        });

        try {
            $id = $this->providers($connection)->create(new CreateProviderCommand('New', 'NEW', null));
        } finally {
            // A debugger may keep the connection open, and the lock with it, for the tests after this one.
            $connection->exec('DO RELEASE_ALL_LOCKS()');
        }

        self::assertTrue($asked);
        self::assertSame($id, $this->providerQueries()->getByCode('NEW')->id);
    }

    /** A connection may live for days. What a write locks is free as soon as it ends, also when it fails. */
    public function testNothingStaysLockedAfterAWrite(): void
    {
        $provider = $this->provider('ECB');
        $rate     = $this->rate($provider, 'USD', 'EGP', '48');
        $this->providers()->updateDisplayOrder($provider, 1);
        try {
            $this->provider('ECB');
            self::fail('The duplicate was accepted.');
        } catch (ExchangeRatesCodeAlreadyExistsException) {
        }
        self::assertFalse($this->pdo->inTransaction());

        $second = $this->newConnection();
        $second->exec('SET SESSION innodb_lock_wait_timeout = 0');
        $this->rates($second)->updateRate(new UpdateRateCommand($rate, '49'));
        $this->providers($second)->create(new CreateProviderCommand('New', 'NEW', null));
        $this->providers($second)->softDelete($provider);

        self::assertNotNull($this->providerQueries()->getById($provider)->deletedAt);
        self::assertSame(2, $this->providerQueries()->getByCode('NEW')->displayOrder);
    }
}
