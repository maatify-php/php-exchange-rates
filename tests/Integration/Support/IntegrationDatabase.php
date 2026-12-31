<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Integration\Support;

use PDO;
use RuntimeException;

/**
 * A database created for one test class and dropped after it.
 *
 * The server comes from `EXCHANGE_RATES_INTEGRATION_DB_*` only. A missing
 * variable is an error, never a skip. Every database gets a random name, and
 * only a database created here can be dropped, so nothing else on the server
 * is ever touched.
 */
final class IntegrationDatabase
{
    private const PREFIX = 'exchange_rates_it_';

    private function __construct(private readonly string $name) {}

    public static function create(): self
    {
        $database = new self(self::PREFIX . bin2hex(random_bytes(6)));
        self::server(null)->exec(
            'CREATE DATABASE `' . $database->name . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
        );

        return $database;
    }

    /** The database another process of the same test created. */
    public static function existing(string $name): self
    {
        if (! str_starts_with($name, self::PREFIX)) {
            throw new RuntimeException($name . ' is not a database of this suite.');
        }

        return new self($name);
    }

    /**
     * @template T of PDO
     * @param  array<int, mixed> $options
     * @param  class-string<T>   $class
     * @return T
     */
    public function connect(array $options = [], string $class = PDO::class): PDO
    {
        return self::server($this->name, $options, $class);
    }

    public function applySchema(): void
    {
        $files = glob(dirname(__DIR__, 3) . '/schema/*.sql');
        if ($files === false || $files === []) {
            throw new RuntimeException('The package schema files were not found.');
        }

        sort($files);
        $pdo = $this->connect();
        foreach ($files as $file) {
            $sql = file_get_contents($file);
            if ($sql === false) {
                throw new RuntimeException('Cannot read ' . $file);
            }
            $pdo->exec($sql);
        }
    }

    public function drop(): void
    {
        self::server(null)->exec('DROP DATABASE `' . $this->name . '`');
    }

    /** @return list<string> databases created here and not dropped */
    public static function leftovers(): array
    {
        $statement = self::server(null)->query("SHOW DATABASES LIKE 'exchange\\_rates\\_it\\_%'");
        if ($statement === false) {
            throw new RuntimeException('Cannot list the databases.');
        }

        return array_values(array_filter($statement->fetchAll(PDO::FETCH_COLUMN), is_string(...)));
    }

    /** The data source name of this database, for a script that connects by itself. */
    public function dsn(): string
    {
        return sprintf(
            'mysql:host=%s;port=%s;charset=utf8mb4;dbname=%s',
            self::env('EXCHANGE_RATES_INTEGRATION_DB_HOST'),
            self::env('EXCHANGE_RATES_INTEGRATION_DB_PORT'),
            $this->name,
        );
    }

    public function name(): string
    {
        return $this->name;
    }

    /**
     * @template T of PDO
     * @param  array<int, mixed> $options
     * @param  class-string<T>   $class
     * @return T
     */
    private static function server(?string $database, array $options = [], string $class = PDO::class): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;charset=utf8mb4',
            self::env('EXCHANGE_RATES_INTEGRATION_DB_HOST'),
            self::env('EXCHANGE_RATES_INTEGRATION_DB_PORT'),
        );

        $connection = new $class(
            $database === null ? $dsn : $dsn . ';dbname=' . $database,
            self::env('EXCHANGE_RATES_INTEGRATION_DB_USER'),
            self::env('EXCHANGE_RATES_INTEGRATION_DB_PASSWORD', true),
            $options + [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        // A wait that a test plans ends at once. A forgotten lock fails the test instead of stopping the run.
        $connection->exec('SET SESSION innodb_lock_wait_timeout = 5, SESSION lock_wait_timeout = 5');

        return $connection;
    }

    private static function env(string $name, bool $mayBeEmpty = false): string
    {
        $value = getenv($name);
        if ($value === false || ($value === '' && !$mayBeEmpty)) {
            throw new RuntimeException($name . ' is not set. Run the suite with `composer test:integration`.');
        }

        return $value;
    }
}
