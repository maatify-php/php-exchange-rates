<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Provider\Management\Command;

use Maatify\ExchangeRates\Common\InputRules;
use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;

/**
 * Self-validating command for updating a provider.
 *
 * Note: code is immutable after creation — not updatable via this command.
 */
final readonly class UpdateProviderCommand
{
    public function __construct(
        public int     $id,
        public string  $name,
        public ?string $description,
    ) {
        if ($id < 1) {
            throw ExchangeRatesInvalidArgumentException::invalidId('id');
        }
        InputRules::requiredText('name', $name, 100);
        InputRules::longText('description', $description);
    }
}
