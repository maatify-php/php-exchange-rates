<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Integration;

use Maatify\ExchangeRates\Tests\Integration\Support\InterruptedPdo;
use Maatify\ExchangeRates\Tests\Integration\Support\IntegrationDatabase;
use Maatify\ExchangeRates\Tests\Integration\Support\MariaDbTestCase;
use Maatify\ExchangeRates\Tests\Integration\Support\WriterProcess;
use PDO;
use Pdo\Mysql;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Two writes at the same time end as if one had come after the other, on both isolation
 * levels an application is likely to use.
 *
 * Every test starts with the providers A, B and C in places 1 to 3. A has the rates AED,
 * BHD and CHF to EGP, with the value 10, in places 1 to 3.
 *
 * @phpstan-type Write non-empty-list<string|int|bool|null>
 * @phpstan-type Changes array<string, int|string>
 */
final class ConcurrentWritesTest extends MariaDbTestCase
{
    private const array LEVELS = ['REPEATABLE READ', 'READ COMMITTED'];

    /** @var array<string, int> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['A', 'B', 'C'] as $code) {
            $this->ids[$code] = $this->provider($code);
        }
        foreach (['AED', 'BHD', 'CHF'] as $base) {
            $this->ids[$base] = $this->rate($this->ids['A'], $base, 'EGP', '10');
        }
    }

    /**
     * The first write is stopped just before the named statement. The second one starts there, in another process.
     *
     * @return array<string, array{string, array{Write, string, Write, string, Changes}}>
     */
    public static function pairs(): array
    {
        $deleted  = 'ExchangeRatesNotFoundException: ExchangeRates: record with id [#%s] not found.';
        $sameRate = 'ExchangeRatesConflictException: ExchangeRates: rate_id [#AED] already has the submitted value. No change recorded.';
        $insert   = 'INSERT INTO `maa_er_%s`';
        $update   = 'UPDATE `maa_er_%s`';

        return self::onEveryLevel([
            'two new rates of a provider without rates' => [
                ['rates', 'create', '#B', 'USD', 'EGP', '48'], sprintf($insert, 'rates'), ['rates', 'create', '#B', 'EUR', 'EGP', '52'],
                'done', ['rate USD' => 1, 'rate EUR' => 2],
            ],
            'two new rates after others' => [
                ['rates', 'create', '#A', 'USD', 'EGP', '48'], sprintf($insert, 'rates'), ['rates', 'create', '#A', 'EUR', 'EGP', '52'],
                'done', ['rate USD' => 4, 'rate EUR' => 5],
            ],
            'two new providers' => [
                ['providers', 'create', 'New', 'N1', null], sprintf($insert, 'providers'), ['providers', 'create', 'New', 'N2', null],
                'done', ['provider N1' => 4, 'provider N2' => 5],
            ],
            'two moves of rates' => [
                ['rates', 'updateDisplayOrder', '#BHD', 3], sprintf($update, 'rates'), ['rates', 'updateDisplayOrder', '#AED', 3],
                'done', ['rate CHF' => 1, 'rate BHD' => 2, 'rate AED' => 3],
            ],
            'two moves of providers' => [
                ['providers', 'updateDisplayOrder', '#B', 3], sprintf($update, 'providers'), ['providers', 'updateDisplayOrder', '#A', 3],
                'done', ['provider C' => 1, 'provider B' => 2, 'provider A' => 3],
            ],
            'a move and a new rate' => [
                ['rates', 'updateDisplayOrder', '#AED', 3], sprintf($update, 'rates'), ['rates', 'create', '#A', 'USD', 'EGP', '48'],
                'done', ['rate BHD' => 1, 'rate CHF' => 2, 'rate AED' => 3, 'rate USD' => 4],
            ],
            'a move and a new provider' => [
                ['providers', 'updateDisplayOrder', '#A', 3], sprintf($update, 'providers'), ['providers', 'create', 'New', 'N1', null],
                'done', ['provider B' => 1, 'provider C' => 2, 'provider A' => 3, 'provider N1' => 4],
            ],
            'a rate deleted while it moves' => [
                ['rates', 'updateDisplayOrder', '#AED', 3], sprintf($update, 'rates'), ['rates', 'softDelete', '#AED'],
                'done', ['rate BHD' => 1, 'rate CHF' => 2, 'rate AED' => 'deleted at 3'],
            ],
            'a rate moved while it is deleted' => [
                ['rates', 'softDelete', '#AED'], sprintf($update, 'rates'), ['rates', 'updateDisplayOrder', '#AED', 3],
                sprintf($deleted, 'AED'), ['rate AED' => 'deleted at 1'],
            ],
            'a provider deleted while it moves' => [
                ['providers', 'updateDisplayOrder', '#A', 3], sprintf($update, 'providers'), ['providers', 'softDelete', '#A'],
                'done', ['provider B' => 1, 'provider C' => 2, 'provider A' => 'deleted at 3'],
            ],
            'a provider moved while it is deleted' => [
                ['providers', 'softDelete', '#A'], sprintf($update, 'providers'), ['providers', 'updateDisplayOrder', '#A', 3],
                sprintf($deleted, 'A'), ['provider A' => 'deleted at 1'],
            ],
            'a provider deleted while it gets a rate' => [
                ['rates', 'create', '#B', 'USD', 'EGP', '48'], sprintf($insert, 'rates'), ['providers', 'softDelete', '#B'],
                'done', ['rate USD' => 1, 'provider B' => 'deleted at 2'],
            ],
            'a rate for a provider that is being deleted' => [
                ['providers', 'softDelete', '#B'], sprintf($update, 'providers'), ['rates', 'create', '#B', 'USD', 'EGP', '48'],
                'ExchangeRatesConflictException: ExchangeRates: provider_id [#B] is soft-deleted and cannot be used for new rates.',
                ['provider B' => 'deleted at 2'],
            ],
            'a rate for a provider that is being stopped' => [
                ['providers', 'updateStatus', '#B', false], sprintf($update, 'providers'), ['rates', 'create', '#B', 'USD', 'EGP', '48'],
                'ExchangeRatesConflictException: ExchangeRates: provider_id [#B] is inactive. Activate it before creating rates.',
                ['provider B' => 'stopped at 2'],
            ],
            'the same new value twice' => [
                ['rates', 'updateRate', '#AED', '11'], sprintf($update, 'rates'), ['rates', 'updateRate', '#AED', '11'],
                $sameRate, ['values of AED' => '10, 11'],
            ],
            'two new values' => [
                ['rates', 'updateRate', '#AED', '11'], sprintf($update, 'rates'), ['rates', 'updateRate', '#AED', '12'],
                'done', ['values of AED' => '10, 11, 12'],
            ],
            'an older value while a newer one is saved' => [
                ['rates', 'updateRate', '#AED', '12'], sprintf($update, 'rates'), ['rates', 'updateRate', '#AED', '11', '2026-03-09 00:00:00'],
                'done', ['values of AED' => '10, 12, 11', 'current AED' => '12'],
            ],
            'a new value for a rate that is being deleted' => [
                ['rates', 'softDelete', '#AED'], sprintf($update, 'rates'), ['rates', 'updateRate', '#AED', '11'],
                sprintf($deleted, 'AED'), ['rate AED' => 'deleted at 1'],
            ],
            'a new name for a provider that is being deleted' => [
                ['providers', 'softDelete', '#A'], sprintf($update, 'providers'), ['providers', 'update', '#A', 'New name', null],
                sprintf($deleted, 'A'), ['provider A' => 'deleted at 1'],
            ],
        ]);
    }

    /** @param array{Write, string, Write, string, Changes} $case */
    #[DataProvider('pairs')]
    public function testTheSecondWriteWaitsForTheFirst(string $level, array $case): void
    {
        [$first, $statement, $second, $answer, $changes] = $case;

        $writer     = $this->newWriter($level);
        $connection = $this->newConnection([], InterruptedPdo::class);
        $connection->exec('SET SESSION TRANSACTION ISOLATION LEVEL ' . $level);
        $waited = false;
        $connection->runBefore($statement, function () use ($writer, $second, &$waited): void {
            $writer->begin([$this->named($second)]);
            $waited = $this->isHeldByALock($writer);
        });

        WriterProcess::perform($this->commands($connection), $this->named($first));

        self::assertSame([$this->answer($answer)], $writer->answers());
        self::assertSame(self::changed($changes), $this->state());
        self::assertTrue($waited, 'The second write did not wait.');
    }

    /** The scope of the providers is the whole table, so an empty table has no row that a lock could hold. */
    #[DataProvider('levels')]
    public function testTheFirstTwoProvidersOfAnEmptyTableGetTwoPlaces(string $level): void
    {
        foreach (['maa_er_rate_history', 'maa_er_rates', 'maa_er_providers'] as $table) {
            $this->pdo->exec('DELETE FROM `' . $table . '`');
        }
        $writer     = $this->newWriter($level);
        $connection = $this->newConnection([], InterruptedPdo::class);
        $connection->exec('SET SESSION TRANSACTION ISOLATION LEVEL ' . $level);
        $waited = false;
        $connection->runBefore('INSERT INTO `maa_er_providers`', function () use ($writer, &$waited): void {
            $writer->begin([['providers', 'create', 'Second', 'SECOND', null]]);
            $waited = $this->isHeldByALock($writer);
        });

        WriterProcess::perform($this->commands($connection), ['providers', 'create', 'First', 'FIRST', null]);

        self::assertSame(['done'], $writer->answers());
        self::assertSame(['provider FIRST' => 1, 'provider SECOND' => 2], $this->state());
        self::assertTrue($waited, 'The second write did not wait.');
    }

    /** @return array<string, array{string}> */
    public static function levels(): array
    {
        return array_combine(self::LEVELS, array_map(static fn(string $level): array => [$level], self::LEVELS));
    }

    /**
     * The other write is saved after the first one was called and before it holds any row.
     *
     * @return array<string, array{string, array{Write, Write, string, Changes}}>
     */
    public static function writesOvertaken(): array
    {
        $deleted = 'ExchangeRatesNotFoundException: ExchangeRates: record with id [#%s] not found.';

        return self::onEveryLevel([
            'a rate for a provider deleted meanwhile' => [
                ['rates', 'create', '#B', 'USD', 'EGP', '48'], ['providers', 'softDelete', '#B'],
                'ExchangeRatesConflictException: ExchangeRates: provider_id [#B] is soft-deleted and cannot be used for new rates.',
                ['provider B' => 'deleted at 2'],
            ],
            'a rate for a provider stopped meanwhile' => [
                ['rates', 'create', '#B', 'USD', 'EGP', '48'], ['providers', 'updateStatus', '#B', false],
                'ExchangeRatesConflictException: ExchangeRates: provider_id [#B] is inactive. Activate it before creating rates.',
                ['provider B' => 'stopped at 2'],
            ],
            'the value was saved meanwhile' => [
                ['rates', 'updateRate', '#AED', '11'], ['rates', 'updateRate', '#AED', '11'],
                'ExchangeRatesConflictException: ExchangeRates: rate_id [#AED] already has the submitted value. No change recorded.',
                ['values of AED' => '10, 11'],
            ],
            'another value was saved meanwhile' => [
                ['rates', 'updateRate', '#AED', '10'], ['rates', 'updateRate', '#AED', '11'],
                'done', ['values of AED' => '10, 11, 10'],
            ],
            'a newer value was saved meanwhile' => [
                ['rates', 'updateRate', '#AED', '11', '2026-03-09 00:00:00'], ['rates', 'updateRate', '#AED', '12'],
                'done', ['values of AED' => '10, 12, 11', 'current AED' => '12'],
            ],
            'a new value for a rate deleted meanwhile' => [
                ['rates', 'updateRate', '#AED', '11'], ['rates', 'softDelete', '#AED'], sprintf($deleted, 'AED'), ['rate AED' => 'deleted at 1'],
            ],
            'a status for a rate deleted meanwhile' => [
                ['rates', 'updateStatus', '#AED', true], ['rates', 'softDelete', '#AED'], sprintf($deleted, 'AED'), ['rate AED' => 'deleted at 1'],
            ],
            'a rate deleted meanwhile' => [
                ['rates', 'softDelete', '#AED'], ['rates', 'softDelete', '#AED'], sprintf($deleted, 'AED'), ['rate AED' => 'deleted at 1'],
            ],
            'a move of a rate deleted meanwhile' => [
                ['rates', 'updateDisplayOrder', '#AED', 3], ['rates', 'softDelete', '#AED'], sprintf($deleted, 'AED'), ['rate AED' => 'deleted at 1'],
            ],
            'the same values for a provider deleted meanwhile' => [
                ['providers', 'update', '#A', 'A name', null], ['providers', 'softDelete', '#A'], sprintf($deleted, 'A'), ['provider A' => 'deleted at 1'],
            ],
            'a status for a provider deleted meanwhile' => [
                ['providers', 'updateStatus', '#A', true], ['providers', 'softDelete', '#A'], sprintf($deleted, 'A'), ['provider A' => 'deleted at 1'],
            ],
            'a provider deleted meanwhile' => [
                ['providers', 'softDelete', '#A'], ['providers', 'softDelete', '#A'], sprintf($deleted, 'A'), ['provider A' => 'deleted at 1'],
            ],
            'a move of a provider deleted meanwhile' => [
                ['providers', 'updateDisplayOrder', '#A', 3], ['providers', 'softDelete', '#A'], sprintf($deleted, 'A'), ['provider A' => 'deleted at 1'],
            ],
        ]);
    }

    /** @param array{Write, Write, string, Changes} $case */
    #[DataProvider('writesOvertaken')]
    public function testAWriteWorksFromTheRowAsItIsAndNotAsItWas(string $level, array $case): void
    {
        [$write, $other, $answer, $changes] = $case;

        // Neither the setting of a newer MariaDB nor a connection that counts matched rows may make a difference.
        foreach (['ON' => [], 'OFF' => [Mysql::ATTR_FOUND_ROWS => true]] as $snapshotIsolation => $options) {
            $this->tearDown();
            $this->setUp();
            $connection = $this->newConnection($options, InterruptedPdo::class);
            $connection->exec('SET SESSION TRANSACTION ISOLATION LEVEL ' . $level);
            $this->setSnapshotIsolation($connection, $snapshotIsolation);
            $connection->runBeforeTheFirstRowLock(fn() => WriterProcess::perform($this->commands(), $this->named($other)));

            self::assertSame($this->answer($answer), WriterProcess::answerOf($this->commands($connection), $this->named($write)));
            self::assertSame(self::changed($changes), $this->state());
        }
    }

    /** Four processes write to the same lists. Whatever their order, nobody fails and no place is used twice. */
    #[DataProvider('levels')]
    public function testManyWritersLeaveEveryRowInAPlaceOfItsOwn(string $level): void
    {
        $writers = [];
        for ($i = 0; $i < 4; $i++) {
            $writers[] = $this->newWriter($level);
        }
        foreach ($writers as $i => $writer) {
            /** @var list<Write> $writes */
            $writes = [];
            for ($n = 0; $n < 6; $n++) {
                $target   = 'X' . chr(65 + $i) . chr(65 + $n);
                $writes[] = ['rates', 'create', '#' . ['A', 'B'][$i % 2], $target, 'EGP', '5'];
                $writes[] = ['rates', 'updateDisplayOrder', '#' . ['AED', 'BHD', 'CHF', 'AED'][$i], ($n * 5 + $i) % 12];
                $writes[] = ['rates', 'updateRate', '#AED', (string) (100 + $i * 10 + $n)];
                $writes[] = ['rates', 'updateStatus', '#BHD', $n % 2 === 0];
                $writes[] = ['providers', 'create', 'New', 'P' . $i . $n, null];
                $writes[] = ['providers', 'updateDisplayOrder', '#' . ['A', 'B', 'C', 'B'][$i], ($n * 3 + $i) % 9];
                $writes[] = ['providers', 'update', '#C', 'Name ' . $i . $n, null];
            }
            if ($i === 3) {
                $writes[] = ['rates', 'softDelete', '#BHD'];
                $writes[] = ['providers', 'softDelete', '#C'];
            }
            $writer->begin(array_map($this->named(...), $writes));
        }

        $refused = [];
        foreach ($writers as $writer) {
            $refused = [...$refused, ...array_filter($writer->answers(), static fn(string $answer): bool => $answer !== 'done')];
        }
        // The last process deletes BHD and C while the others may still need them.
        $gone = array_map(
            fn(string $name): string => $this->answer('ExchangeRatesNotFoundException: ExchangeRates: record with id [#' . $name . '] not found.'),
            ['BHD', 'C'],
        );
        self::assertSame([], array_values(array_diff($refused, $gone)));

        foreach (['`maa_er_providers`', '`maa_er_rates` WHERE `provider_id` = ' . $this->ids['A'], '`maa_er_rates` WHERE `provider_id` = ' . $this->ids['B']] as $list) {
            $filter = str_contains($list, 'WHERE') ? ' AND' : ' WHERE';
            $places = $this->column('SELECT `display_order` FROM ' . $list . $filter . ' `deleted_at` IS NULL ORDER BY `display_order`');
            self::assertNotSame([], $places);
            self::assertCount(count($places), array_unique($places, SORT_REGULAR), $list);
        }
        self::assertSame(27, $this->countRows('maa_er_rates'));
        self::assertSame(27, $this->countRows('maa_er_providers'));
        self::assertCount(1 + 24, $this->historyOf($this->ids['AED']));
        self::assertSame(3 + 24 + 24, $this->countRows('maa_er_rate_history'));
    }

    /** InnoDB ends a deadlock by undoing one of the two transactions. The write that lost starts again. */
    #[DataProvider('levels')]
    public function testAWriteThatLosesADeadlockIsRepeated(string $level): void
    {
        $writer = $this->newWriter($level);
        $other  = $this->newConnection();
        $before = $this->deadlocks();
        $other->beginTransaction();
        // The transaction with fewer changes is the one InnoDB undoes.
        for ($i = 0; $i < 50; $i++) {
            $other->exec("UPDATE `maa_er_providers` SET `name` = 'Name {$i}' WHERE `id` = " . $this->ids['C']);
        }
        $writer->begin([$this->named(['providers', 'updateDisplayOrder', '#A', 3])]);
        self::assertTrue($this->isHeldByALock($writer), 'The move does not wait for the row of C.');

        $other->exec("UPDATE `maa_er_providers` SET `name` = 'Name of A' WHERE `id` = " . $this->ids['A']);
        $other->commit();

        self::assertSame(['done'], $writer->answers());
        self::assertSame($before + 1, $this->deadlocks());
        self::assertSame(self::changed(['provider B' => 1, 'provider C' => 2, 'provider A' => 3]), $this->state());
    }

    /**
     * The row is deleted first. The restore is stopped just before it writes, and the other write starts there.
     *
     * @return array<string, array{string, array{Write, Write, string, Write, string, Changes}}>
     */
    public static function restores(): array
    {
        $update = 'UPDATE `maa_er_%s`';

        return self::onEveryLevel([
            'a rate restored while it is restored' => [
                ['rates', 'softDelete', '#AED'], ['rates', 'restore', '#AED'], sprintf($update, 'rates'), ['rates', 'restore', '#AED'],
                'done', ['rate AED' => 'stopped at 4'],
            ],
            'a rate restored while a rate is added' => [
                ['rates', 'softDelete', '#AED'], ['rates', 'restore', '#AED'], sprintf($update, 'rates'), ['rates', 'create', '#A', 'USD', 'EGP', '48'],
                'done', ['rate AED' => 'stopped at 4', 'rate USD' => 5],
            ],
            'a rate deleted while it is restored' => [
                ['rates', 'softDelete', '#AED'], ['rates', 'restore', '#AED'], sprintf($update, 'rates'), ['rates', 'softDelete', '#AED'],
                'done', ['rate AED' => 'deleted at 4'],
            ],
            'a provider restored while its rate is restored' => [
                ['providers', 'softDelete', '#A'], ['providers', 'restore', '#A'], sprintf($update, 'providers'), ['rates', 'restore', '#AED'],
                'done', ['provider A' => 'stopped at 4'],
            ],
            'a provider restored while a provider is added' => [
                ['providers', 'softDelete', '#B'], ['providers', 'restore', '#B'], sprintf($update, 'providers'), ['providers', 'create', 'New', 'N1', null],
                'done', ['provider B' => 'stopped at 4', 'provider N1' => 5],
            ],
            'a provider moved while it is restored' => [
                ['providers', 'softDelete', '#A'], ['providers', 'restore', '#A'], sprintf($update, 'providers'), ['providers', 'updateDisplayOrder', '#A', 1],
                'done', ['provider A' => 'stopped at 1', 'provider B' => 3, 'provider C' => 4],
            ],
            'a rate moved while it is restored' => [
                ['rates', 'softDelete', '#AED'], ['rates', 'restore', '#AED'], sprintf($update, 'rates'), ['rates', 'updateDisplayOrder', '#AED', 1],
                'done', ['rate AED' => 'stopped at 1', 'rate BHD' => 3, 'rate CHF' => 4],
            ],
        ]);
    }

    /** @param array{Write, Write, string, Write, string, Changes} $case */
    #[DataProvider('restores')]
    public function testAWriteWaitsForARestore(string $level, array $case): void
    {
        [$before, $first, $statement, $second, $answer, $changes] = $case;
        WriterProcess::perform($this->commands(), $this->named($before));

        $writer     = $this->newWriter($level);
        $connection = $this->newConnection([], InterruptedPdo::class);
        $connection->exec('SET SESSION TRANSACTION ISOLATION LEVEL ' . $level);
        $waited = false;
        $connection->runBefore($statement, function () use ($writer, $second, &$waited): void {
            $writer->begin([$this->named($second)]);
            $waited = $this->isHeldByALock($writer);
        });

        self::assertSame('done', WriterProcess::answerOf($this->commands($connection), $this->named($first)));
        self::assertSame([$this->answer($answer)], $writer->answers());
        self::assertSame(self::changed($changes), $this->state());
        self::assertTrue($waited, 'The second write did not wait.');
    }

    /** Two databases on one server have nothing to do with each other. */
    public function testTheProvidersOfAnotherDatabaseAreNotHeld(): void
    {
        $database = IntegrationDatabase::create();
        try {
            $database->applySchema();
            $connection = $this->newConnection([], InterruptedPdo::class);
            $connection->runBefore('INSERT INTO `maa_er_providers`', fn() => WriterProcess::perform(
                $this->commands($database->connect()),
                ['providers', 'create', 'Elsewhere', 'NEW', null],
            ));

            self::assertSame('done', WriterProcess::answerOf($this->commands($connection), ['providers', 'create', 'New', 'NEW', null]));
        } finally {
            $database->drop();
        }
    }

    /**
     * @template T
     * @param  array<string, T> $cases
     * @return array<string, array{string, T}>
     */
    private static function onEveryLevel(array $cases): array
    {
        $all = [];
        foreach ($cases as $name => $case) {
            foreach (self::LEVELS as $level) {
                $all[$name . ', ' . $level] = [$level, $case];
            }
        }

        return $all;
    }

    /**
     * The write with the ids of this test in place of the names, as in '#AED'.
     *
     * @param  Write $write
     * @return Write
     */
    private function named(array $write): array
    {
        return array_map(
            fn(string|int|bool|null $value): string|int|bool|null => is_string($value) && str_starts_with($value, '#') ? $this->ids[substr($value, 1)] : $value,
            $write,
        );
    }

    /** An answer with the ids of this test in place of the names. */
    private function answer(string $text): string
    {
        return (string) preg_replace_callback('/#(\w+)/', fn(array $match): string => (string) $this->ids[$match[1]], $text);
    }

    /**
     * The state before the test, with these changes.
     *
     * @param  Changes $changes
     * @return Changes
     */
    private static function changed(array $changes): array
    {
        $state = [
            'provider A' => 1, 'provider B' => 2, 'provider C' => 3,
            'rate AED'   => 1, 'rate BHD' => 2, 'rate CHF' => 3,
            ...$changes,
        ];
        ksort($state);

        return $state;
    }

    /** @return Changes the place of every row, and the values of AED when it has more than one */
    private function state(): array
    {
        $state = [];
        foreach (['provider' => ['maa_er_providers', 'code'], 'rate' => ['maa_er_rates', 'base_currency_code']] as $kind => [$table, $name]) {
            $rows = $this->pdo->query("SELECT `{$name}`, `display_order`, `is_active`, `deleted_at` FROM `{$table}`");
            self::assertNotFalse($rows);
            foreach ($rows->fetchAll(PDO::FETCH_NUM) as $row) {
                self::assertIsArray($row);
                [$code, $place, $active, $deletedAt] = $row;
                self::assertIsString($code);
                self::assertIsInt($place);
                $state[$kind . ' ' . $code] = match (true) {
                    $deletedAt !== null => 'deleted at ' . $place,
                    $active !== 1       => 'stopped at ' . $place,
                    default             => $place,
                };
            }
        }

        $current = $this->pdo->query('SELECT `rate` FROM `maa_er_rates` WHERE `id` = ' . $this->ids['AED']);
        self::assertNotFalse($current);
        $current = $current->fetchColumn();

        $values = array_map(static fn(array $row): string => rtrim(rtrim($row[0], '0'), '.'), $this->historyOf($this->ids['AED']));
        if (count($values) > 1) {
            $state['values of AED'] = implode(', ', $values);
        }
        // The current value is the last one written, except when that one arrived too late to be it.
        if (is_string($current) && $values !== [] && rtrim(rtrim($current, '0'), '.') !== $values[array_key_last($values)]) {
            $state['current AED'] = rtrim(rtrim($current, '0'), '.');
        }
        ksort($state);

        return $state;
    }

    /** @return list<mixed> */
    private function column(string $sql): array
    {
        $statement = $this->pdo->query($sql);
        self::assertNotFalse($statement);

        return array_values($statement->fetchAll(PDO::FETCH_COLUMN));
    }

}
