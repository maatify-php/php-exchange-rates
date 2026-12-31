<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Integration\Support;

use Maatify\ExchangeRates\Provider\Management\Command\CreateProviderCommand;
use Maatify\ExchangeRates\Provider\Management\Repository\Pdo\PdoProviderCommandRepository;
use Maatify\ExchangeRates\Provider\Management\Repository\Pdo\PdoProviderQueryRepository;
use Maatify\ExchangeRates\Provider\Management\Service\ProviderCommandService;
use Maatify\ExchangeRates\Provider\Management\Service\ProviderQueryService;
use Maatify\ExchangeRates\Rate\Management\Command\CreateRateCommand;
use Maatify\ExchangeRates\Rate\Management\Repository\Pdo\PdoRateCommandRepository;
use Maatify\ExchangeRates\Rate\Management\Repository\Pdo\PdoRateQueryRepository;
use Maatify\ExchangeRates\Rate\Management\Service\RateCommandService;
use Maatify\ExchangeRates\Rate\Management\Service\RateQueryService;
use Maatify\ExchangeRates\RateHistory\Management\Repository\Pdo\PdoRateHistoryQueryRepository;
use Maatify\ExchangeRates\RateHistory\Management\Service\RateHistoryQueryService;
use Maatify\ExchangeRates\Rate\Consumer\Repository\Pdo\PdoConsumerRateQueryRepository;
use Maatify\ExchangeRates\Rate\Consumer\Service\ConsumerRateQueryService;
use Maatify\ExchangeRates\Tests\Support\FixedClock;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Runs the real services and repositories on a real database, MariaDB or MySQL, built from
 * the package schema. Every test starts with empty tables and a new connection. What differs
 * between the two servers in a test is asked for here.
 */
abstract class MariaDbTestCase extends TestCase
{
    protected const NOW = '2026-03-10 12:00:00';

    private static ?IntegrationDatabase $database = null;

    protected PDO $pdo;
    protected FixedClock $clock;

    /** @var list<PDO> every connection the test opened */
    private array $connections = [];

    /** @var list<WriterProcess> every process the test started */
    private array $writers = [];

    public static function setUpBeforeClass(): void
    {
        $database = IntegrationDatabase::create();
        try {
            $database->applySchema();
        } catch (\Throwable $e) {
            // PHPUnit does not call tearDownAfterClass() after a failure here.
            $database->drop();

            throw $e;
        }
        self::$database = $database;
    }

    public static function tearDownAfterClass(): void
    {
        self::$database?->drop();
        self::$database = null;
    }

    protected function setUp(): void
    {
        $this->pdo   = $this->newConnection();
        $this->clock = new FixedClock(self::NOW);

        foreach (['maa_er_rate_history', 'maa_er_rates', 'maa_er_providers'] as $table) {
            $this->pdo->exec('DELETE FROM `' . $table . '`');
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->writers as $writer) {
            $writer->stop();
        }
        $this->writers = [];

        // Close them all before failing: their locks would block every test after this one.
        $leftOpen = 0;
        foreach ($this->connections as $connection) {
            if ($connection->inTransaction()) {
                $connection->rollBack();
                $leftOpen++;
            }
        }
        $this->connections = [];

        self::assertSame(0, $leftOpen, 'The test left a transaction open.');
    }

    /**
     * @template T of PDO
     * @param  array<int, mixed> $options
     * @param  class-string<T>   $class
     * @return T
     */
    protected function newConnection(array $options = [], string $class = PDO::class): PDO
    {
        self::assertNotNull(self::$database);

        $connection          = self::$database->connect($options, $class);
        $this->connections[] = $connection;

        return $connection;
    }

    protected function newWriter(string $isolation): WriterProcess
    {
        self::assertNotNull(self::$database);

        return $this->writers[] = WriterProcess::start(self::$database->name(), $isolation, self::NOW);
    }

    /**
     * Whether the writer is held by a lock. It returns as soon as that is known, or the writer has answered.
     * The server is used by this suite only, so a wait for a row on it is the writer's.
     */
    protected function isHeldByALock(WriterProcess $writer): bool
    {
        $status = $this->isMariaDb() ? 'information_schema.GLOBAL_STATUS' : 'performance_schema.global_status';
        $waits  = $this->pdo->prepare(
            "SELECT (SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE ID = :id AND STATE = 'User lock')
                  + (SELECT VARIABLE_VALUE FROM " . $status . " WHERE VARIABLE_NAME = 'INNODB_ROW_LOCK_CURRENT_WAITS')",
        );
        $end = hrtime(true) + WriterProcess::PATIENCE_SECONDS * 1_000_000_000;
        while (! $writer->hasAnswered()) {
            self::assertLessThan($end, hrtime(true), 'The second process neither waits for a lock nor answers.');
            $waits->execute(['id' => $writer->connectionId]);
            if ((int) $waits->fetchColumn() > 0) {
                return true;
            }
            usleep(2_000);
        }

        return false;
    }

    protected function isMariaDb(): bool
    {
        $version = $this->pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
        self::assertIsString($version);

        return str_contains($version, 'MariaDB');
    }

    /** The deadlocks the server has ended since it started. */
    protected function deadlocks(): int
    {
        $statement = $this->pdo->query(
            $this->isMariaDb()
                ? "SELECT VARIABLE_VALUE FROM information_schema.GLOBAL_STATUS WHERE VARIABLE_NAME = 'INNODB_DEADLOCKS'"
                : "SELECT `COUNT` FROM information_schema.INNODB_METRICS WHERE `NAME` = 'lock_deadlocks'",
        );
        self::assertNotFalse($statement);
        $value = $statement->fetchColumn();
        self::assertIsNumeric($value);

        return (int) $value;
    }

    /**
     * MariaDB can refuse a locking read of a row that changed after the transaction first read. MySQL has no such
     * setting and always reads the latest row, as MariaDB does with it off.
     */
    protected function setSnapshotIsolation(PDO $connection, string $onOrOff): void
    {
        if ($this->isMariaDb()) {
            $connection->exec('SET SESSION innodb_snapshot_isolation = ' . $onOrOff);
        }
    }

    /** Runs a read with one index hidden from the server, so that only the query decides the order of its rows. */
    protected function withoutIndex(string $table, string $index, \Closure $read): mixed
    {
        [$hidden, $visible] = $this->isMariaDb() ? ['IGNORED', 'NOT IGNORED'] : ['INVISIBLE', 'VISIBLE'];
        $alter              = 'ALTER TABLE `' . $table . '` ALTER INDEX `' . $index . '` ';
        $this->pdo->exec($alter . $hidden);
        try {
            return $read();
        } finally {
            $this->pdo->exec($alter . $visible);
        }
    }

    protected function commands(?PDO $pdo = null): CommandServices
    {
        return new CommandServices($pdo ?? $this->pdo, $this->clock);
    }

    protected function providers(?PDO $pdo = null): ProviderCommandService
    {
        return $this->commands($pdo)->providers();
    }

    protected function providerQueries(?PDO $pdo = null): ProviderQueryService
    {
        return new ProviderQueryService(new PdoProviderQueryRepository($pdo ?? $this->pdo));
    }

    protected function rates(?PDO $pdo = null): RateCommandService
    {
        return $this->commands($pdo)->rates();
    }

    protected function providerRepository(?PDO $pdo = null): PdoProviderCommandRepository
    {
        return $this->commands($pdo)->providerRepository();
    }

    protected function rateRepository(?PDO $pdo = null): PdoRateCommandRepository
    {
        return $this->commands($pdo)->rateRepository();
    }

    protected function rateQueries(?PDO $pdo = null): RateQueryService
    {
        return new RateQueryService(new PdoRateQueryRepository($pdo ?? $this->pdo));
    }

    protected function history(?PDO $pdo = null): RateHistoryQueryService
    {
        return new RateHistoryQueryService(new PdoRateHistoryQueryRepository($pdo ?? $this->pdo));
    }

    protected function consumer(?PDO $pdo = null): ConsumerRateQueryService
    {
        return new ConsumerRateQueryService(new PdoConsumerRateQueryRepository($pdo ?? $this->pdo));
    }

    protected function provider(string $code, ?string $name = null): int
    {
        return $this->providers()->create(new CreateProviderCommand($name ?? $code . ' name', $code, null));
    }

    protected function rate(int $providerId, string $base, string $target, string $rate, ?string $recordedAt = null): int
    {
        return $this->rates()->create(new CreateRateCommand($providerId, $base, $target, $rate, $recordedAt));
    }

    protected function countRows(string $table): int
    {
        $statement = $this->pdo->query('SELECT COUNT(*) FROM `' . $table . '`');
        self::assertNotFalse($statement);

        $count = $statement->fetchColumn();
        self::assertIsNumeric($count);

        return (int) $count;
    }

    /** @return list<array{string, string}> [rate, recorded_at] of every history row, oldest insert first */
    protected function historyOf(int $rateId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT `rate`, `recorded_at` FROM `maa_er_rate_history` WHERE `rate_id` = :id ORDER BY `id`',
        );
        $statement->execute(['id' => $rateId]);

        $rows = [];
        foreach ($statement->fetchAll(PDO::FETCH_NUM) as $row) {
            self::assertIsArray($row);
            self::assertIsString($row[0]);
            self::assertIsString($row[1]);
            $rows[] = [$row[0], $row[1]];
        }

        return $rows;
    }

    /** Makes the server refuse a write, to see what a failure half way leaves behind. */
    protected function refuse(string $event, string $table, string $condition = 'TRUE'): void
    {
        $this->pdo->exec(
            'CREATE TRIGGER `refuse_write` BEFORE ' . $event . ' ON `' . $table . '` FOR EACH ROW'
            . ' BEGIN IF ' . $condition . ' THEN'
            . " SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'refused by the test'; END IF; END",
        );
    }

    protected function allow(): void
    {
        $this->pdo->exec('DROP TRIGGER `refuse_write`');
    }
}
