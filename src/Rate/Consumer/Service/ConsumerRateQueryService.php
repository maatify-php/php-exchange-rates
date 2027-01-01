<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Rate\Consumer\Service;

use Maatify\ExchangeRates\Rate\Consumer\Repository\ConsumerRateQueryRepositoryInterface;
use Maatify\ExchangeRates\Rate\Consumer\DTO\ConsumerRateCollectionDTO;
use Maatify\ExchangeRates\Common\InputRules;
use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;

/**
 * Primary public API for exchange-rate lookups and conversion.
 *
 * Rate arithmetic uses bcmath — never native float.
 * All monetary values are handled as strings throughout.
 *
 * Usage examples:
 *
 *   $rate = $service->currentRate('USD', 'EGP');
 *   // '48.7500000000' or null
 *
 *   $egp = $service->convert('100.00', 'USD', 'EGP', null, 2);
 *   // '4875.00' or null
 */
final class ConsumerRateQueryService
{
    /** More decimal places than any amount needs. BCMath would accept far more and run out of memory. */
    public const int MAX_SCALE = 1000;

    public function __construct(
        private readonly ConsumerRateQueryRepositoryInterface $queryRepo,
    ) {}

    /**
     * Return the current rate string for a currency pair.
     *
     * @param  string   $baseCurrencyCode    ISO 4217 e.g. 'USD'
     * @param  string   $targetCurrencyCode  ISO 4217 e.g. 'EGP'
     * @param  int|null $providerId          null = first active provider by display_order
     * @return string|null                   Decimal string or null if no rate found
     *
     * @throws ExchangeRatesInvalidArgumentException  When a code is not a currency code
     */
    public function currentRate(
        string  $baseCurrencyCode,
        string  $targetCurrencyCode,
        ?int    $providerId = null,
    ): ?string {
        return $this->queryRepo->findCurrentRate(
            $baseCurrencyCode,
            $targetCurrencyCode,
            $providerId,
        );
    }

    /**
     * Convert an amount from one currency to another.
     *
     * @param  string   $amount              Decimal string e.g. '100.00'
     * @param  string   $baseCurrencyCode
     * @param  string   $targetCurrencyCode
     * @param  int|null $providerId
     * @param  int      $scale               Decimal places in result, 0 to 1000 (default 2)
     * @return string|null                   Converted amount as decimal string, or null if no rate
     *
     * @throws ExchangeRatesInvalidArgumentException  When the amount, the scale or a currency code is invalid
     */
    public function convert(
        string  $amount,
        string  $baseCurrencyCode,
        string  $targetCurrencyCode,
        ?int    $providerId = null,
        int     $scale      = 2,
    ): ?string {
        if ($scale < 0 || $scale > self::MAX_SCALE) {
            throw ExchangeRatesInvalidArgumentException::invalidScale($scale, self::MAX_SCALE);
        }

        InputRules::amount($amount);

        $rate = $this->queryRepo->findCurrentRate(
            $baseCurrencyCode,
            $targetCurrencyCode,
            $providerId,
        );

        if ($rate === null) {
            return null;
        }

        return bcmul($amount, $rate, $scale);
    }

    /**
     * Return all active rates for a base currency.
     *
     * @throws ExchangeRatesInvalidArgumentException  When a code is not a currency code
     */
    public function activeRatesForBase(
        string  $baseCurrencyCode,
        ?int    $providerId = null,
    ): ConsumerRateCollectionDTO {
        return $this->queryRepo->listActiveForBase($baseCurrencyCode, $providerId);
    }
}
