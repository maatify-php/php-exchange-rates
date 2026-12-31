<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Provider\Management\Repository;

use Maatify\ExchangeRates\Exception\ExchangeRatesCodeAlreadyExistsException;
use Maatify\ExchangeRates\Exception\ExchangeRatesNotFoundException;
use Maatify\ExchangeRates\Exception\ExchangeRatesStorageException;
use Maatify\ExchangeRates\Exception\ExchangeRatesTransactionException;
use Maatify\ExchangeRates\Provider\Management\Command\CreateProviderCommand;
use Maatify\ExchangeRates\Provider\Management\Command\UpdateProviderCommand;

/**
 * Every method is one complete write. It decides from the rows it has locked, saves all of its changes or
 * none, and refuses to run inside a transaction of the caller.
 *
 * @throws ExchangeRatesTransactionException from every method, when a transaction is open
 */
interface ProviderCommandRepositoryInterface
{
    /**
     * Insert a new provider. Auto-assigns display_order (global scope).
     * Returns the new row id.
     *
     * @throws ExchangeRatesCodeAlreadyExistsException a provider already has the code, also when it is deleted
     * @throws ExchangeRatesStorageException           another write kept changing the display order for too long
     */
    public function create(CreateProviderCommand $command): int;

    /**
     * Update name and description. Returns true when the provider has these values afterwards,
     * also when it had them before, and false when it is missing or deleted.
     */
    public function update(UpdateProviderCommand $command): bool;

    /**
     * Set is_active. Returns true when the provider has this status afterwards, also when it had
     * it before, and false when it is missing or deleted.
     */
    public function updateStatus(int $id, bool $isActive): bool;

    /**
     * Move display_order (global scope — providers are not scoped). A place below 1 means the start, and one
     * after the last means the end. Returns true if a row was changed.
     *
     * @throws ExchangeRatesNotFoundException the provider is missing or deleted
     * @throws ExchangeRatesStorageException  another write kept changing the display order for too long
     */
    public function updateDisplayOrder(int $id, int $displayOrder): bool;

    /**
     * Soft-delete: set deleted_at to the time of the clock. Returns false when the provider is
     * missing or already deleted.
     */
    public function softDelete(int $id): bool;

    /**
     * Undo a soft-delete: clear deleted_at, set the provider inactive and put it after the last one. A provider
     * that is not deleted stays as it is. Returns false when it is missing.
     *
     * @throws ExchangeRatesStorageException another write kept changing the display order for too long
     */
    public function restore(int $id): bool;
}
