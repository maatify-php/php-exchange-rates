<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Integration;

use Maatify\ExchangeRates\Tests\Integration\Support\IntegrationDatabase;
use Maatify\ExchangeRates\Tests\Integration\Support\MariaDbTestCase;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;

final class SchemaTest extends MariaDbTestCase
{
    public function testTheSchemaCreatesThePackageTablesOnlyAndCanBeAppliedAgain(): void
    {
        $database = IntegrationDatabase::create();
        try {
            self::assertContains($database->name(), IntegrationDatabase::leftovers());

            $database->applySchema();
            $pdo = $database->connect();
            $pdo->exec("INSERT INTO `maa_er_providers` (`name`, `code`) VALUES ('Kept', 'KEPT')");
            $database->applySchema();

            $tables = $pdo->query('SHOW TABLES');
            self::assertNotFalse($tables);
            self::assertEqualsCanonicalizing(
                ['maa_er_providers', 'maa_er_rates', 'maa_er_rate_history'],
                $tables->fetchAll(PDO::FETCH_COLUMN),
            );
            $kept = $pdo->query('SELECT `code` FROM `maa_er_providers`');
            self::assertNotFalse($kept);
            self::assertSame(['KEPT'], $kept->fetchAll(PDO::FETCH_COLUMN));
        } finally {
            $database->drop();
        }
        self::assertNotContains($database->name(), IntegrationDatabase::leftovers());
    }

    /** @return array<string, array{string, string, string, string, ?string}> */
    public static function columns(): array
    {
        return [
            'provider name length'           => ['maa_er_providers', 'name', 'varchar(100)', 'NO', null],
            'provider code length'           => ['maa_er_providers', 'code', 'varchar(50)', 'NO', null],
            'a provider starts active'       => ['maa_er_providers', 'is_active', 'tinyint(1)', 'NO', '1'],
            'a rate starts active'           => ['maa_er_rates', 'is_active', 'tinyint(1)', 'NO', '1'],
            'rate precision'                 => ['maa_er_rates', 'rate', 'decimal(24,10)', 'NO', null],
            'history rate precision'         => ['maa_er_rate_history', 'rate', 'decimal(24,10)', 'NO', null],
            'the moment is never a default'  => ['maa_er_rate_history', 'recorded_at', 'datetime', 'NO', null],
        ];
    }

    #[DataProvider('columns')]
    public function testDocumentedColumns(string $table, string $column, string $type, string $nullable, ?string $default): void
    {
        $statement = $this->pdo->prepare(
            'SELECT `COLUMN_TYPE`, `IS_NULLABLE`, `COLUMN_DEFAULT` FROM `information_schema`.`COLUMNS`'
            . ' WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = ? AND `COLUMN_NAME` = ?',
        );
        $statement->execute([$table, $column]);

        self::assertSame([[$type, $nullable, $default]], $statement->fetchAll(PDO::FETCH_NUM));
    }

    public function testEveryReferenceRefusesToRemoveItsParent(): void
    {
        $references = $this->pdo->query(
            'SELECT `TABLE_NAME`, `REFERENCED_TABLE_NAME`, `DELETE_RULE` FROM `information_schema`.`REFERENTIAL_CONSTRAINTS`'
            . ' WHERE `CONSTRAINT_SCHEMA` = DATABASE()',
        );
        self::assertNotFalse($references);

        self::assertEqualsCanonicalizing([
            ['maa_er_rate_history', 'maa_er_providers', 'RESTRICT'],
            ['maa_er_rate_history', 'maa_er_rates', 'RESTRICT'],
            ['maa_er_rates', 'maa_er_providers', 'RESTRICT'],
        ], $references->fetchAll(PDO::FETCH_NUM));
    }

    public function testRowsWithHistoryCannotBeRemovedFromTheDatabase(): void
    {
        $provider = $this->provider('ECB');
        $this->rate($provider, 'USD', 'EGP', '48');

        foreach (['maa_er_rates', 'maa_er_providers'] as $table) {
            try {
                $this->pdo->exec('DELETE FROM `' . $table . '`');
                self::fail('The rows of ' . $table . ' were removed.');
            } catch (PDOException $e) {
                self::assertSame('23000', $e->getCode());
            }
        }
        self::assertSame(1, $this->countRows('maa_er_rate_history'));
    }
}
