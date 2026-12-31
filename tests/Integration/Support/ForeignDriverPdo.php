<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Integration\Support;

use PDO;

/** A connection that says it belongs to another driver. */
final class ForeignDriverPdo extends PDO
{
    public function getAttribute(int $attribute): mixed
    {
        return $attribute === PDO::ATTR_DRIVER_NAME ? 'sqlite' : parent::getAttribute($attribute);
    }
}
