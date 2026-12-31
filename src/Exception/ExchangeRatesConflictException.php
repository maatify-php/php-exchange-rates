<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Exception;

use Maatify\Exceptions\Exception\Conflict\GenericConflictMaatifyException;
use Maatify\ExchangeRates\Common\ShownInput;

/** A valid request that the current state of the provider or the rate does not allow. */
final class ExchangeRatesConflictException extends GenericConflictMaatifyException implements ExchangeRatesExceptionInterface
{
    public static function providerIsDeleted(int $providerId): self
    {
        return new self(
            "ExchangeRates: provider_id [{$providerId}] is soft-deleted and cannot be used for new rates.",
        );
    }

    public static function providerCodeIsDeleted(string $code): self
    {
        return new self('ExchangeRates: provider [' . ShownInput::of($code) . '] is deleted. Bring it back with restoreProvider() first.');
    }

    public static function providerCodeIsDisabled(string $code): self
    {
        return new self('ExchangeRates: provider [' . ShownInput::of($code) . '] is disabled. Enable it with enableProvider() before adding a new pair.');
    }

    public static function rateIsDisabled(string $base, string $target): self
    {
        return new self("ExchangeRates: a rate from {$base} to {$target} exists, but it or its provider is disabled.");
    }

    public static function rateOfCodeIsDeleted(string $code, string $base, string $target): self
    {
        return new self('ExchangeRates: the rate from ' . $base . ' to ' . $target . ' of provider [' . ShownInput::of($code) . '] is deleted. Bring it back with restoreRate() first.');
    }

    public static function providerIsInactive(int $providerId): self
    {
        return new self(
            "ExchangeRates: provider_id [{$providerId}] is inactive. Activate it before creating rates.",
        );
    }

    public static function rateOfDeletedProvider(int $rateId, int $providerId): self
    {
        return new self(
            "ExchangeRates: rate_id [{$rateId}] cannot be restored while provider_id [{$providerId}] is soft-deleted. Restore the provider first.",
        );
    }

    public static function rateValueUnchanged(int $rateId): self
    {
        return new self(
            "ExchangeRates: rate_id [{$rateId}] already has the submitted value. No change recorded.",
        );
    }
}
