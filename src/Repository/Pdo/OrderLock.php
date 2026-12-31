<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Repository\Pdo;

use Maatify\ExchangeRates\Exception\ExchangeRatesStorageException;
use PDO;

/**
 * Lets one write at a time change a display order, of the providers or of the rates.
 *
 * Row locks are not enough for it. The list of providers is the whole table, so an empty one has no row to
 * lock. A move of rates also reaches the rates of other providers in the same places, through the index on
 * display_order, so two moves would often end in a deadlock.
 *
 * The lock is a named lock of the server. It belongs to the connection, so it is taken before the
 * transaction and given back after it.
 *
 * @internal
 */
final readonly class OrderLock
{
    private const int WAIT_SECONDS = 5;

    /** The lock belongs to the whole server, so its name holds the database. MD5 keeps it inside the 64 characters MySQL allows. */
    private const string NAME = "CONCAT('maa_er.display_order.', MD5(LOWER(DATABASE())))";

    public function __construct(private PDO $pdo) {}

    /**
     * @template T
     * @param  callable(): T $write
     * @return T
     *
     * @throws ExchangeRatesStorageException another write held the lock for too long
     */
    public function hold(callable $write): mixed
    {
        $lock = $this->pdo->prepare('SELECT GET_LOCK(' . self::NAME . ', :seconds)');
        $lock->bindValue('seconds', self::WAIT_SECONDS, PDO::PARAM_INT);
        $lock->execute();
        $taken = in_array($lock->fetchColumn(), [1, '1'], true);
        $lock->closeCursor();
        if (! $taken) {
            throw ExchangeRatesStorageException::orderIsBusy();
        }

        try {
            return $write();
        } finally {
            try {
                $this->pdo->prepare('DO RELEASE_LOCK(' . self::NAME . ')')->execute();
            } catch (\Throwable) {
                // The write has ended, so its result stands. A lost connection, the usual reason, frees the lock by itself.
                // It may come as a PDOException, or as a warning that the application turns into an exception.
            }
        }
    }
}
