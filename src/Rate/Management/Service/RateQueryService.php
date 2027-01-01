<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Rate\Management\Service;

use Maatify\ExchangeRates\Rate\Management\Repository\RateQueryRepositoryInterface;
use Maatify\ExchangeRates\Rate\Management\DTO\RateDTO;
use Maatify\ExchangeRates\Exception\ExchangeRatesNotFoundException;
use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;

final class RateQueryService
{
    public function __construct(
        private readonly RateQueryRepositoryInterface $queryRepo,
    ) {}

    public function getById(int $id): RateDTO
    {
        $dto = $this->queryRepo->findById($id);
        if ($dto === null) {
            throw ExchangeRatesNotFoundException::withId($id);
        }
        return $dto;
    }

    /**
     * @param  array<string, mixed>       $columnFilters
     * @return array{data: list<\Maatify\ExchangeRates\Rate\Management\DTO\RateListItemDTO>, pagination: array{page: int, per_page: int, total: int, filtered: int}}
     *
     * @throws ExchangeRatesInvalidArgumentException  When a filter cannot be used
     */
    public function list(
        int     $page,
        int     $perPage,
        ?string $globalSearch = null,
        array   $columnFilters = [],
    ): array {
        return $this->queryRepo->list($page, $perPage, $globalSearch, $columnFilters);
    }
}
