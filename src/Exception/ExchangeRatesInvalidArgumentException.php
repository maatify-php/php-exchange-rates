<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Exception;

use Maatify\Exceptions\Exception\Validation\InvalidArgumentMaatifyException;
use Maatify\ExchangeRates\Common\ShownInput;

/** Input that no state of the data could make acceptable. */
final class ExchangeRatesInvalidArgumentException extends InvalidArgumentMaatifyException implements ExchangeRatesExceptionInterface
{
    public static function connectionNotThrowing(): self
    {
        return new self('ExchangeRates: the connection must throw its errors. Set PDO::ATTR_ERRMODE to PDO::ERRMODE_EXCEPTION.');
    }

    public static function connectionRewritesRows(): self
    {
        return new self('ExchangeRates: the connection changes the rows it reads. Leave PDO::ATTR_CASE, PDO::ATTR_ORACLE_NULLS and PDO::ATTR_FETCH_TABLE_NAMES at their defaults.');
    }

    public static function connectionNotMySql(string $driver): self
    {
        return new self('ExchangeRates: the connection must be to MySQL or MariaDB through pdo_mysql, not [' . ShownInput::of($driver) . '].');
    }

    public static function emptyField(string $field): self
    {
        return new self("ExchangeRates: field [{$field}] must not be empty.");
    }

    public static function invalidId(string $field): self
    {
        return new self("ExchangeRates: field [{$field}] must be a positive integer >= 1.");
    }

    public static function invalidFlag(string $field): self
    {
        return new self("ExchangeRates: field [{$field}] must be 0 or 1.");
    }

    public static function invalidDecimal(string $field, string $given): self
    {
        $given = ShownInput::of($given);

        return new self("ExchangeRates: invalid decimal for [{$field}]: [{$given}]. Expected format: digits with up to 10 decimal places.");
    }

    public static function invalidAmount(string $given): self
    {
        $given = ShownInput::of($given);

        return new self("ExchangeRates: invalid decimal for [amount]: [{$given}]. Expected format: digits, with decimal places if needed.");
    }

    public static function invalidCurrencyCode(string $field, string $given): self
    {
        $given = ShownInput::of($given);

        return new self("ExchangeRates: [{$field}] must be a valid ISO 4217 code (3 uppercase A-Z letters). Got [{$given}].");
    }

    public static function sameCurrencyPair(): self
    {
        return new self("ExchangeRates: base_currency_code and target_currency_code must be different.");
    }

    public static function rateMustBePositive(string $given): self
    {
        $given = ShownInput::of($given);

        return new self("ExchangeRates: rate must be greater than zero. Got [{$given}].");
    }

    public static function invalidDatetime(string $field, string $given): self
    {
        $given = ShownInput::of($given);

        return new self("ExchangeRates: [{$field}] must be a valid datetime string (Y-m-d H:i:s). Got [{$given}].");
    }

    public static function momentInTheFuture(string $field, string $given): self
    {
        return new self("ExchangeRates: [{$field}] must not be in the future. Got [{$given}].");
    }

    public static function fieldTooLong(string $field, int $max): self
    {
        return new self("ExchangeRates: field [{$field}] must not exceed {$max} characters.");
    }

    public static function invalidScale(int $given, int $max): self
    {
        return new self("ExchangeRates: [scale] must be between 0 and {$max}. Got [{$given}].");
    }

    public static function invalidText(string $field): self
    {
        return new self("ExchangeRates: field [{$field}] must be valid UTF-8 text.");
    }

    public static function fieldTooLarge(string $field, int $maxBytes): self
    {
        return new self("ExchangeRates: field [{$field}] must not exceed {$maxBytes} bytes.");
    }

    public static function rateTooLarge(string $given, string $limit): self
    {
        $given = ShownInput::of($given);

        return new self("ExchangeRates: rate must be less than {$limit}. Got [{$given}].");
    }
}
