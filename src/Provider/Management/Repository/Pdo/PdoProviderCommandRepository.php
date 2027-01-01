<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Provider\Management\Repository\Pdo;

use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;
use Maatify\ExchangeRates\Exception\ExchangeRatesCodeAlreadyExistsException;
use Maatify\ExchangeRates\Exception\ExchangeRatesNotFoundException;
use Maatify\ExchangeRates\Provider\Management\Command\CreateProviderCommand;
use Maatify\ExchangeRates\Provider\Management\Command\UpdateProviderCommand;
use Maatify\ExchangeRates\Provider\Management\Repository\ProviderCommandRepositoryInterface;
use Maatify\ExchangeRates\Repository\Pdo\OwnTransaction;
use Maatify\ExchangeRates\Repository\Pdo\WriteTransactionInterface;
use Maatify\PhpPersistence\Ordering\Config\ScopedOrderingConfig;
use Maatify\PhpPersistence\Ordering\Repository\ScopedOrderingManager;
use Maatify\SharedCommon\Contracts\ClockInterface;
use Maatify\ExchangeRates\Repository\Pdo\UsableConnection;
use PDO;

/**
 * Every write runs in a transaction of its own, unless the package builds the repository for a transaction that
 * is already open, and locks the provider before it decides anything.
 * A write that changes the order of the providers holds the lock on the order as well.
 */
final readonly class PdoProviderCommandRepository implements ProviderCommandRepositoryInterface
{
    private WriteTransactionInterface $transaction;
    private ScopedOrderingManager $ordering;
    private ScopedOrderingConfig $order;

    /**
     * @param WriteTransactionInterface|null $transaction for the facades of the package; without it every write owns its transaction
     *
     * @throws ExchangeRatesInvalidArgumentException for a connection that does not throw its errors or changes the rows it reads
     */
    public function __construct(
        private PDO            $pdo,
        private ClockInterface $clock,
        ?WriteTransactionInterface      $transaction = null,
    ) {
        UsableConnection::assert($pdo);
        $this->transaction = $transaction ?? new OwnTransaction($pdo);
        $this->ordering    = new ScopedOrderingManager();
        $this->order       = new ScopedOrderingConfig('maa_er_providers');
    }

    public function create(CreateProviderCommand $command): int
    {
        return $this->changeOrder(function () use ($command): int {
            $displayOrder = $this->ordering->getNextPositionForUpdate($this->pdo, $this->order);

            $stmt = $this->pdo->prepare(
                'INSERT INTO `maa_er_providers` (`name`, `code`, `description`, `is_active`, `display_order`)
                 VALUES (:name, :code, :description, 1, :display_order)',
            );

            try {
                $stmt->execute([
                    'name'          => $command->name,
                    'code'          => $command->code,
                    'description'   => $command->description,
                    'display_order' => $displayOrder,
                ]);
            } catch (\PDOException $e) {
                // The code is the only unique value of this INSERT, so 1062, a duplicate key, is always about it.
                if (in_array($e->errorInfo[1] ?? null, [1062, '1062'], true)) {
                    throw ExchangeRatesCodeAlreadyExistsException::withCode($command->code, $e);
                }
                throw $e;
            }

            return (int) $this->pdo->lastInsertId();
        });
    }

    public function update(UpdateProviderCommand $command): bool
    {
        return $this->change($command->id, 'SET `name` = :name, `description` = :description', [
            'name'        => $command->name,
            'description' => $command->description,
        ]);
    }

    public function updateStatus(int $id, bool $isActive): bool
    {
        return $this->change($id, 'SET `is_active` = :is_active', ['is_active' => $isActive ? 1 : 0]);
    }

    public function updateDisplayOrder(int $id, int $displayOrder): bool
    {
        return $this->changeOrder(function () use ($id, $displayOrder): bool {
            $before = $this->lockedPosition($id);
            if ($before === null) {
                throw ExchangeRatesNotFoundException::withId($id);
            }

            $this->ordering->moveWithinScope($this->pdo, $this->order, null, $id, max(1, $displayOrder));

            return $this->lockedPosition($id) !== $before;
        });
    }

    public function softDelete(int $id): bool
    {
        return $this->change($id, 'SET `deleted_at` = :now', ['now' => $this->clock->now()->format('Y-m-d H:i:s')]);
    }

    public function restore(int $id): bool
    {
        return $this->changeOrder(function () use ($id): bool {
            $stmt = $this->pdo->prepare('SELECT `deleted_at` FROM `maa_er_providers` WHERE `id` = :id FOR UPDATE');
            $stmt->execute(['id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_NUM);
            if (! is_array($row)) {
                return false;
            }
            if ($row[0] === null) {
                return true;
            }

            $this->pdo->prepare('UPDATE `maa_er_providers` SET `deleted_at` = NULL, `is_active` = 0, `display_order` = :position WHERE `id` = :id')
                ->execute(['id' => $id, 'position' => $this->ordering->getNextPositionForUpdate($this->pdo, $this->order)]);

            return true;
        });
    }

    // =========================================================
    //  Private helpers
    // =========================================================

    /**
     * @template T
     * @param  callable(): T $write
     * @return T
     */
    private function changeOrder(callable $write): mixed
    {
        $this->transaction->assertCanWrite();

        return $this->transaction->holdOrder(fn(): mixed => $this->transaction->run($write));
    }

    /**
     * Returns false, and changes nothing, when the provider is missing or deleted.
     *
     * @param array<string, int|string|null> $values
     */
    private function change(int $id, string $set, array $values): bool
    {
        return $this->transaction->run(function () use ($id, $set, $values): bool {
            if ($this->lockedPosition($id) === null) {
                return false;
            }
            $this->pdo->prepare('UPDATE `maa_er_providers` ' . $set . ' WHERE `id` = :id')->execute(['id' => $id, ...$values]);

            return true;
        });
    }

    /** The place of a provider that is not deleted, locked until the transaction ends. */
    private function lockedPosition(int $id): ?int
    {
        $stmt = $this->pdo->prepare(
            'SELECT `display_order`
               FROM `maa_er_providers`
              WHERE `id` = :id
                AND `deleted_at` IS NULL
                FOR UPDATE',
        );
        $stmt->execute(['id' => $id]);
        $position = $stmt->fetchColumn();

        return is_int($position) || is_string($position) ? (int) $position : null;
    }
}
