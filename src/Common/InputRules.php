<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Common;

use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;

/**
 * The input rules that several commands and services share. A value that passes
 * them fits its column, so bad input never ends in a database error.
 *
 * @internal
 */
final class InputRules
{
    /** The first value that DECIMAL(24,10) cannot hold. */
    private const string RATE_LIMIT = '100000000000000';

    /** What a TEXT column holds. */
    private const int TEXT_BYTES = 65535;

    private function __construct() {}

    /** @throws ExchangeRatesInvalidArgumentException */
    public static function requiredText(string $field, string $value, int $maxCharacters): void
    {
        self::utf8($field, $value);
        if (trim($value) === '') {
            throw ExchangeRatesInvalidArgumentException::emptyField($field);
        }
        if (mb_strlen($value, 'UTF-8') > $maxCharacters) {
            throw ExchangeRatesInvalidArgumentException::fieldTooLong($field, $maxCharacters);
        }
    }

    /** @throws ExchangeRatesInvalidArgumentException */
    public static function longText(string $field, ?string $value): void
    {
        if ($value === null) {
            return;
        }

        self::utf8($field, $value);
        if (strlen($value) > self::TEXT_BYTES) {
            throw ExchangeRatesInvalidArgumentException::fieldTooLarge($field, self::TEXT_BYTES);
        }
    }

    /**
     * The code as it is stored: without the spaces around it, in capitals.
     *
     * @throws ExchangeRatesInvalidArgumentException
     */
    public static function currency(string $field, string $value): string
    {
        $code = strtoupper(trim($value));
        if (preg_match('/\A[A-Z]{3}\z/', $code) !== 1) {
            throw ExchangeRatesInvalidArgumentException::invalidCurrencyCode($field, $value);
        }

        return $code;
    }

    /**
     * The code of a provider as it is stored: without the spaces around it, in capitals.
     *
     * @throws ExchangeRatesInvalidArgumentException
     */
    public static function providerCode(string $value): string
    {
        $code = strtoupper(trim($value));
        self::requiredText('code', $code, 50);

        return $code;
    }

    /**
     * @phpstan-assert numeric-string $value
     *
     * @throws ExchangeRatesInvalidArgumentException
     */
    public static function rate(string $value): void
    {
        if (! is_numeric($value) || preg_match('/\A\d+(?:\.\d{1,10})?\z/', $value) !== 1) {
            throw ExchangeRatesInvalidArgumentException::invalidDecimal('rate', $value);
        }
        if (bccomp($value, '0', 10) !== 1) {
            throw ExchangeRatesInvalidArgumentException::rateMustBePositive($value);
        }
        if (bccomp($value, self::RATE_LIMIT, 10) !== -1) {
            throw ExchangeRatesInvalidArgumentException::rateTooLarge($value, self::RATE_LIMIT);
        }
    }

    /**
     * @phpstan-assert numeric-string $value
     *
     * @throws ExchangeRatesInvalidArgumentException
     */
    public static function amount(string $value): void
    {
        if (! is_numeric($value) || preg_match('/\A\d+(?:\.\d+)?\z/', $value) !== 1) {
            throw ExchangeRatesInvalidArgumentException::invalidAmount($value);
        }
    }

    /**
     * A moment is a date and a wall clock time, as the column stores them. No time
     * zone takes part, so an hour that a zone skips once a year is valid.
     *
     * @throws ExchangeRatesInvalidArgumentException
     */
    public static function moment(string $field, string $value): void
    {
        if (preg_match('/\A(\d{4})-(\d{2})-(\d{2}) (?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d\z/', $value, $part) !== 1
            || ! checkdate((int) $part[2], (int) $part[3], (int) $part[1])
        ) {
            throw ExchangeRatesInvalidArgumentException::invalidDatetime($field, $value);
        }
    }

    private static function utf8(string $field, string $value): void
    {
        if (! mb_check_encoding($value, 'UTF-8')) {
            throw ExchangeRatesInvalidArgumentException::invalidText($field);
        }
    }
}
