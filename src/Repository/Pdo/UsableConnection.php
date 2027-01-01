<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Repository\Pdo;

use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;
use PDO;

/**
 * What every repository asks of its connection. A connection that does not throw would have a failed statement
 * pass unnoticed: a rate saved without its history row. The rows are read by column name, and a NULL is taken for
 * "not deleted", so a connection that renames the columns or turns a NULL into a text would have every row read as
 * another one.
 *
 * @internal
 */
final class UsableConnection
{
    private function __construct() {}

    /** @throws ExchangeRatesInvalidArgumentException */
    public static function assert(PDO $pdo): void
    {
        $errorMode = $pdo->getAttribute(PDO::ATTR_ERRMODE);
        if ($errorMode === PDO::ERRMODE_SILENT || $errorMode === PDO::ERRMODE_WARNING) {
            throw ExchangeRatesInvalidArgumentException::connectionNotThrowing();
        }
        if ($pdo->getAttribute(PDO::ATTR_CASE) === PDO::CASE_UPPER
            || $pdo->getAttribute(PDO::ATTR_ORACLE_NULLS) === PDO::NULL_TO_STRING
            || $pdo->getAttribute(PDO::ATTR_FETCH_TABLE_NAMES) === true
        ) {
            throw ExchangeRatesInvalidArgumentException::connectionRewritesRows();
        }
    }
}
