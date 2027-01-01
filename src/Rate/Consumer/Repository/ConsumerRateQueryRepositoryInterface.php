<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Rate\Consumer\Repository;

use Maatify\ExchangeRates\Rate\Consumer\DTO\ConsumerRateCollectionDTO;
use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;

interface ConsumerRateQueryRepositoryInterface
{
    /**
     * Return the current rate string for a pair.
     * Returns null when no active rate is found.
     *
     * @param  string  $baseCurrencyCode    ISO 4217
     * @param  string  $targetCurrencyCode  ISO 4217
     * @param  int|null $providerId          null = any provider (ordered by display_order)
     * @return numeric-string|null
     *
     * @throws ExchangeRatesInvalidArgumentException  When a code is not a currency code
     */
    public function findCurrentRate(
        string  $baseCurrencyCode,
        string  $targetCurrencyCode,
        ?int    $providerId,
    ): ?string;

    /**
     * Return all active rates for a base currency.
     *
     * @throws ExchangeRatesInvalidArgumentException  When a code is not a currency code
     */
    public function listActiveForBase(
        string  $baseCurrencyCode,
        ?int    $providerId,
    ): ConsumerRateCollectionDTO;
}
