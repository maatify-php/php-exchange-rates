<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Facade;

use DateTimeImmutable;
use Maatify\ExchangeRates\Common\InputRules;
use Maatify\ExchangeRates\Enum\RateUpdateResultEnum;
use Maatify\ExchangeRates\Exception\ExchangeRatesCodeAlreadyExistsException;
use Maatify\ExchangeRates\Exception\ExchangeRatesConflictException;
use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;
use Maatify\ExchangeRates\Exception\ExchangeRatesNotFoundException;
use Maatify\ExchangeRates\Exception\ExchangeRatesStorageException;
use Maatify\ExchangeRates\Exception\ExchangeRatesTransactionException;
use Maatify\ExchangeRates\Provider\Management\Command\CreateProviderCommand;
use Maatify\ExchangeRates\Repository\Pdo\JoinedTransaction;
use Maatify\ExchangeRates\Repository\Pdo\OrderLock;
use Maatify\ExchangeRates\Repository\Pdo\OwnTransaction;
use Maatify\ExchangeRates\Service\CodeWriteService;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PDO;

/**
 * Writes providers and rates by their codes and pairs. Every call is complete by itself: the package begins the
 * transaction, commits it, rolls it back when anything fails and starts again after a deadlock (ER-DEC-007).
 *
 * Inside a transaction that is already open every call is refused; ExchangeRatesInTransaction is for that.
 *
 * Every method throws:
 *
 * - ExchangeRatesInvalidArgumentException for input that no data could make acceptable;
 * - ExchangeRatesNotFoundException for a provider or a rate that does not exist;
 * - ExchangeRatesConflictException or ExchangeRatesCodeAlreadyExistsException for one that the call cannot change now;
 * - ExchangeRatesTransactionException when a transaction is open;
 * - ExchangeRatesStorageException when another write holds the display order for too long;
 * - PDOException, and the exceptions of maatify/php-persistence, for an unexpected failure.
 *
 * @see ExchangeRatesInvalidArgumentException
 * @see ExchangeRatesNotFoundException
 * @see ExchangeRatesConflictException
 * @see ExchangeRatesCodeAlreadyExistsException
 * @see ExchangeRatesTransactionException
 * @see ExchangeRatesStorageException
 */
final readonly class ExchangeRatesManager
{
    private function __construct(
        private CodeWriteService $writes,
        private OwnTransaction $transaction,
        private OrderLock $orderLock,
    ) {}

    /**
     * @param PDO                 $pdo   a MySQL or MariaDB connection that throws its errors and keeps the column names and NULLs of PDO
     * @param ClockInterface|null $clock the time of your application; UTC when none is given
     *
     * @throws ExchangeRatesInvalidArgumentException for any other connection
     */
    public static function fromPdo(PDO $pdo, ?ClockInterface $clock = null): self
    {
        Connection::check($pdo);

        return new self(
            new CodeWriteService($pdo, Connection::clock($clock), JoinedTransaction::ofThePackage($pdo)),
            new OwnTransaction($pdo),
            new OrderLock($pdo),
        );
    }

    /** The code is stored in capitals and never changes. */
    public function addProvider(string $code, string $name, ?string $description = null): void
    {
        $command = new CreateProviderCommand($name, $code, $description);

        $this->withTheOrder(function () use ($command): void {
            $this->writes->addProvider($command);
        });
    }

    /** Its rates stay, and none of them is read until it is enabled again. */
    public function disableProvider(string $code): void
    {
        $this->transaction->run(function () use ($code): void {
            $this->writes->setProviderActive($code, false);
        });
    }

    /** Its enabled rates are read again. */
    public function enableProvider(string $code): void
    {
        $this->transaction->run(function () use ($code): void {
            $this->writes->setProviderActive($code, true);
        });
    }

    /** A soft delete: the provider, its rates and their history stay in the database. */
    public function deleteProvider(string $code): void
    {
        $this->transaction->run(function () use ($code): void {
            $this->writes->deleteProvider($code);
        });
    }

    /** Brings a deleted provider back disabled and last. Its rates are as they were. */
    public function restoreProvider(string $code): void
    {
        $code = InputRules::providerCode($code);

        $this->withTheOrder(function () use ($code): void {
            $this->writes->restoreProvider($code);
        });
    }

    /**
     * Saves a value of a pair: adds the rate the first time, and follows the rules of the current rate after it.
     * A value without a moment is the newest one. The current value without a moment confirms it.
     */
    public function setRate(string $provider, string $from, string $to, string $rate, ?DateTimeImmutable $recordedAt = null): RateUpdateResultEnum
    {
        return $this->transaction->run(
            fn(): RateUpdateResultEnum => $this->writes->setRate($provider, $from, $to, $rate, $recordedAt),
        );
    }

    /** The rate is not read until it is enabled again. Values can still be saved to it. */
    public function disableRate(string $provider, string $from, string $to): void
    {
        $this->transaction->run(function () use ($provider, $from, $to): void {
            $this->writes->setRateActive($provider, $from, $to, false);
        });
    }

    /** The rate is read again, when its provider is enabled. */
    public function enableRate(string $provider, string $from, string $to): void
    {
        $this->transaction->run(function () use ($provider, $from, $to): void {
            $this->writes->setRateActive($provider, $from, $to, true);
        });
    }

    /** A soft delete: the rate and its history stay in the database. */
    public function deleteRate(string $provider, string $from, string $to): void
    {
        $this->transaction->run(function () use ($provider, $from, $to): void {
            $this->writes->deleteRate($provider, $from, $to);
        });
    }

    /** Brings a deleted rate back disabled and last, with its value and its history. */
    public function restoreRate(string $provider, string $from, string $to): void
    {
        $this->transaction->run(function () use ($provider, $from, $to): void {
            $this->writes->restoreRate($provider, $from, $to);
        });
    }

    /**
     * A write that changes the order holds the lock on it until the transaction has ended.
     *
     * @param callable(): void $write
     */
    private function withTheOrder(callable $write): void
    {
        // Before the lock, so a call that is refused takes none.
        $this->transaction->assertCanWrite();
        $this->orderLock->hold(function () use ($write): void {
            $this->transaction->run($write);
        });
    }
}
