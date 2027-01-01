<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\RateHistory\Management\Repository\Pdo;

use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;
use Maatify\ExchangeRates\Common\ColumnFilters;
use Maatify\ExchangeRates\Common\InputRules;
use Maatify\ExchangeRates\RateHistory\Management\Repository\RateHistoryQueryRepositoryInterface;
use Maatify\ExchangeRates\RateHistory\Management\DTO\RateHistoryListItemDTO;
use Maatify\ExchangeRates\Repository\Pdo\LikePattern;
use Maatify\ExchangeRates\Repository\Pdo\PageReader;
use Maatify\PhpPersistence\Pagination\Config\PaginationConfig;
use Maatify\PhpPersistence\Pagination\Criteria\PdoPaginationQueryDescriptor;
use Maatify\PhpPersistence\Pagination\Enum\SortDirectionEnum;
use Maatify\PhpPersistence\Pagination\ValueObject\SortWhitelist;
use Maatify\ExchangeRates\Repository\Pdo\UsableConnection;
use PDO;

final class PdoRateHistoryQueryRepository implements RateHistoryQueryRepositoryInterface
{
    private readonly PageReader $pages;

    /** @throws ExchangeRatesInvalidArgumentException for a connection that does not throw its errors or changes the rows it reads */
    public function __construct(private readonly PDO $pdo)
    {
        UsableConnection::assert($pdo);
        $this->pages = new PageReader($pdo, new PaginationConfig(
            new SortWhitelist(['moment' => 'h.recorded_at', 'id' => 'h.id']),
            'moment',
            SortDirectionEnum::Desc,
            'id',
            SortDirectionEnum::Desc,
            maxPerPage: PHP_INT_MAX,
        ));
    }

    // =========================================================
    //  List by rate_id
    // =========================================================

    /**
     * @return array{data: list<RateHistoryListItemDTO>, pagination: array{page: int, per_page: int, total: int, filtered: int}}
     */
    public function listByRateId(int $rateId, int $page, int $perPage): array
    {
        $where  = 'WHERE `h`.`rate_id` = :rate_id';
        $params = ['rate_id' => $rateId];

        return $this->page($where, $params, $where, $params, $page, $perPage);
    }

    /**
     * @param array<string, mixed> $columnFilters
     * @return array{
     *     data: list<RateHistoryListItemDTO>,
     *     pagination: array{
     *         page: int,
     *         per_page: int,
     *         total: int,
     *         filtered: int
     *     }
     * }
     */
    public function list(
        int $page,
        int $perPage,
        ?string $globalSearch,
        array $columnFilters,
    ): array {
        $filters = new ColumnFilters($columnFilters);
        $where   = [];
        $params  = [];

        if ($globalSearch !== null && trim($globalSearch) !== '') {
            $search = LikePattern::contains(trim($globalSearch));

            $where[] = "(
            `h`.`base_currency_code` LIKE :global_search_base_currency_code ESCAPE '!'
            OR `h`.`target_currency_code` LIKE :global_search_target_currency_code ESCAPE '!'
        )";

            $params['global_search_base_currency_code']   = $search;
            $params['global_search_target_currency_code'] = $search;
        }

        foreach (['id', 'rate_id', 'provider_id'] as $column) {
            $id = $filters->id($column);
            if ($id !== null) {
                $where[]         = "`h`.`{$column}` = :{$column}";
                $params[$column] = $id;
            }
        }

        foreach (['base_currency_code', 'target_currency_code'] as $column) {
            $code = $filters->text($column);
            if ($code !== null) {
                $where[]         = "`h`.`{$column}` = :{$column}";
                $params[$column] = strtoupper(trim($code));
            }
        }

        $from = $filters->moment('recorded_from');
        if ($from !== null) {
            $where[]                 = '`h`.`recorded_at` >= :recorded_from';
            $params['recorded_from'] = $from;
        }

        $to = $filters->moment('recorded_to');
        if ($to !== null) {
            $where[]               = '`h`.`recorded_at` <= :recorded_to';
            $params['recorded_to'] = $to;
        }

        $whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

        return $this->page('', [], $whereSql, $params, $page, min(100, $perPage));
    }

    // =========================================================
    //  List by pair
    // =========================================================

    /**
     * @return array{data: list<RateHistoryListItemDTO>, pagination: array{page: int, per_page: int, total: int, filtered: int}}
     */
    public function listByPair(
        string  $baseCurrencyCode,
        string  $targetCurrencyCode,
        int     $page,
        int     $perPage,
        ?int    $providerId,
    ): array {
        $base   = InputRules::currency('base_currency_code', $baseCurrencyCode);
        $target = InputRules::currency('target_currency_code', $targetCurrencyCode);

        $params = ['base_code' => $base, 'target_code' => $target];
        $where  = 'WHERE `h`.`base_currency_code` = :base_code AND `h`.`target_currency_code` = :target_code';

        if ($providerId !== null) {
            $where             .= ' AND `h`.`provider_id` = :provider_id';
            $params['provider_id'] = $providerId;
        }

        return $this->page($where, $params, $where, $params, $page, $perPage);
    }

    // =========================================================
    //  Point-in-time lookup
    // =========================================================

    public function findRateAt(
        string  $baseCurrencyCode,
        string  $targetCurrencyCode,
        string  $atDatetime,
        ?int    $providerId,
    ): ?string {
        InputRules::moment('at_datetime', $atDatetime);

        $base   = InputRules::currency('base_currency_code', $baseCurrencyCode);
        $target = InputRules::currency('target_currency_code', $targetCurrencyCode);

        $params = [
            'base_code'   => $base,
            'target_code' => $target,
            'at_datetime' => $atDatetime,
        ];

        $extra = '';
        if ($providerId !== null) {
            $extra             = 'AND `provider_id` = :provider_id';
            $params['provider_id'] = $providerId;
        }

        $stmt = $this->pdo->prepare(
            "SELECT `rate`
               FROM `maa_er_rate_history`
              WHERE `base_currency_code`   = :base_code
                AND `target_currency_code` = :target_code
                AND `recorded_at`         <= :at_datetime
                {$extra}
              ORDER BY `recorded_at` DESC, `id` DESC
              LIMIT 1",
        );
        $stmt->execute($params);

        /** @var array<string, mixed>|false $row */
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return null;
        }

        $rate = $row['rate'] ?? null;

        return is_string($rate) ? $rate : null;
    }

    // =========================================================
    //  Page and hydration
    // =========================================================

    /**
     * @param  array<string, int|string> $totalParams
     * @param  array<string, int|string> $params
     * @return array{data: list<RateHistoryListItemDTO>, pagination: array{page: int, per_page: int, total: int, filtered: int}}
     */
    private function page(string $totalWhere, array $totalParams, string $where, array $params, int $page, int $perPage): array
    {
        $from = "FROM `maa_er_rate_history` `h`
           INNER JOIN `maa_er_providers` `p` ON `p`.`id` = `h`.`provider_id`
                {$where}";

        return $this->pages->read(new PdoPaginationQueryDescriptor(
            totalSql: "SELECT COUNT(*) FROM `maa_er_rate_history` `h` {$totalWhere}",
            totalParams: $totalParams,
            filteredCountSql: "SELECT COUNT(*) {$from}",
            filteredCountParams: $params,
            dataSql: "SELECT `h`.`id`, `h`.`rate_id`, `h`.`provider_id`,
                    `h`.`base_currency_code`, `h`.`target_currency_code`,
                    `h`.`rate`, `h`.`recorded_at`, `h`.`created_at`,
                    `p`.`name` AS `provider_name`
               {$from}",
            dataParams: $params,
        ), $page, $perPage, $this->hydrateListItem(...));
    }

    /** @param array<string, mixed> $row */
    private function hydrateListItem(array $row): RateHistoryListItemDTO
    {
        $id         = $row['id']          ?? null;
        $rateId     = $row['rate_id']     ?? null;
        $providerId = $row['provider_id'] ?? null;

        return new RateHistoryListItemDTO(
            id: (is_int($id)         || is_string($id)) ? (int) $id : 0,
            rateId: (is_int($rateId)     || is_string($rateId)) ? (int) $rateId : 0,
            providerId: (is_int($providerId) || is_string($providerId)) ? (int) $providerId : 0,
            providerName: is_string($row['provider_name'] ?? null) ? (string) $row['provider_name'] : '',
            baseCurrencyCode: is_string($row['base_currency_code'] ?? null) ? (string) $row['base_currency_code'] : '',
            targetCurrencyCode: is_string($row['target_currency_code'] ?? null) ? (string) $row['target_currency_code'] : '',
            rate: is_string($row['rate'] ?? null) ? (string) $row['rate'] : '0',
            recordedAt: is_string($row['recorded_at'] ?? null) ? (string) $row['recorded_at'] : '',
            createdAt: is_string($row['created_at'] ?? null) ? (string) $row['created_at'] : '',
        );
    }
}
