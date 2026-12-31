<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Rate\Management\Command;

use Maatify\ExchangeRates\Common\InputRules;
use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;

/**
 * Self-validating command for updating a rate's value.
 *
 * Only the rate value changes — pair and provider are identity, never updated.
 * recordedAt is the moment the provider published the value. It decides whether the value becomes current or
 * is only recorded; without it the value is current now.
 *
 * The current value without recordedAt is a conflict. With confirmsUnchanged it is instead recorded as a
 * confirmation that the value still holds now.
 */
final readonly class UpdateRateCommand
{
    public function __construct(
        public int     $id,
        public string  $rate,
        public ?string $recordedAt = null,
        public bool    $confirmsUnchanged = false,
    ) {
        if ($id < 1) {
            throw ExchangeRatesInvalidArgumentException::invalidId('id');
        }

        InputRules::rate($rate);
        if ($recordedAt !== null) {
            InputRules::moment('recorded_at', $recordedAt);
        }
    }
}
