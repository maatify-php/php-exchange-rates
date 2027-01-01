<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Rate\Management\Repository;

use Maatify\ExchangeRates\Rate\Management\DTO\RateDTO;
use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;

interface RateQueryRepositoryInterface
{
    /**
     * Find a rate by id. Returns null if not found (active or deleted).
     */
    public function findById(int $id): ?RateDTO;

    /**
     * Paginated list with optional global search and column filters.
     *
     * @param  array<string, mixed>       $columnFilters
     * @return array{data: list<\Maatify\ExchangeRates\Rate\Management\DTO\RateListItemDTO>, pagination: array{page: int, per_page: int, total: int, filtered: int}}
     *
     * @throws ExchangeRatesInvalidArgumentException  When a filter cannot be used
     */
    public function list(
        int     $page,
        int     $perPage,
        ?string $globalSearch,
        array   $columnFilters,
    ): array;
}
