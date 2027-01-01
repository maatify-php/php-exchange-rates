<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Repository\Pdo;

use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;
use PDO;

/**
 * The repositories read their rows by column name, and take a NULL for "not deleted". A connection that renames the
 * columns or turns a NULL into a text would have every row read as another one, so it is refused.
 *
 * @internal
 */
final class RowShape
{
    private function __construct() {}

    /** @throws ExchangeRatesInvalidArgumentException */
    public static function assertKept(PDO $pdo): void
    {
        if ($pdo->getAttribute(PDO::ATTR_CASE) === PDO::CASE_UPPER
            || $pdo->getAttribute(PDO::ATTR_ORACLE_NULLS) === PDO::NULL_TO_STRING
            || $pdo->getAttribute(PDO::ATTR_FETCH_TABLE_NAMES) === true
        ) {
            throw ExchangeRatesInvalidArgumentException::connectionRewritesRows();
        }
    }
}
