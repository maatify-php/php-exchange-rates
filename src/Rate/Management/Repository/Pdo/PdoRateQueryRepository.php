<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Rate\Management\Repository\Pdo;

use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;
use Maatify\ExchangeRates\Common\ColumnFilters;
use Maatify\ExchangeRates\Rate\Management\Repository\RateQueryRepositoryInterface;
use Maatify\ExchangeRates\Rate\Management\DTO\RateDTO;
use Maatify\ExchangeRates\Rate\Management\DTO\RateListItemDTO;
use Maatify\ExchangeRates\Repository\Pdo\LikePattern;
use Maatify\ExchangeRates\Repository\Pdo\PageReader;
use Maatify\PhpPersistence\Pagination\Config\PaginationConfig;
use Maatify\PhpPersistence\Pagination\Criteria\PdoPaginationQueryDescriptor;
use Maatify\PhpPersistence\Pagination\Enum\SortDirectionEnum;
use Maatify\PhpPersistence\Pagination\ValueObject\SortWhitelist;
use Maatify\ExchangeRates\Repository\Pdo\UsableConnection;
use PDO;

final class PdoRateQueryRepository implements RateQueryRepositoryInterface
{
    private readonly PageReader $pages;

    /** @throws ExchangeRatesInvalidArgumentException for a connection that does not throw its errors or changes the rows it reads */
    public function __construct(private readonly PDO $pdo)
    {
        UsableConnection::assert($pdo);
        $this->pages = new PageReader($pdo, new PaginationConfig(
            new SortWhitelist(['place' => 'r.display_order', 'id' => 'r.id']),
            'place',
            SortDirectionEnum::Asc,
            'id',
            SortDirectionEnum::Desc,
            maxPerPage: PHP_INT_MAX,
        ));
    }

    // =========================================================
    //  Single-row
    // =========================================================

    public function findById(int $id): ?RateDTO
    {
        $stmt = $this->pdo->prepare(
            'SELECT `r`.`id`, `r`.`provider_id`, `r`.`base_currency_code`,
                    `r`.`target_currency_code`, `r`.`rate`, `r`.`is_active`,
                    `r`.`display_order`, `r`.`created_at`, `r`.`updated_at`, `r`.`deleted_at`,
                    `p`.`name` AS `provider_name`, `p`.`code` AS `provider_code`
               FROM `maa_er_rates` `r`
         INNER JOIN `maa_er_providers` `p` ON `p`.`id` = `r`.`provider_id`
              WHERE `r`.`id` = :id
              LIMIT 1',
        );
        $stmt->execute(['id' => $id]);

        /** @var array<string, mixed>|false $row */
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $this->hydrateDetail($row);
    }

    // =========================================================
    //  Paginated list
    // =========================================================

    /**
     * @param  array<string, mixed>       $columnFilters
     * @return array{data: list<RateListItemDTO>, pagination: array{page: int, per_page: int, total: int, filtered: int}}
     */
    public function list(
        int     $page,
        int     $perPage,
        ?string $globalSearch,
        array   $columnFilters,
    ): array {
        $filters = new ColumnFilters($columnFilters);
        $where   = [];
        $params  = [];

        if ($globalSearch !== null && trim($globalSearch) !== '') {
            // Each column gets its own named placeholder — PDO does not allow
            // reuse of the same placeholder within a single statement.
            $where[]                 = "(`r`.`base_currency_code` LIKE :global_base ESCAPE '!' OR `r`.`target_currency_code` LIKE :global_target ESCAPE '!')";
            $searchVal               = LikePattern::contains(trim($globalSearch));
            $params['global_base']   = $searchVal;
            $params['global_target'] = $searchVal;
        }

        $providerId = $filters->id('provider_id');
        if ($providerId !== null) {
            $where[]               = '`r`.`provider_id` = :provider_id';
            $params['provider_id'] = $providerId;
        }

        $isActive = $filters->flag('is_active');
        if ($isActive !== null) {
            $where[]             = '`r`.`is_active` = :is_active';
            $params['is_active'] = $isActive;
        }

        $base = $filters->text('base_currency_code');
        if ($base !== null) {
            $where[]             = '`r`.`base_currency_code` = :base_code';
            $params['base_code'] = strtoupper(trim($base));
        }

        $where[] = $filters->flag('deleted') === 1
            ? 'r.deleted_at IS NOT NULL'
            : 'r.deleted_at IS NULL';

        // $where always contains at least the deleted_at condition — never empty.
        $whereSql = 'WHERE ' . implode(' AND ', $where);

        $from = "FROM `maa_er_rates` `r`
           INNER JOIN `maa_er_providers` `p` ON `p`.`id` = `r`.`provider_id`
                {$whereSql}";

        return $this->pages->read(new PdoPaginationQueryDescriptor(
            totalSql: 'SELECT COUNT(*) FROM `maa_er_rates`',
            totalParams: [],
            filteredCountSql: "SELECT COUNT(*) {$from}",
            filteredCountParams: $params,
            dataSql: "SELECT `r`.`id`, `r`.`provider_id`, `r`.`base_currency_code`,
                    `r`.`target_currency_code`, `r`.`rate`, `r`.`is_active`, `r`.`display_order`,
                    `p`.`name` AS `provider_name`
               {$from}",
            dataParams: $params,
        ), $page, $perPage, $this->hydrateListItem(...));
    }

    // =========================================================
    //  Hydration
    // =========================================================

    /** @param array<string, mixed> $row */
    private function hydrateDetail(array $row): RateDTO
    {
        $id           = $row['id']            ?? null;
        $providerId   = $row['provider_id']   ?? null;
        $isActive     = $row['is_active']     ?? null;
        $displayOrder = $row['display_order'] ?? null;
        $updatedAt    = $row['updated_at']    ?? null;
        $deletedAt    = $row['deleted_at']    ?? null;

        return new RateDTO(
            id: (is_int($id)           || is_string($id)) ? (int) $id : 0,
            providerId: (is_int($providerId)   || is_string($providerId)) ? (int) $providerId : 0,
            providerName: is_string($row['provider_name'] ?? null) ? (string) $row['provider_name'] : '',
            providerCode: is_string($row['provider_code'] ?? null) ? (string) $row['provider_code'] : '',
            baseCurrencyCode: is_string($row['base_currency_code'] ?? null) ? (string) $row['base_currency_code'] : '',
            targetCurrencyCode: is_string($row['target_currency_code'] ?? null) ? (string) $row['target_currency_code'] : '',
            rate: is_string($row['rate'] ?? null) ? (string) $row['rate'] : '0',
            isActive: (is_int($isActive)     || is_string($isActive))     && (int) $isActive     === 1,
            displayOrder: (is_int($displayOrder) || is_string($displayOrder)) ? (int) $displayOrder : 0,
            createdAt: is_string($row['created_at'] ?? null) ? (string) $row['created_at'] : '',
            updatedAt: is_string($updatedAt) ? $updatedAt : null,
            deletedAt: is_string($deletedAt) ? $deletedAt : null,
        );
    }

    /** @param array<string, mixed> $row */
    private function hydrateListItem(array $row): RateListItemDTO
    {
        $id           = $row['id']            ?? null;
        $providerId   = $row['provider_id']   ?? null;
        $isActive     = $row['is_active']     ?? null;
        $displayOrder = $row['display_order'] ?? null;

        return new RateListItemDTO(
            id: (is_int($id)           || is_string($id)) ? (int) $id : 0,
            providerId: (is_int($providerId)   || is_string($providerId)) ? (int) $providerId : 0,
            providerName: is_string($row['provider_name'] ?? null) ? (string) $row['provider_name'] : '',
            baseCurrencyCode: is_string($row['base_currency_code'] ?? null) ? (string) $row['base_currency_code'] : '',
            targetCurrencyCode: is_string($row['target_currency_code'] ?? null) ? (string) $row['target_currency_code'] : '',
            rate: is_string($row['rate'] ?? null) ? (string) $row['rate'] : '0',
            isActive: (is_int($isActive)     || is_string($isActive))     && (int) $isActive     === 1,
            displayOrder: (is_int($displayOrder) || is_string($displayOrder)) ? (int) $displayOrder : 0,
        );
    }
}
