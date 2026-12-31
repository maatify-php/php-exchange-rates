<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Enum;

/** What an update of a rate did with the value it was given. */
enum RateUpdateResultEnum: string
{
    /** The value is the current rate now. */
    case CurrentChanged = 'current_changed';

    /** The value was the current rate already, and its moment is not older than the latest one. */
    case CurrentConfirmed = 'current_confirmed';

    /** The moment is older than the latest one. The value is in the history, and the current rate did not change. */
    case HistoryOnly = 'history_only';
}
