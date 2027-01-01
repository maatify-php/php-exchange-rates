<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Common;

use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;

/**
 * The column filters of a list. A filter that is absent, null or blank asks for nothing. A value that the
 * filter cannot use is refused, so a value is never read as another one. A key a list does not ask for is not read.
 *
 * @internal
 */
final readonly class ColumnFilters
{
    /** @param array<string, mixed> $filters */
    public function __construct(private array $filters) {}

    /**
     * A positive integer, or its digits without a sign, a leading zero or anything around them.
     *
     * @throws ExchangeRatesInvalidArgumentException
     */
    public function id(string $key): ?int
    {
        $value = $this->given($key);
        if ($value === null) {
            return null;
        }
        // The round trip refuses digits that do not fit an integer.
        if (is_string($value) && preg_match('/\A[1-9][0-9]*\z/', $value) === 1 && (string) (int) $value === $value) {
            $value = (int) $value;
        }
        if (! is_int($value) || $value < 1) {
            throw ExchangeRatesInvalidArgumentException::invalidId($key);
        }

        return $value;
    }

    /**
     * @return 0|1|null
     *
     * @throws ExchangeRatesInvalidArgumentException
     */
    public function flag(string $key): ?int
    {
        return match ($this->given($key)) {
            null           => null,
            1, '1', true   => 1,
            0, '0', false  => 0,
            default        => throw ExchangeRatesInvalidArgumentException::invalidFlag($key),
        };
    }

    /**
     * The text as it was given.
     *
     * @throws ExchangeRatesInvalidArgumentException
     */
    public function text(string $key): ?string
    {
        $value = $this->given($key);
        if ($value === null) {
            return null;
        }
        if (! is_string($value) && ! is_int($value)) {
            throw ExchangeRatesInvalidArgumentException::invalidText($key);
        }

        return (string) $value;
    }

    /**
     * A moment as InputRules::moment() takes it, without the spaces around it.
     *
     * @throws ExchangeRatesInvalidArgumentException
     */
    public function moment(string $key): ?string
    {
        $value = $this->given($key);
        if ($value === null) {
            return null;
        }
        if (! is_string($value)) {
            throw ExchangeRatesInvalidArgumentException::invalidDatetime($key, get_debug_type($value));
        }
        $value = trim($value);
        InputRules::moment($key, $value);

        return $value;
    }

    private function given(string $key): mixed
    {
        $value = $this->filters[$key] ?? null;

        return is_string($value) && trim($value) === '' ? null : $value;
    }
}
