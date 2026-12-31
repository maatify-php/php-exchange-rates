<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Exception;

use Maatify\Exceptions\Contracts\ErrorCodeInterface;
use Maatify\ExchangeRates\Enum\ExchangeRatesErrorCodeEnum;

/** A write for the transaction of the caller was called, and no transaction is open. */
final class ExchangeRatesNoTransactionException extends ExchangeRatesTransactionException
{
    public static function noneIsOpen(): self
    {
        return new self('ExchangeRates: no transaction is open on this connection. Begin one, or write through ExchangeRatesManager.');
    }

    protected function defaultErrorCode(): ErrorCodeInterface
    {
        return ExchangeRatesErrorCodeEnum::TransactionNotOpen;
    }
}
