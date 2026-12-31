<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Integration;

use Maatify\ExchangeRates\Tests\Integration\Support\MariaDbTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every list takes any page and any size, and answers the same way.
 *
 * Each list has 205 rows here: more than the 200 the shared paginator allows by default.
 */
final class ListPagesTest extends MariaDbTestCase
{
    private const int ROWS = 205;

    private int $rate = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $provider   = $this->provider('P0');
        $this->rate = $this->rate($provider, 'USD', 'EGP', '1', '2026-01-01 00:00:00');

        $providers = $rates = $history = [];
        for ($i = 1; $i < self::ROWS; $i++) {
            $code        = chr(65 + intdiv($i, 26)) . chr(65 + $i % 26) . 'X';
            $place       = $i + 1;
            $providers[] = "('P{$i}', 'Provider', {$place})";
            $rates[]     = "({$provider}, '{$code}', 'EGP', '1', {$place})";
            $history[]   = "({$this->rate}, {$provider}, 'USD', 'EGP', '{$place}', '2026-01-01 00:00:00')";
        }
        $this->pdo->exec('INSERT INTO `maa_er_providers` (`code`, `name`, `display_order`) VALUES ' . implode(', ', $providers));
        $this->pdo->exec('INSERT INTO `maa_er_rates` (`provider_id`, `base_currency_code`, `target_currency_code`, `rate`, `display_order`) VALUES ' . implode(', ', $rates));
        $this->pdo->exec('INSERT INTO `maa_er_rate_history` (`rate_id`, `provider_id`, `base_currency_code`, `target_currency_code`, `rate`, `recorded_at`) VALUES ' . implode(', ', $history));
    }

    /**
     * @return array<string, array{\Closure(self, int, int): array{data: list<object>, pagination: array{page: int, per_page: int, total: int, filtered: int}}, int}>
     */
    public static function lists(): array
    {
        return [
            'providers'         => [static fn(self $test, int $page, int $perPage) => $test->providerQueries()->list($page, $perPage), PHP_INT_MAX],
            'rates'             => [static fn(self $test, int $page, int $perPage) => $test->rateQueries()->list($page, $perPage), PHP_INT_MAX],
            'history of a rate' => [static fn(self $test, int $page, int $perPage) => $test->history()->listByRateId($test->rate, $page, $perPage), PHP_INT_MAX],
            'history of a pair' => [static fn(self $test, int $page, int $perPage) => $test->history()->listByPair('USD', 'EGP', $page, $perPage), PHP_INT_MAX],
            'the full history'  => [static fn(self $test, int $page, int $perPage) => $test->history()->list($page, $perPage, null, []), 100],
        ];
    }

    /** @param \Closure(self, int, int): array{data: list<object>, pagination: array{page: int, per_page: int, total: int, filtered: int}} $list */
    #[DataProvider('lists')]
    public function testAPageOrASizeOutsideTheLimitsIsMovedInside(\Closure $list, int $largest): void
    {
        foreach ([[0, 20, 1, 20], [-7, 20, 1, 20], [1, 0, 1, 1], [3, -5, 3, 1], [1, 1000, 1, min(1000, $largest)], [1, PHP_INT_MAX, 1, $largest]] as [$page, $perPage, $usedPage, $usedSize]) {
            $result = $list($this, $page, $perPage);

            self::assertSame(['page' => $usedPage, 'per_page' => $usedSize, 'total' => self::ROWS, 'filtered' => self::ROWS], $result['pagination']);
            self::assertCount(min($usedSize, self::ROWS), $result['data']);
        }
    }

    /** @param \Closure(self, int, int): array{data: list<object>, pagination: array{page: int, per_page: int, total: int, filtered: int}} $list */
    #[DataProvider('lists')]
    public function testAPageAfterTheLastOneIsEmptyAndKeepsItsNumber(\Closure $list): void
    {
        self::assertCount(5, $list($this, 3, 100)['data']);
        foreach ([4, 1_000_000, PHP_INT_MAX] as $page) {
            self::assertSame(
                ['data' => [], 'pagination' => ['page' => $page, 'per_page' => 100, 'total' => self::ROWS, 'filtered' => self::ROWS]],
                $list($this, $page, 100),
            );
        }
    }

    /**
     * No row is shown twice or left out from one page to the next, also when all of them have the same moment.
     *
     * @param \Closure(self, int, int): array{data: list<object>, pagination: array{page: int, per_page: int, total: int, filtered: int}} $list
     */
    #[DataProvider('lists')]
    public function testThePagesTogetherHoldEveryRowOnce(\Closure $list): void
    {
        $ids = [];
        for ($page = 1; $page <= 5; $page++) {
            foreach ($list($this, $page, 50)['data'] as $item) {
                $ids[] = get_object_vars($item)['id'] ?? null;
            }
        }

        self::assertCount(self::ROWS, $ids);
        self::assertCount(self::ROWS, array_unique($ids, SORT_REGULAR));
    }
}
