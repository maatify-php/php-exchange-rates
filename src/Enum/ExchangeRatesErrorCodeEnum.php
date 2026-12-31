<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Enum;

use Maatify\Exceptions\Contracts\ErrorCodeInterface;

/** Error codes of the package, beside the shared codes its other exceptions use. */
enum ExchangeRatesErrorCodeEnum: string implements ErrorCodeInterface
{
    case StorageFailure         = 'EXCHANGE_RATES_STORAGE_FAILURE';
    case TransactionAlreadyOpen = 'EXCHANGE_RATES_TRANSACTION_ALREADY_OPEN';
    case TransactionNotOpen     = 'EXCHANGE_RATES_TRANSACTION_NOT_OPEN';

    public function getValue(): string
    {
        return $this->value;
    }
}
