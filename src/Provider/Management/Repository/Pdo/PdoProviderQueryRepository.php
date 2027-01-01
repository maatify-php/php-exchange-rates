<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Provider\Management\Repository\Pdo;

use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;
use Maatify\ExchangeRates\Common\ColumnFilters;
use Maatify\ExchangeRates\Provider\Management\Repository\ProviderQueryRepositoryInterface;
use Maatify\ExchangeRates\Provider\Management\DTO\ProviderDTO;
use Maatify\ExchangeRates\Provider\Management\DTO\ProviderListItemDTO;
use Maatify\ExchangeRates\Repository\Pdo\LikePattern;
use Maatify\ExchangeRates\Repository\Pdo\PageReader;
use Maatify\PhpPersistence\Pagination\Config\PaginationConfig;
use Maatify\PhpPersistence\Pagination\Criteria\PdoPaginationQueryDescriptor;
use Maatify\PhpPersistence\Pagination\Enum\SortDirectionEnum;
use Maatify\PhpPersistence\Pagination\ValueObject\SortWhitelist;
use Maatify\ExchangeRates\Repository\Pdo\UsableConnection;
use PDO;

final class PdoProviderQueryRepository implements ProviderQueryRepositoryInterface
{
    private readonly PageReader $pages;

    /** @throws ExchangeRatesInvalidArgumentException for a connection that does not throw its errors or changes the rows it reads */
    public function __construct(private readonly PDO $pdo)
    {
        UsableConnection::assert($pdo);
        $this->pages = new PageReader($pdo, new PaginationConfig(
            new SortWhitelist(['place' => 'p.display_order', 'id' => 'p.id']),
            'place',
            SortDirectionEnum::Asc,
            'id',
            SortDirectionEnum::Asc,
            maxPerPage: PHP_INT_MAX,
        ));
    }

    // =========================================================
    //  Single-row lookups
    // =========================================================

    /**
     * Find a provider by id. Includes soft-deleted rows.
     * Callers must check $dto->deletedAt to determine deletion status.
     */
    public function findById(int $id): ?ProviderDTO
    {
        $stmt = $this->pdo->prepare(
            'SELECT `id`, `name`, `code`, `description`, `is_active`, `display_order`,
                    `created_at`, `updated_at`, `deleted_at`
               FROM `maa_er_providers`
              WHERE `id` = :id
              LIMIT 1',
        );
        $stmt->execute(['id' => $id]);

        /** @var array<string, mixed>|false $row */
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $this->hydrateDetail($row);
    }

    /**
     * Find a provider by code. Includes inactive providers, excludes soft-deleted rows.
     */
    public function findByCode(string $code): ?ProviderDTO
    {
        $stmt = $this->pdo->prepare(
            'SELECT `id`, `name`, `code`, `description`, `is_active`, `display_order`,
                    `created_at`, `updated_at`, `deleted_at`
               FROM `maa_er_providers`
              WHERE `code` = :code
                AND `deleted_at` IS NULL
              LIMIT 1',
        );
        $stmt->execute(['code' => strtoupper(trim($code))]);

        /** @var array<string, mixed>|false $row */
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $this->hydrateDetail($row);
    }

    // =========================================================
    //  Paginated list
    // =========================================================

    /**
     * @param  array<string, mixed>       $columnFilters
     * @return array{data: list<ProviderListItemDTO>, pagination: array{page: int, per_page: int, total: int, filtered: int}}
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
            $where[]               = "(`p`.`name` LIKE :global_name ESCAPE '!' OR `p`.`code` LIKE :global_code ESCAPE '!')";
            $searchVal             = LikePattern::contains(trim($globalSearch));
            $params['global_name'] = $searchVal;
            $params['global_code'] = $searchVal;
        }

        $name = $filters->text('name');
        if ($name !== null) {
            $where[]        = '`p`.`name` = :name';
            $params['name'] = $name;
        }

        $code = $filters->text('code');
        if ($code !== null) {
            $where[]        = '`p`.`code` = :code';
            $params['code'] = strtoupper(trim($code));
        }

        $isActive = $filters->flag('is_active');
        if ($isActive !== null) {
            $where[]             = '`p`.`is_active` = :is_active';
            $params['is_active'] = $isActive;
        }

        $where[] = $filters->flag('deleted') === 1
            ? 'p.deleted_at IS NOT NULL'
            : 'p.deleted_at IS NULL';

        // $where always contains at least the deleted_at condition — never empty.
        $whereSql = 'WHERE ' . implode(' AND ', $where);

        return $this->pages->read(new PdoPaginationQueryDescriptor(
            totalSql: 'SELECT COUNT(*) FROM `maa_er_providers`',
            totalParams: [],
            filteredCountSql: "SELECT COUNT(*) FROM `maa_er_providers` `p` {$whereSql}",
            filteredCountParams: $params,
            dataSql: "SELECT `p`.`id`, `p`.`name`, `p`.`code`, `p`.`is_active`,
                    `p`.`display_order`, `p`.`created_at`
               FROM `maa_er_providers` `p`
               {$whereSql}",
            dataParams: $params,
        ), $page, $perPage, $this->hydrateListItem(...));
    }

    // =========================================================
    //  Hydration
    // =========================================================

    /** @param array<string, mixed> $row */
    private function hydrateDetail(array $row): ProviderDTO
    {
        $id           = $row['id']            ?? null;
        $isActive     = $row['is_active']     ?? null;
        $displayOrder = $row['display_order'] ?? null;
        $updatedAt    = $row['updated_at']    ?? null;
        $deletedAt    = $row['deleted_at']    ?? null;

        return new ProviderDTO(
            id: (is_int($id)       || is_string($id)) ? (int) $id : 0,
            name: is_string($row['name'] ?? null) ? (string) $row['name'] : '',
            code: is_string($row['code'] ?? null) ? (string) $row['code'] : '',
            description: is_string($row['description'] ?? null) ? (string) $row['description'] : null,
            isActive: (is_int($isActive) || is_string($isActive))  && (int) $isActive === 1,
            displayOrder: (is_int($displayOrder) || is_string($displayOrder)) ? (int) $displayOrder : 0,
            createdAt: is_string($row['created_at'] ?? null) ? (string) $row['created_at'] : '',
            updatedAt: is_string($updatedAt) ? $updatedAt : null,
            deletedAt: is_string($deletedAt) ? $deletedAt : null,
        );
    }

    /** @param array<string, mixed> $row */
    private function hydrateListItem(array $row): ProviderListItemDTO
    {
        $id           = $row['id']            ?? null;
        $isActive     = $row['is_active']     ?? null;
        $displayOrder = $row['display_order'] ?? null;

        return new ProviderListItemDTO(
            id: (is_int($id)       || is_string($id)) ? (int) $id : 0,
            name: is_string($row['name'] ?? null) ? (string) $row['name'] : '',
            code: is_string($row['code'] ?? null) ? (string) $row['code'] : '',
            isActive: (is_int($isActive)     || is_string($isActive))     && (int) $isActive     === 1,
            displayOrder: (is_int($displayOrder) || is_string($displayOrder)) ? (int) $displayOrder : 0,
            createdAt: is_string($row['created_at'] ?? null) ? (string) $row['created_at'] : '',
        );
    }
}
