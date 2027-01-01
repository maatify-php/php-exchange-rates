<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Repository\Pdo;

use Maatify\ExchangeRates\Exception\ExchangeRatesTransactionException;

/**
 * Where the writes of a command repository happen: in a transaction of their own, or inside one that is open.
 *
 * @internal
 */
interface WriteTransactionInterface
{
    /**
     * Called before a write reads or locks anything.
     *
     * @throws ExchangeRatesTransactionException
     */
    public function assertCanWrite(): void;

    /**
     * @template T
     * @param  callable(): T $write
     * @return T
     *
     * @throws ExchangeRatesTransactionException
     */
    public function run(callable $write): mixed;

    /**
     * Runs a write that changes a display order under the lock on the order, unless the caller of this object
     * holds that lock already.
     *
     * @template T
     * @param  callable(): T $write
     * @return T
     */
    public function holdOrder(callable $write): mixed;

    /**
     * What a read that a write decides from ends with. Empty when a plain read already sees the latest data.
     */
    public function lockingRead(): string;
}
