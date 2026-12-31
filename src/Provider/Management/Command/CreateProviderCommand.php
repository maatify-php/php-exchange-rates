<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Provider\Management\Command;

use Maatify\ExchangeRates\Common\InputRules;

/**
 * Self-validating command for creating a new provider.
 *
 * Rules (MODULE_BUILDING_STANDARD §7):
 *   - final readonly
 *   - All validation in constructor only
 *   - No business logic
 *   - code is uppercased here — stored uppercase, immutable after creation
 */
final readonly class CreateProviderCommand
{
    public string $code;

    public function __construct(
        public string  $name,
        string         $code,
        public ?string $description,
    ) {
        InputRules::requiredText('name', $name, 100);

        $code = strtoupper(trim($code));
        InputRules::requiredText('code', $code, 50);
        $this->code = $code;

        InputRules::longText('description', $description);
    }
}
