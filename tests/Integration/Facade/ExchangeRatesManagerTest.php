<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Integration\Facade;

use DateTimeImmutable;
use DateTimeZone;
use Maatify\ExchangeRates\Enum\RateUpdateResultEnum;
use Maatify\ExchangeRates\Exception\ExchangeRatesCodeAlreadyExistsException;
use Maatify\ExchangeRates\Exception\ExchangeRatesConflictException;
use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;
use Maatify\ExchangeRates\Exception\ExchangeRatesNotFoundException;
use Maatify\ExchangeRates\Exception\ExchangeRatesTransactionException;
use Maatify\ExchangeRates\Facade\ExchangeRates;
use Maatify\ExchangeRates\Facade\ExchangeRatesManager;
use Maatify\ExchangeRates\Tests\Integration\Support\InterruptedPdo;
use Maatify\ExchangeRates\Tests\Integration\Support\MariaDbTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** The writing facade: every call is complete by itself and names things by their codes (ER-DEC-007). */
final class ExchangeRatesManagerTest extends MariaDbTestCase
{
    public function testTheFirstScriptOfABeginner(): void
    {
        $manager = $this->manager();
        $manager->addProvider('ecb', 'European Central Bank');
        self::assertSame(RateUpdateResultEnum::CurrentChanged, $manager->setRate('ECB', 'USD', 'EGP', '48.756'));

        self::assertSame('492.44', ExchangeRates::fromPdo($this->pdo, $this->clock)->convert('10.10', 'USD', 'EGP'));
    }

    public function testWithoutAClockTheTimeIsUtc(): void
    {
        $manager = ExchangeRatesManager::fromPdo($this->pdo);
        $manager->addProvider('ECB', 'European Central Bank');
        $before = gmdate('Y-m-d H:i:s');
        $manager->setRate('ECB', 'USD', 'EGP', '48');
        $after = gmdate('Y-m-d H:i:s');

        $recorded = $this->historyOf($this->rateId('ECB', 'USD', 'EGP'))[0][1];
        self::assertGreaterThanOrEqual($before, $recorded);
        self::assertLessThanOrEqual($after, $recorded);
    }

    public function testSetRateFollowsTheRulesOfTheCurrentRate(): void
    {
        $manager = $this->manager();
        $manager->addProvider('ECB', 'European Central Bank');
        $manager->setRate('ECB', 'USD', 'EGP', '48', $this->utc('2026-03-01 00:00:00'));
        $rate = $this->rateId('ECB', 'USD', 'EGP');

        self::assertSame(RateUpdateResultEnum::HistoryOnly, $manager->setRate('ECB', 'USD', 'EGP', '47', $this->utc('2026-02-01 00:00:00')));
        self::assertSame(RateUpdateResultEnum::CurrentChanged, $manager->setRate('ecb', 'usd', 'egp', '49', new DateTimeImmutable('2026-03-02 02:00:00', new DateTimeZone('+02:00'))));
        // The same value without a moment is not a conflict here: it says that the value still holds now.
        self::assertSame(RateUpdateResultEnum::CurrentConfirmed, $manager->setRate('ECB', 'USD', 'EGP', '49'));

        self::assertSame('49.0000000000', $this->rateQueries()->getById($rate)->rate);
        self::assertSame(
            [
                ['48.0000000000', '2026-03-01 00:00:00'],
                ['47.0000000000', '2026-02-01 00:00:00'],
                ['49.0000000000', '2026-03-02 00:00:00'],
                ['49.0000000000', self::NOW],
            ],
            $this->historyOf($rate),
        );
        // Again in the same second, nothing is added.
        self::assertSame(RateUpdateResultEnum::CurrentConfirmed, $manager->setRate('ECB', 'USD', 'EGP', '49'));
        self::assertCount(4, $this->historyOf($rate));
    }

    public function testAMomentToComeIsRefused(): void
    {
        $manager = $this->manager();
        $manager->addProvider('ECB', 'European Central Bank');

        try {
            $manager->setRate('ECB', 'USD', 'EGP', '48', $this->utc('2026-03-10 12:00:01'));
            self::fail('A moment to come was accepted.');
        } catch (ExchangeRatesInvalidArgumentException) {
        }
        self::assertSame(0, $this->countRows('maa_er_rates'));
    }

    public function testAddingAProviderTwiceSaysWhetherTheFirstIsDeleted(): void
    {
        $manager = $this->manager();
        $manager->addProvider('ECB', 'European Central Bank');

        self::assertSame(
            'ExchangeRates: provider code [ECB] already exists.',
            $this->refusalOf(static fn() => $manager->addProvider('ecb', 'Again'), ExchangeRatesCodeAlreadyExistsException::class),
        );
        $manager->deleteProvider('ECB');
        self::assertSame(
            'ExchangeRates: provider code [ECB] belongs to a deleted provider. Bring it back with restoreProvider().',
            $this->refusalOf(static fn() => $manager->addProvider('ECB', 'Again'), ExchangeRatesCodeAlreadyExistsException::class),
        );
    }

    public function testADisabledProviderKeepsSavingItsRatesButTakesNoNewPair(): void
    {
        $manager = $this->manager();
        $manager->addProvider('ECB', 'European Central Bank');
        $manager->setRate('ECB', 'USD', 'EGP', '48');
        $manager->disableProvider('ECB');
        $manager->disableProvider('ECB');

        $this->clock->moveTo('2026-03-10 13:00:00');
        self::assertSame(RateUpdateResultEnum::CurrentChanged, $manager->setRate('ECB', 'USD', 'EGP', '49'));
        self::assertNull($this->read()->currentRate('USD', 'EGP'));
        self::assertSame(
            'ExchangeRates: provider [ECB] is disabled. Enable it with enableProvider() before adding a new pair.',
            $this->refusalOf(static fn() => $manager->setRate('ECB', 'USD', 'SAR', '3.75'), ExchangeRatesConflictException::class),
        );

        $manager->enableProvider('ECB');
        self::assertSame('49.0000000000', $this->read()->currentRate('USD', 'EGP'));
    }

    public function testADeletedProviderTakesNothingUntilItIsRestored(): void
    {
        $manager = $this->manager();
        $manager->addProvider('ECB', 'European Central Bank');
        $manager->addProvider('FEED', 'Feed');
        $manager->setRate('ECB', 'USD', 'EGP', '48');
        $manager->deleteProvider('ECB');
        $manager->deleteProvider('ECB');

        $deleted = 'ExchangeRates: provider [ECB] is deleted. Bring it back with restoreProvider() first.';
        self::assertSame($deleted, $this->refusalOf(static fn() => $manager->setRate('ECB', 'USD', 'EGP', '49'), ExchangeRatesConflictException::class));
        self::assertSame($deleted, $this->refusalOf(static fn() => $manager->disableProvider('ECB'), ExchangeRatesConflictException::class));
        self::assertSame($deleted, $this->refusalOf(static fn() => $manager->enableProvider('ECB'), ExchangeRatesConflictException::class));
        $this->refusalOf(static fn() => $manager->restoreRate('ECB', 'USD', 'EGP'), ExchangeRatesConflictException::class);

        $manager->restoreProvider('ECB');
        $manager->restoreProvider('ECB');
        $provider = $this->providerQueries()->getByCode('ECB');
        self::assertFalse($provider->isActive);
        self::assertSame(3, $provider->displayOrder);
    }

    public function testADeletedRateTakesNothingUntilItIsRestored(): void
    {
        $manager = $this->manager();
        $manager->addProvider('ECB', 'European Central Bank');
        $manager->setRate('ECB', 'USD', 'EGP', '48');
        $manager->setRate('ECB', 'EUR', 'EGP', '52');
        $manager->disableRate('ECB', 'USD', 'EGP');
        $manager->disableRate('ECB', 'USD', 'EGP');
        self::assertNull($this->read()->currentRate('USD', 'EGP'));
        $manager->enableRate('ECB', 'USD', 'EGP');

        $manager->deleteRate('ECB', 'USD', 'EGP');
        $manager->deleteRate('ECB', 'USD', 'EGP');
        $deleted = 'ExchangeRates: the rate from USD to EGP of provider [ECB] is deleted. Bring it back with restoreRate() first.';
        self::assertSame($deleted, $this->refusalOf(static fn() => $manager->setRate('ECB', 'USD', 'EGP', '49'), ExchangeRatesConflictException::class));
        self::assertSame($deleted, $this->refusalOf(static fn() => $manager->disableRate('ECB', 'USD', 'EGP'), ExchangeRatesConflictException::class));
        self::assertSame($deleted, $this->refusalOf(static fn() => $manager->enableRate('ECB', 'USD', 'EGP'), ExchangeRatesConflictException::class));

        $manager->restoreRate('ECB', 'USD', 'EGP');
        $manager->restoreRate('ECB', 'USD', 'EGP');
        $rate = $this->rateQueries()->getById($this->rateId('ECB', 'USD', 'EGP'));
        self::assertNull($rate->deletedAt);
        self::assertFalse($rate->isActive);
        self::assertSame(3, $rate->displayOrder);
    }

    public function testWhatDoesNotExistIsSaidByName(): void
    {
        $manager = $this->manager();
        $manager->addProvider('ECB', 'European Central Bank');

        $noProvider = 'ExchangeRates: provider [NOPE] does not exist. Add it with ExchangeRatesManager::addProvider() first.';
        foreach ([
            static fn() => $manager->setRate('nope', 'USD', 'EGP', '48'),
            static fn() => $manager->disableProvider('NOPE'),
            static fn() => $manager->deleteProvider('NOPE'),
            static fn() => $manager->restoreProvider('NOPE'),
            static fn() => $manager->disableRate('NOPE', 'USD', 'EGP'),
        ] as $call) {
            self::assertSame($noProvider, $this->refusalOf($call, ExchangeRatesNotFoundException::class));
        }

        $noRate = 'ExchangeRates: provider [ECB] has no rate from USD to EGP. Set one with setRate() first.';
        foreach ([
            static fn() => $manager->disableRate('ECB', 'USD', 'EGP'),
            static fn() => $manager->enableRate('ECB', 'USD', 'EGP'),
            static fn() => $manager->deleteRate('ECB', 'USD', 'EGP'),
            static fn() => $manager->restoreRate('ECB', 'USD', 'EGP'),
        ] as $call) {
            self::assertSame($noRate, $this->refusalOf($call, ExchangeRatesNotFoundException::class));
        }
    }

    public function testBadInputIsRefusedBeforeTheDataIsRead(): void
    {
        $manager = $this->manager();

        foreach ([
            static fn() => $manager->setRate('NOPE', 'USD', 'EGP', '-1'),
            static fn() => $manager->setRate('NOPE', 'US', 'EGP', '48'),
            static fn() => $manager->setRate('NOPE', 'USD', 'USD', '48'),
            static fn() => $manager->disableRate('NOPE', 'USD', 'EGPP'),
            static fn() => $manager->deleteProvider(' '),
            static fn() => $manager->addProvider('ECB', ' '),
        ] as $call) {
            $this->refusalOf($call, ExchangeRatesInvalidArgumentException::class);
        }
    }

    /** @return array<string, array{\Closure(ExchangeRatesManager): mixed}> */
    public static function writes(): array
    {
        return [
            'addProvider'     => [static fn(ExchangeRatesManager $m) => $m->addProvider('NEW', 'New')],
            'disableProvider' => [static fn(ExchangeRatesManager $m) => $m->disableProvider('ECB')],
            'enableProvider'  => [static fn(ExchangeRatesManager $m) => $m->enableProvider('ECB')],
            'deleteProvider'  => [static fn(ExchangeRatesManager $m) => $m->deleteProvider('ECB')],
            'restoreProvider' => [static fn(ExchangeRatesManager $m) => $m->restoreProvider('ECB')],
            'setRate'         => [static fn(ExchangeRatesManager $m) => $m->setRate('ECB', 'USD', 'EGP', '49')],
            'disableRate'     => [static fn(ExchangeRatesManager $m) => $m->disableRate('ECB', 'USD', 'EGP')],
            'enableRate'      => [static fn(ExchangeRatesManager $m) => $m->enableRate('ECB', 'USD', 'EGP')],
            'deleteRate'      => [static fn(ExchangeRatesManager $m) => $m->deleteRate('ECB', 'USD', 'EGP')],
            'restoreRate'     => [static fn(ExchangeRatesManager $m) => $m->restoreRate('ECB', 'USD', 'EGP')],
        ];
    }

    /** @param \Closure(ExchangeRatesManager): mixed $write */
    #[DataProvider('writes')]
    public function testAWriteInsideATransactionNamesTheFacadeForIt(\Closure $write): void
    {
        $manager = $this->manager();
        $manager->addProvider('ECB', 'European Central Bank');
        $manager->setRate('ECB', 'USD', 'EGP', '48');
        $before = $this->everything();
        $this->pdo->beginTransaction();

        self::assertSame(
            'ExchangeRates: a transaction is already open on this connection. This write opens and commits its own, so commit or roll back first, or write through ExchangeRatesInTransaction.',
            $this->refusalOf(static fn() => $write($manager), ExchangeRatesTransactionException::class),
        );

        self::assertTrue($this->pdo->inTransaction());
        self::assertSame($before, $this->everything());
        $this->pdo->rollBack();
    }

    public function testTheListOfWritesIsComplete(): void
    {
        $methods = [];
        foreach ((new \ReflectionClass(ExchangeRatesManager::class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if (! $method->isStatic()) {
                $methods[] = $method->getName();
            }
        }

        self::assertEqualsCanonicalizing(array_keys(self::writes()), $methods);
    }

    public function testAWriteRefusedInsideATransactionDoesNotWaitForTheOrder(): void
    {
        $manager = $this->manager();
        $holder  = $this->newConnection();
        $this->holdTheOrder($holder);
        $this->pdo->beginTransaction();

        foreach ([static fn() => $manager->addProvider('ECB', 'ECB'), static fn() => $manager->restoreProvider('ECB')] as $write) {
            $this->refusalOf($write, ExchangeRatesTransactionException::class);
        }
        $this->pdo->rollBack();
        // A named lock lives as long as its connection, so it is given back here.
        $holder->exec('DO RELEASE_LOCK(' . self::ORDER_LOCK . ')');
    }

    public function testAWriteThatChangesTheOrderHoldsItsLockUntilItIsSaved(): void
    {
        $connection = $this->newConnection([], InterruptedPdo::class);
        $other      = $this->newConnection();
        $manager    = ExchangeRatesManager::fromPdo($connection, $this->clock);
        $manager->addProvider('ECB', 'European Central Bank');
        $manager->deleteProvider('ECB');

        foreach ([static fn() => $manager->addProvider('FEED', 'Feed'), static fn() => $manager->restoreProvider('ECB')] as $write) {
            $free = null;
            $connection->runBeforeTheCommit(function () use ($other, &$free): void {
                $free = $this->theOrderIsFree($other);
            });
            $write();
            self::assertFalse($free);
            self::assertTrue($this->theOrderIsFree($other));
        }
    }

    public function testNothingStaysLockedAfterAWrite(): void
    {
        $manager = $this->manager();
        $manager->addProvider('ECB', 'European Central Bank');
        $manager->setRate('ECB', 'USD', 'EGP', '48');
        $this->refusalOf(static fn() => $manager->addProvider('ECB', 'Again'), ExchangeRatesCodeAlreadyExistsException::class);
        $manager->deleteProvider('ECB');
        $manager->restoreProvider('ECB');

        $other = $this->newConnection();
        self::assertTrue($this->theOrderIsFree($other));
        self::assertFalse($this->pdo->inTransaction());
        self::assertSame(1, $other->exec('UPDATE `maa_er_providers` SET `name` = \'Free\''));
    }

    public function testTwoScriptsThatAddTheSamePairBothSucceed(): void
    {
        $this->manager()->addProvider('ECB', 'European Central Bank');
        $holder = $this->newConnection();
        $holder->beginTransaction();
        $held = $holder->query('SELECT `id` FROM `maa_er_providers` FOR UPDATE');
        self::assertNotFalse($held);
        $held->closeCursor();

        $first  = $this->newWriter('REPEATABLE READ');
        $second = $this->newWriter('REPEATABLE READ');
        $first->begin([['manager', 'setRate', 'ECB', 'USD', 'EGP', '48']]);
        $second->begin([['manager', 'setRate', 'ECB', 'USD', 'EGP', '49']]);
        self::assertTrue($this->isHeldByALock($first));
        self::assertTrue($this->isHeldByALock($second));
        $holder->commit();

        self::assertSame(['done'], $first->answers());
        self::assertSame(['done'], $second->answers());
        self::assertSame(1, $this->countRows('maa_er_rates'));
        self::assertSame(2, $this->countRows('maa_er_rate_history'));
    }

    public function testAWriteThatLosesADeadlockIsRepeated(): void
    {
        $manager = $this->manager();
        $manager->addProvider('ECB', 'European Central Bank');
        $manager->setRate('ECB', 'USD', 'EGP', '48');
        $writer = $this->newWriter('REPEATABLE READ');
        $other  = $this->newConnection();
        $other->beginTransaction();
        // The transaction with fewer changes is the one InnoDB undoes.
        for ($i = 0; $i < 50; $i++) {
            $other->exec("UPDATE `maa_er_rates` SET `rate` = 48 + {$i}");
        }
        $writer->begin([['manager', 'disableRate', 'ECB', 'USD', 'EGP']]);
        self::assertTrue($this->isHeldByALock($writer), 'The write does not wait for the rate.');

        $other->exec("UPDATE `maa_er_providers` SET `name` = 'Changed meanwhile'");
        $other->commit();

        self::assertSame(['done'], $writer->answers());
        self::assertFalse($this->rateQueries()->getById($this->rateId('ECB', 'USD', 'EGP'))->isActive);
    }

    /** @return array<string, array{non-empty-list<string>, bool, string}> */
    public static function writesThatTakeTheOrder(): array
    {
        return [
            // The add locks the end of the list, so a row put there closes the circle.
            'add'     => [['addProvider', 'NEW', 'New'], false, "INSERT INTO `maa_er_providers` (`name`, `code`, `display_order`) VALUES ('Other', 'OTHER', 9)"],
            // The restore locks the row of ECB before it reads the end of the list.
            'restore' => [['restoreProvider', 'ECB'], true, "UPDATE `maa_er_providers` SET `description` = 'Meanwhile' WHERE `code` = 'ECB'"],
        ];
    }

    /**
     * InnoDB ends a deadlock by undoing one of the two transactions. A write of the manager that lost starts again,
     * also one that holds the lock on the order.
     *
     * @param non-empty-list<string> $write
     */
    #[DataProvider('writesThatTakeTheOrder')]
    public function testAWriteThatTakesTheOrderAndLosesADeadlockIsRepeated(array $write, bool $deleteFirst, string $closing): void
    {
        $this->manager()->addProvider('ECB', 'European Central Bank');
        $this->manager()->addProvider('FEED', 'Feed');
        if ($deleteFirst) {
            $this->manager()->deleteProvider('ECB');
        }
        $writer = $this->newWriter('REPEATABLE READ');
        $other  = $this->newConnection();
        $before = $this->deadlocks();
        $other->beginTransaction();
        // The transaction with fewer changes is the one InnoDB undoes.
        for ($i = 0; $i < 50; $i++) {
            $other->exec("UPDATE `maa_er_providers` SET `description` = 'Text {$i}' WHERE `code` = 'FEED'");
        }
        $writer->begin([['manager', ...$write]]);
        self::assertTrue($this->isHeldByALock($writer), $write[0] . ' does not wait for the row of FEED.');

        $other->exec($closing);
        $other->commit();

        self::assertSame(['done'], $writer->answers());
        self::assertSame($before + 1, $this->deadlocks());
    }

    public function testBadInputIsRefusedWhileAnotherWriteHoldsTheOrder(): void
    {
        $manager = $this->manager();
        $holder  = $this->newConnection();
        $this->holdTheOrder($holder);

        foreach ([static fn() => $manager->addProvider('ECB', ' '), static fn() => $manager->restoreProvider(' ')] as $write) {
            $this->refusalOf($write, ExchangeRatesInvalidArgumentException::class);
        }
        $holder->exec('DO RELEASE_LOCK(' . self::ORDER_LOCK . ')');
    }

    private const string ORDER_LOCK = "CONCAT('maa_er.display_order.', MD5(LOWER(DATABASE())))";

    private function holdTheOrder(\PDO $connection): void
    {
        $taken = $connection->query('SELECT GET_LOCK(' . self::ORDER_LOCK . ', 0)');
        self::assertNotFalse($taken);
        self::assertSame(1, (int) $taken->fetchColumn());
    }

    private function theOrderIsFree(\PDO $connection): bool
    {
        $free = $connection->query('SELECT IS_FREE_LOCK(' . self::ORDER_LOCK . ')');
        self::assertNotFalse($free);

        return (int) $free->fetchColumn() === 1;
    }

    private function manager(): ExchangeRatesManager
    {
        return ExchangeRatesManager::fromPdo($this->pdo, $this->clock);
    }

    private function read(): ExchangeRates
    {
        return ExchangeRates::fromPdo($this->pdo, $this->clock);
    }

    private function utc(string $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment, new DateTimeZone('UTC'));
    }

    private function rateId(string $code, string $base, string $target): int
    {
        $statement = $this->pdo->prepare(
            'SELECT r.`id` FROM `maa_er_rates` r JOIN `maa_er_providers` p ON p.`id` = r.`provider_id`
              WHERE p.`code` = :code AND r.`base_currency_code` = :base AND r.`target_currency_code` = :target',
        );
        $statement->execute(['code' => $code, 'base' => $base, 'target' => $target]);
        $id = $statement->fetchColumn();
        self::assertIsNumeric($id);

        return (int) $id;
    }

    /** @return list<mixed> */
    private function everything(): array
    {
        $rows = [];
        foreach (['maa_er_providers', 'maa_er_rates', 'maa_er_rate_history'] as $table) {
            $statement = $this->pdo->query('SELECT * FROM `' . $table . '` ORDER BY `id`');
            self::assertNotFalse($statement);
            $rows[] = $statement->fetchAll(\PDO::FETCH_ASSOC);
        }

        return $rows;
    }

    /**
     * @param \Closure(): mixed        $call
     * @param class-string<\Throwable> $class
     */
    private function refusalOf(\Closure $call, string $class): string
    {
        try {
            $call();
        } catch (\Throwable $e) {
            self::assertInstanceOf($class, $e, $e->getMessage());

            return $e->getMessage();
        }
        self::fail('The call was accepted.');
    }
}
