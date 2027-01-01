<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\RateHistory\Management\Service;

use Maatify\ExchangeRates\RateHistory\Management\Repository\RateHistoryQueryRepositoryInterface;
use Maatify\ExchangeRates\Common\InputRules;
use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;

final class RateHistoryQueryService
{
    public function __construct(
        private readonly RateHistoryQueryRepositoryInterface $queryRepo,
    ) {}

    /**
     * @return array{data: list<\Maatify\ExchangeRates\RateHistory\Management\DTO\RateHistoryListItemDTO>, pagination: array{page: int, per_page: int, total: int, filtered: int}}
     */
    public function listByRateId(int $rateId, int $page = 1, int $perPage = 20): array
    {
        return $this->queryRepo->listByRateId($rateId, $page, $perPage);
    }

    /**
     * @param array<string, mixed> $columnFilters
     * @return array{
     *     data: list<\Maatify\ExchangeRates\RateHistory\Management\DTO\RateHistoryListItemDTO>,
     *     pagination: array{
     *         page: int,
     *         per_page: int,
     *         total: int,
     *         filtered: int
     *     }
     * }
     *
     * @throws ExchangeRatesInvalidArgumentException  When a filter cannot be used
     */
    public function list(
        int $page,
        int $perPage,
        ?string $globalSearch,
        array $columnFilters,
    ): array {
        return $this->queryRepo->list(
            $page,
            $perPage,
            $globalSearch,
            $columnFilters,
        );
    }

    /**
     * @return array{data: list<\Maatify\ExchangeRates\RateHistory\Management\DTO\RateHistoryListItemDTO>, pagination: array{page: int, per_page: int, total: int, filtered: int}}
     *
     * @throws ExchangeRatesInvalidArgumentException  When a code is not a currency code
     */
    public function listByPair(
        string  $baseCurrencyCode,
        string  $targetCurrencyCode,
        int     $page       = 1,
        int     $perPage    = 30,
        ?int    $providerId = null,
    ): array {
        return $this->queryRepo->listByPair(
            $baseCurrencyCode,
            $targetCurrencyCode,
            $page,
            $perPage,
            $providerId,
        );
    }

    /**
     * Return the rate at a specific moment in time.
     *
     * @param  string  $atDatetime  Format: 'Y-m-d H:i:s'
     *
     * @throws ExchangeRatesInvalidArgumentException  When a code is not a currency code or the moment is not one
     */
    public function findRateAt(
        string  $baseCurrencyCode,
        string  $targetCurrencyCode,
        string  $atDatetime,
        ?int    $providerId = null,
    ): ?string {
        InputRules::moment('at_datetime', $atDatetime);

        return $this->queryRepo->findRateAt(
            $baseCurrencyCode,
            $targetCurrencyCode,
            $atDatetime,
            $providerId,
        );
    }
}
