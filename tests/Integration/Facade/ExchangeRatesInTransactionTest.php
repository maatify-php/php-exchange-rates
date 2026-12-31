<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Integration\Facade;

use DateTimeImmutable;
use DateTimeZone;
use Maatify\ExchangeRates\Enum\RateUpdateResultEnum;
use Maatify\ExchangeRates\Exception\ExchangeRatesCodeAlreadyExistsException;
use Maatify\ExchangeRates\Exception\ExchangeRatesExceptionInterface;
use Maatify\ExchangeRates\Exception\ExchangeRatesNotFoundException;
use Maatify\ExchangeRates\Exception\ExchangeRatesTransactionException;
use Maatify\ExchangeRates\Facade\ExchangeRatesInTransaction;
use Maatify\ExchangeRates\Facade\ExchangeRatesManager;
use Maatify\ExchangeRates\Tests\Integration\Support\InterruptedPdo;
use Maatify\ExchangeRates\Tests\Integration\Support\MariaDbTestCase;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;

/** The writing facade inside a transaction the caller owns (ER-DEC-007). */
final class ExchangeRatesInTransactionTest extends MariaDbTestCase
{
    /** MariaDB refuses a locking read of a row that changed after the snapshot, when innodb_snapshot_isolation is on. */
    private const int RECORD_CHANGED = 1020;

    /** @return array<string, array{\Closure(ExchangeRatesInTransaction): mixed}> */
    public static function writes(): array
    {
        return [
            'addProvider'     => [static fn(ExchangeRatesInTransaction $w) => $w->addProvider('NEW', 'New')],
            'disableProvider' => [static fn(ExchangeRatesInTransaction $w) => $w->disableProvider('ECB')],
            'enableProvider'  => [static fn(ExchangeRatesInTransaction $w) => $w->enableProvider('ECB')],
            'deleteProvider'  => [static fn(ExchangeRatesInTransaction $w) => $w->deleteProvider('ECB')],
            'restoreProvider' => [static fn(ExchangeRatesInTransaction $w) => $w->restoreProvider('ECB')],
            'setRate'         => [static fn(ExchangeRatesInTransaction $w) => $w->setRate('ECB', 'USD', 'EGP', '49')],
            'disableRate'     => [static fn(ExchangeRatesInTransaction $w) => $w->disableRate('ECB', 'USD', 'EGP')],
            'enableRate'      => [static fn(ExchangeRatesInTransaction $w) => $w->enableRate('ECB', 'USD', 'EGP')],
            'deleteRate'      => [static fn(ExchangeRatesInTransaction $w) => $w->deleteRate('ECB', 'USD', 'EGP')],
            'restoreRate'     => [static fn(ExchangeRatesInTransaction $w) => $w->restoreRate('ECB', 'USD', 'EGP')],
        ];
    }

    /** @param \Closure(ExchangeRatesInTransaction): mixed $write */
    #[DataProvider('writes')]
    public function testAWriteWithoutATransactionIsRefused(\Closure $write): void
    {
        $this->seed();
        $before = $this->everything();

        try {
            $write($this->writer());
            self::fail('The write was accepted.');
        } catch (ExchangeRatesTransactionException $e) {
            self::assertSame(
                'ExchangeRates: no transaction is open on this connection. Begin one, or write through ExchangeRatesManager.',
                $e->getMessage(),
            );
        }

        self::assertFalse($this->pdo->inTransaction());
        self::assertSame($before, $this->everything());
    }

    public function testTheListOfWritesIsComplete(): void
    {
        $methods = [];
        foreach ((new \ReflectionClass(ExchangeRatesInTransaction::class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if (! $method->isStatic()) {
                $methods[] = $method->getName();
            }
        }

        self::assertEqualsCanonicalizing(array_keys(self::writes()), $methods);
    }

    #[DataProvider('outcomes')]
    public function testTheCallerDecidesWhetherTheWritesStay(bool $commit, int $rates): void
    {
        $this->pdo->beginTransaction();
        $writer = $this->writer();
        $writer->addProvider('ECB', 'European Central Bank');
        self::assertSame(RateUpdateResultEnum::CurrentChanged, $writer->setRate('ECB', 'USD', 'EGP', '48'));
        $writer->disableRate('ECB', 'USD', 'EGP');
        self::assertTrue($this->pdo->inTransaction());

        $commit ? $this->pdo->commit() : $this->pdo->rollBack();

        self::assertSame($rates, $this->countRows('maa_er_providers'));
        self::assertSame($rates, $this->countRows('maa_er_rates'));
        self::assertSame($rates, $this->countRows('maa_er_rate_history'));
    }

    /** @return array<string, array{bool, int}> */
    public static function outcomes(): array
    {
        return ['commit' => [true, 1], 'rollback' => [false, 0]];
    }

    public function testARefusalCancelsItsWriteAndKeepsTheWorkOfTheCaller(): void
    {
        $this->seed();
        $this->pdo->exec('START TRANSACTION');
        $this->pdo->exec("UPDATE `maa_er_providers` SET `name` = 'Written by the caller'");
        $writer = $this->writer();
        $writer->setRate('ECB', 'EUR', 'EGP', '52');

        foreach ([
            static fn() => $writer->setRate('NOPE', 'USD', 'EGP', '1'),
            static fn() => $writer->addProvider('ECB', 'Again'),
            static fn() => $writer->disableRate('ECB', 'USD', 'GBP'),
        ] as $call) {
            try {
                $call();
                self::fail('The call was accepted.');
            } catch (ExchangeRatesExceptionInterface) {
            }
            self::assertTrue($this->pdo->inTransaction());
        }
        $this->pdo->exec('COMMIT');

        self::assertSame('Written by the caller', $this->providerQueries()->getByCode('ECB')->name);
        self::assertSame(2, $this->countRows('maa_er_rates'));
        self::assertSame(1, $this->countRows('maa_er_providers'));
    }

    public function testAnErrorOfTheDatabaseLeavesAsItIsAndTheWriteIsUndone(): void
    {
        $this->seed();
        $this->refuse('INSERT', 'maa_er_rate_history');
        $this->pdo->beginTransaction();

        try {
            $this->writer()->setRate('ECB', 'EUR', 'EGP', '52');
            self::fail('The write succeeded.');
        } catch (PDOException $e) {
            self::assertStringContainsString('refused by the test', $e->getMessage());
        } finally {
            $this->pdo->rollBack();
            $this->allow();
        }
        self::assertSame(1, $this->countRows('maa_er_rates'));
    }

    /**
     * MariaDB 11.6 and newer turn innodb_snapshot_isolation on: a locking read of a row that changed after the first
     * read then fails with 1020. With it off, as in older releases, the read shows the newer row and the write goes on.
     *
     * @return array<string, array{string}>
     */
    public static function snapshotIsolation(): array
    {
        return ['off' => ['OFF'], 'on' => ['ON']];
    }

    #[DataProvider('snapshotIsolation')]
    public function testAValueSentLateDoesNotPassANewerOneThatArrivedDuringTheTransaction(string $isolation): void
    {
        $this->seed();
        $this->beginAndRead($isolation);
        ExchangeRatesManager::fromPdo($this->newConnection(), $this->clock)->setRate('ECB', 'USD', 'EGP', '49', $this->utc('2026-03-05 00:00:00'));

        $this->commitOrRefuse($isolation, function (): void {
            self::assertSame(
                RateUpdateResultEnum::HistoryOnly,
                $this->writer()->setRate('ECB', 'USD', 'EGP', '47', $this->utc('2026-03-02 00:00:00')),
            );
        });

        $current = $this->rateQueries()->list(1, 10, null, []);
        self::assertSame('49.0000000000', $current['data'][0]->rate);
    }

    #[DataProvider('snapshotIsolation')]
    public function testWhatAnotherScriptAddedDuringTheTransactionIsFound(string $isolation): void
    {
        $this->seed();
        $this->beginAndRead($isolation);
        $other = ExchangeRatesManager::fromPdo($this->newConnection(), $this->clock);
        $other->addProvider('FEED', 'Feed');
        $other->setRate('ECB', 'EUR', 'EGP', '52', $this->utc('2026-03-01 00:00:00'));

        $this->commitOrRefuse($isolation, function (): void {
            $writer = $this->writer();
            // A new pair first: a rate this transaction had changed would be visible to its plain reads.
            $writer->setRate('ECB', 'GBP', 'EGP', '60');
            self::assertSame(RateUpdateResultEnum::CurrentChanged, $writer->setRate('ECB', 'EUR', 'EGP', '53'));
            $writer->disableProvider('FEED');
        });

        if ($isolation === 'OFF') {
            self::assertSame(3, $this->countRows('maa_er_rates'));
            self::assertFalse($this->providerQueries()->getByCode('FEED')->isActive);
            // The new pair took the place after the one the other script added.
            $places = $this->pdo->query('SELECT `display_order` FROM `maa_er_rates` ORDER BY `id`');
            self::assertNotFalse($places);
            self::assertEquals([1, 2, 3], $places->fetchAll(PDO::FETCH_COLUMN));
        }
    }

    /** A disabled provider takes no new pair, and keeps saving the values of the rates it has. */
    #[DataProvider('snapshotIsolation')]
    public function testADisabledProviderSavesARateAddedDuringTheTransaction(string $isolation): void
    {
        $this->seed();
        $this->beginAndRead($isolation);
        $other = ExchangeRatesManager::fromPdo($this->newConnection(), $this->clock);
        $other->setRate('ECB', 'EUR', 'EGP', '52', $this->utc('2026-03-01 00:00:00'));
        $other->disableProvider('ECB');

        $this->commitOrRefuse($isolation, function (): void {
            self::assertSame(RateUpdateResultEnum::CurrentChanged, $this->writer()->setRate('ECB', 'EUR', 'EGP', '53'));
        });
    }

    public function testEveryOtherWriteRunsInTheTransactionOfTheCaller(): void
    {
        $this->seed();
        $this->pdo->beginTransaction();
        $writer = $this->writer();
        $writer->disableRate('ECB', 'USD', 'EGP');
        $writer->enableRate('ECB', 'USD', 'EGP');
        $writer->deleteRate('ECB', 'USD', 'EGP');
        $writer->restoreRate('ECB', 'USD', 'EGP');
        $writer->deleteProvider('ECB');
        $writer->restoreProvider('ECB');
        $writer->enableProvider('ECB');
        $this->pdo->commit();

        self::assertTrue($this->providerQueries()->getByCode('ECB')->isActive);
        $rate = $this->rateQueries()->list(1, 10, null, [])['data'][0];
        self::assertFalse($rate->isActive);
    }

    /** After a failure the database may have ended the transaction, so it is rolled back only when PDO has one. */
    #[DataProvider('snapshotIsolation')]
    public function testTheDocumentedRollbackKeepsTheErrorOfAFailedOrderWrite(string $isolation): void
    {
        $this->seed();
        $this->beginAndRead($isolation);
        ExchangeRatesManager::fromPdo($this->newConnection(), $this->clock)->deleteProvider('ECB');

        $this->commitOrRefuse($isolation, function (): void {
            $this->writer()->restoreProvider('ECB');
        });

        self::assertFalse($this->pdo->inTransaction());
    }

    /**
     * Commits what the writes did, or, only with snapshot isolation on, sees MariaDB refuse them with 1020 and rolls
     * back as the documentation says.
     *
     * @param \Closure(): void $writes
     */
    private function commitOrRefuse(string $isolation, \Closure $writes): void
    {
        try {
            $writes();
            $this->pdo->commit();
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            self::assertSame('ON', $isolation, $e->getMessage());
            self::assertSame(self::RECORD_CHANGED, $e->errorInfo[1] ?? null, $e->getMessage());
        }
    }

    public function testAProviderAddedByTwoTransactionsGetsAPlaceOfItsOwn(): void
    {
        $this->pdo->beginTransaction();
        $this->writer()->addProvider('ECB', 'European Central Bank');
        $second = $this->newWriter('READ COMMITTED');
        $second->begin([['manager', 'addProvider', 'FEED', 'Feed']]);
        self::assertTrue($this->isHeldByALock($second), 'The second add does not wait for the first transaction.');

        $this->pdo->commit();

        self::assertSame(['done'], $second->answers());
        self::assertSame(1, $this->providerQueries()->getByCode('ECB')->displayOrder);
        self::assertSame(2, $this->providerQueries()->getByCode('FEED')->displayOrder);
    }

    public function testRestoringAProviderTakesTheOrderBeforeTheRow(): void
    {
        $this->seed();
        ExchangeRatesManager::fromPdo($this->pdo, $this->clock)->deleteProvider('ECB');
        $connection = $this->newConnection([], InterruptedPdo::class);
        $other      = $this->newConnection();
        $connection->beginTransaction();
        $locked = null;
        $connection->runBefore('GET_LOCK', function () use ($other, &$locked): void {
            // Fails at once when the row is locked already.
            $row    = $other->query("SELECT `id` FROM `maa_er_providers` WHERE `code` = 'ECB' FOR UPDATE NOWAIT");
            $locked = $row === false ? null : $row->rowCount();
        });

        ExchangeRatesInTransaction::fromPdo($connection, $this->clock)->restoreProvider('ECB');
        $connection->commit();

        self::assertSame(1, $locked);
    }

    private function writer(): ExchangeRatesInTransaction
    {
        return ExchangeRatesInTransaction::fromPdo($this->pdo, $this->clock);
    }

    /** ECB with USD/EGP = 48, recorded at 2026-03-01. */
    private function seed(): void
    {
        $manager = ExchangeRatesManager::fromPdo($this->pdo, $this->clock);
        $manager->addProvider('ECB', 'European Central Bank');
        $manager->setRate('ECB', 'USD', 'EGP', '48', $this->utc('2026-03-01 00:00:00'));
    }

    /** The first plain read of a transaction fixes what its later plain reads see, at the default isolation level. */
    private function beginAndRead(string $snapshotIsolation): void
    {
        $this->setSnapshotIsolation($this->pdo, $snapshotIsolation);
        $this->pdo->beginTransaction();
        $statement = $this->pdo->query('SELECT COUNT(*) FROM `maa_er_rate_history`');
        self::assertNotFalse($statement);
        $statement->closeCursor();
    }

    private function utc(string $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment, new DateTimeZone('UTC'));
    }

    /** @return list<mixed> */
    private function everything(): array
    {
        $rows = [];
        foreach (['maa_er_providers', 'maa_er_rates', 'maa_er_rate_history'] as $table) {
            $statement = $this->pdo->query('SELECT * FROM `' . $table . '` ORDER BY `id`');
            self::assertNotFalse($statement);
            $rows[] = $statement->fetchAll(PDO::FETCH_ASSOC);
        }

        return $rows;
    }
}
