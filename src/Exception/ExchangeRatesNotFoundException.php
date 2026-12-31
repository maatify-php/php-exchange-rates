<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Exception;

use Maatify\Exceptions\Exception\NotFound\ResourceNotFoundMaatifyException;
use Maatify\ExchangeRates\Common\ShownInput;

/** A record that does not exist or is deleted. */
final class ExchangeRatesNotFoundException extends ResourceNotFoundMaatifyException implements ExchangeRatesExceptionInterface
{
    public static function withId(int $id, ?\Throwable $previous = null): self
    {
        return new self("ExchangeRates: record with id [{$id}] not found.", previous: $previous);
    }

    public static function withCode(string $code): self
    {
        return new self('ExchangeRates: record with code [' . ShownInput::of($code) . '] not found.');
    }

    public static function withPair(string $base, string $target): self
    {
        return new self('ExchangeRates: no active rate found for pair [' . ShownInput::of($base) . '/' . ShownInput::of($target) . '].');
    }

    public static function providerByCode(string $code): self
    {
        return new self('ExchangeRates: provider [' . ShownInput::of($code) . '] does not exist. Add it with ExchangeRatesManager::addProvider() first.');
    }

    public static function rateOfProvider(string $code, string $base, string $target): self
    {
        return new self('ExchangeRates: provider [' . ShownInput::of($code) . '] has no rate from ' . $base . ' to ' . $target . '. Set one with setRate() first.');
    }

    public static function noRate(string $base, string $target): self
    {
        return new self("ExchangeRates: there is no rate from {$base} to {$target}.");
    }

    public static function withRateId(int $rateId): self
    {
        return new self("ExchangeRates: no history found for rate_id [{$rateId}].");
    }
}
