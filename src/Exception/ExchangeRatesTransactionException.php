<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Exception;

use Maatify\Exceptions\Contracts\ErrorCodeInterface;
use Maatify\Exceptions\Exception\System\SystemMaatifyException;
use Maatify\ExchangeRates\Enum\ExchangeRatesErrorCodeEnum;

/** A write was called with the connection in the wrong state for it. The code that calls it has to change. */
class ExchangeRatesTransactionException extends SystemMaatifyException implements ExchangeRatesExceptionInterface
{
    public static function alreadyOpen(): self
    {
        return new self(
            'ExchangeRates: a transaction is already open on this connection.'
            . ' This write opens and commits its own, so commit or roll back first, or write through ExchangeRatesInTransaction.',
        );
    }

    protected function defaultErrorCode(): ErrorCodeInterface
    {
        return ExchangeRatesErrorCodeEnum::TransactionAlreadyOpen;
    }
}
