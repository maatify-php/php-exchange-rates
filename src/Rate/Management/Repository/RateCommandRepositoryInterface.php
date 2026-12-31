<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Rate\Management\Repository;

use Maatify\ExchangeRates\Enum\RateUpdateResultEnum;
use Maatify\ExchangeRates\Exception\ExchangeRatesCodeAlreadyExistsException;
use Maatify\ExchangeRates\Exception\ExchangeRatesConflictException;
use Maatify\ExchangeRates\Exception\ExchangeRatesNotFoundException;
use Maatify\ExchangeRates\Exception\ExchangeRatesStorageException;
use Maatify\ExchangeRates\Exception\ExchangeRatesTransactionException;
use Maatify\ExchangeRates\Rate\Management\Command\CreateRateCommand;
use Maatify\ExchangeRates\Rate\Management\Command\UpdateRateCommand;

/**
 * Every method is one complete write. It decides from the rows it has locked, saves all of its changes or
 * none, and refuses to run inside a transaction of the caller.
 *
 * @throws ExchangeRatesTransactionException from every method, when a transaction is open
 */
interface RateCommandRepositoryInterface
{
    /**
     * Insert a new rate, archive it to history, auto-assign display_order.
     * Returns new row id.
     *
     * @throws ExchangeRatesCodeAlreadyExistsException the provider already has the pair, also when it is deleted
     * @throws ExchangeRatesNotFoundException          the provider does not exist
     * @throws ExchangeRatesConflictException          the provider is deleted or inactive
     */
    public function create(CreateRateCommand $command): int;

    /**
     * Take a new value of the rate. The history is ordered by the moment, and the current rate is the value of
     * the latest one.
     *
     * - Without a moment the value becomes current, recorded at the later of now and the latest moment.
     * - With a moment older than the latest one it is only recorded, and the current rate stays.
     * - The current value with a moment is recorded as a confirmation. So is the current value without one when the
     *   command says confirmsUnchanged; an implementation of your own must read it too.
     *
     * A value already recorded at its moment is not recorded again, unless it becomes current.
     * Returns null when the rate is deleted.
     *
     * @throws ExchangeRatesConflictException the rate already has this value, no moment was given and the command
     *                                        does not say confirmsUnchanged
     * @throws ExchangeRatesNotFoundException the rate does not exist
     */
    public function updateRate(UpdateRateCommand $command): ?RateUpdateResultEnum;

    /**
     * Set is_active. Returns true when the rate has this status afterwards, also when it had it
     * before, and false when the rate is missing or deleted.
     */
    public function updateStatus(int $id, bool $isActive): bool;

    /**
     * Move display_order within provider scope. A place below 1 means the start, and one after the last means
     * the end. Returns true if changed.
     *
     * @throws ExchangeRatesNotFoundException the rate is missing or deleted
     * @throws ExchangeRatesStorageException  another write kept changing the display order for too long
     */
    public function updateDisplayOrder(int $id, int $displayOrder): bool;

    /**
     * Soft-delete: set deleted_at to the time of the clock. Returns false when the rate is
     * missing or already deleted.
     */
    public function softDelete(int $id): bool;

    /**
     * Undo a soft-delete: clear deleted_at, set the rate inactive and put it after the last one of its
     * provider. The value and the history stay. A rate that is not deleted stays as it is. Returns false when
     * it is missing. A rate of a deleted provider is refused, also when the rate itself is not deleted.
     *
     * @throws ExchangeRatesConflictException the provider of the rate is deleted
     */
    public function restore(int $id): bool;
}
