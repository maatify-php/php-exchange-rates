<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Repository\Pdo;

use Maatify\ExchangeRates\Exception\ExchangeRatesNoTransactionException;
use Maatify\PhpPersistence\Transaction\Repository\PdoSavepointTransactionRunner;
use PDO;

/**
 * A write inside a transaction that is already open. A savepoint undoes the write alone when it fails, and
 * nothing is committed here.
 *
 * In a transaction of the caller a plain read may show data as it was when that transaction first read
 * (REPEATABLE READ), so every read a write decides from must lock. In a transaction that the package began
 * and that has read nothing before its first lock, a plain read is current.
 *
 * @internal
 */
final readonly class JoinedTransaction implements WriteTransactionInterface
{
    private PdoSavepointTransactionRunner $runner;

    private function __construct(private PDO $pdo, private string $lockingRead, private bool $orderIsHeld)
    {
        $this->runner = new PdoSavepointTransactionRunner($pdo);
    }

    /** For a transaction the caller began, and may already have read in. */
    public static function ofTheCaller(PDO $pdo): self
    {
        return new self($pdo, ' LOCK IN SHARE MODE', orderIsHeld: false);
    }

    /**
     * For a transaction the package began for this one write, after it took the lock on the order when the write
     * needs it. The lock is not taken again inside: giving a second hold back after a deadlock would tell PDO
     * that no transaction is open, and the runner would not start the write again.
     */
    public static function ofThePackage(PDO $pdo): self
    {
        return new self($pdo, '', orderIsHeld: true);
    }

    public function assertCanWrite(): void
    {
        if (! $this->pdo->inTransaction()) {
            throw ExchangeRatesNoTransactionException::noneIsOpen();
        }
    }

    public function run(callable $write): mixed
    {
        $this->assertCanWrite();

        return $this->runner->run($write);
    }

    public function holdOrder(callable $write): mixed
    {
        return $this->orderIsHeld ? $write() : (new OrderLock($this->pdo))->hold($write);
    }

    public function lockingRead(): string
    {
        return $this->lockingRead;
    }
}
