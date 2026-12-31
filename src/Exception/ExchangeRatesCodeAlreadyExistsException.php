<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Exception;

use Maatify\Exceptions\Exception\Conflict\GenericConflictMaatifyException;

/** A provider code, or a pair of a provider, that is already in use. */
final class ExchangeRatesCodeAlreadyExistsException extends GenericConflictMaatifyException implements ExchangeRatesExceptionInterface
{
    public static function withCode(string $code, ?\Throwable $previous = null): self
    {
        return new self("ExchangeRates: provider code [{$code}] already exists.", previous: $previous);
    }

    public static function ofDeletedProvider(string $code, ?\Throwable $previous = null): self
    {
        return new self("ExchangeRates: provider code [{$code}] belongs to a deleted provider. Bring it back with restoreProvider().", previous: $previous);
    }

    public static function withPair(string $base, string $target, int $providerId, ?\Throwable $previous = null): self
    {
        return new self(
            "ExchangeRates: a rate for pair [{$base}/{$target}] already exists for provider_id [{$providerId}].",
            previous: $previous,
        );
    }
}
