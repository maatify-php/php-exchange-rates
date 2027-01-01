<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Facade;

use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;
use DateTimeImmutable;
use Maatify\ExchangeRates\Common\InputRules;
use Maatify\ExchangeRates\Enum\RateUpdateResultEnum;
use Maatify\ExchangeRates\Exception\ExchangeRatesExceptionInterface;
use Maatify\ExchangeRates\Provider\Management\Command\CreateProviderCommand;
use Maatify\ExchangeRates\Repository\Pdo\JoinedTransaction;
use Maatify\ExchangeRates\Service\CodeWriteService;
use Maatify\SharedCommon\Contracts\ClockInterface;
use PDO;

/**
 * The writes of ExchangeRatesManager inside a transaction that you begin and end (ER-DEC-007).
 *
 * Nothing is committed here, and a write without an open transaction is refused. The locks of a write stay until
 * your transaction ends and can hold back writes of other providers too, so keep it short. When the package refuses a write
 * with one of its own exceptions, that write alone is undone and your own work stays. When a PDOException or an
 * exception of maatify/php-persistence comes out, roll the whole transaction back: the database may already have
 * ended it (deadlock 1213, or 1020 in MariaDB when a row changed after the transaction first read). PDO may then
 * report it open or closed, so ask inTransaction() before rollBack().
 *
 * Every method throws the exceptions of ExchangeRatesManager, with one difference: ExchangeRatesTransactionException
 * means here that no transaction is open (ExchangeRatesNoTransactionException).
 *
 * @see ExchangeRatesExceptionInterface
 */
final readonly class ExchangeRatesInTransaction
{
    private function __construct(private CodeWriteService $writes) {}

    /**
     * @param PDO                 $pdo   a MySQL or MariaDB connection that throws its errors and keeps the column names and NULLs of PDO
     * @param ClockInterface|null $clock the time of your application; UTC when none is given
     *
     * @throws ExchangeRatesInvalidArgumentException for any other connection
     */
    public static function fromPdo(PDO $pdo, ?ClockInterface $clock = null): self
    {
        Connection::check($pdo);

        return new self(new CodeWriteService($pdo, Connection::clock($clock), JoinedTransaction::ofTheCaller($pdo)));
    }

    /** As ExchangeRatesManager::addProvider(). The place of the new provider stays locked until your transaction ends. */
    public function addProvider(string $code, string $name, ?string $description = null): void
    {
        $this->writes->addProvider(new CreateProviderCommand($name, $code, $description));
    }

    /** As ExchangeRatesManager::disableProvider(). */
    public function disableProvider(string $code): void
    {
        $this->writes->setProviderActive($code, false);
    }

    /** As ExchangeRatesManager::enableProvider(). */
    public function enableProvider(string $code): void
    {
        $this->writes->setProviderActive($code, true);
    }

    /** As ExchangeRatesManager::deleteProvider(): a soft delete. */
    public function deleteProvider(string $code): void
    {
        $this->writes->deleteProvider($code);
    }

    /** As ExchangeRatesManager::restoreProvider(): disabled and last. */
    public function restoreProvider(string $code): void
    {
        $this->writes->restoreProvider(InputRules::providerCode($code));
    }

    /** As ExchangeRatesManager::setRate(). The value becomes current or is only recorded once your transaction is committed. */
    public function setRate(string $provider, string $from, string $to, string $rate, ?DateTimeImmutable $recordedAt = null): RateUpdateResultEnum
    {
        return $this->writes->setRate($provider, $from, $to, $rate, $recordedAt);
    }

    /** As ExchangeRatesManager::disableRate(). */
    public function disableRate(string $provider, string $from, string $to): void
    {
        $this->writes->setRateActive($provider, $from, $to, false);
    }

    /** As ExchangeRatesManager::enableRate(). */
    public function enableRate(string $provider, string $from, string $to): void
    {
        $this->writes->setRateActive($provider, $from, $to, true);
    }

    /** As ExchangeRatesManager::deleteRate(): a soft delete. */
    public function deleteRate(string $provider, string $from, string $to): void
    {
        $this->writes->deleteRate($provider, $from, $to);
    }

    /** As ExchangeRatesManager::restoreRate(): disabled and last, with its value and history. */
    public function restoreRate(string $provider, string $from, string $to): void
    {
        $this->writes->restoreRate($provider, $from, $to);
    }
}
