<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Repository\Pdo;

use Maatify\ExchangeRates\Exception\ExchangeRatesTransactionException;
use Maatify\PhpPersistence\Transaction\Repository\PdoTransactionRunner;
use PDO;

/**
 * The transaction of one complete write. It starts with the write and ends with it.
 *
 * @internal
 */
final readonly class OwnTransaction implements WriteTransactionInterface
{
    /** InnoDB ends a deadlock by undoing one of its writes. That one starts again, up to this many times. */
    private const int DEADLOCK_RETRIES = 3;

    private PdoTransactionRunner $runner;

    public function __construct(private PDO $pdo)
    {
        $this->runner = new PdoTransactionRunner($pdo, self::DEADLOCK_RETRIES);
    }

    /**
     * Joining an open transaction would tell its owner that the write is saved, while a rollback still
     * undoes it. So every write calls this before it reads or locks anything.
     *
     * @throws ExchangeRatesTransactionException
     */
    public function assertCanWrite(): void
    {
        if ($this->pdo->inTransaction()) {
            throw ExchangeRatesTransactionException::alreadyOpen();
        }
    }

    /**
     * @template T
     * @param  callable(): T $write may run more than once, each time from the start
     * @return T
     *
     * @throws ExchangeRatesTransactionException
     */
    public function run(callable $write): mixed
    {
        $this->assertCanWrite();

        return $this->runner->run($write);
    }

    public function holdOrder(callable $write): mixed
    {
        return (new OrderLock($this->pdo))->hold($write);
    }

    public function lockingRead(): string
    {
        return '';
    }
}
