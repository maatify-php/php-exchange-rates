<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Exception;

use Maatify\Exceptions\Contracts\ErrorCodeInterface;
use Maatify\Exceptions\Exception\System\SystemMaatifyException;
use Maatify\ExchangeRates\Enum\ExchangeRatesErrorCodeEnum;

/** The database could not do its part now, and PDO reports no error. An error that PDO throws is not wrapped in this exception. */
final class ExchangeRatesStorageException extends SystemMaatifyException implements ExchangeRatesExceptionInterface
{
    /** Nothing was written, and the same write can succeed a moment later. */
    public static function orderIsBusy(): self
    {
        return new self(
            'ExchangeRates: the display order is being changed by another write. Try again.',
            isRetryableOverride: true,
        );
    }

    protected function defaultErrorCode(): ErrorCodeInterface
    {
        return ExchangeRatesErrorCodeEnum::StorageFailure;
    }
}
