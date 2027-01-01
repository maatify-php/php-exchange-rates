<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Rate\Management\Repository\Pdo;

use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;
use Maatify\ExchangeRates\Enum\RateUpdateResultEnum;
use Maatify\ExchangeRates\Exception\ExchangeRatesCodeAlreadyExistsException;
use Maatify\ExchangeRates\Exception\ExchangeRatesConflictException;
use Maatify\ExchangeRates\Exception\ExchangeRatesNotFoundException;
use Maatify\ExchangeRates\Rate\Management\Command\CreateRateCommand;
use Maatify\ExchangeRates\Rate\Management\Command\UpdateRateCommand;
use Maatify\ExchangeRates\Rate\Management\Repository\RateCommandRepositoryInterface;
use Maatify\ExchangeRates\RateHistory\Management\Repository\Pdo\RateHistoryWriter;
use Maatify\ExchangeRates\Repository\Pdo\OwnTransaction;
use Maatify\ExchangeRates\Repository\Pdo\WriteTransactionInterface;
use Maatify\PhpPersistence\Ordering\Config\ScopedOrderingConfig;
use Maatify\PhpPersistence\Ordering\Repository\ScopedOrderingManager;
use Maatify\SharedCommon\Contracts\ClockInterface;
use Maatify\ExchangeRates\Repository\Pdo\UsableConnection;
use PDO;

/**
 * Every write runs in a transaction of its own, unless the package builds the repository for a transaction
 * that is already open. It locks the provider first and the rate second, and only then decides anything.
 * The lock on the provider stands for the list of its rates, also when that is empty. A move holds the lock
 * on the order as well.
 *
 * @phpstan-type LockedRate array{base: string, target: string, rate: string, position: int, isDeleted: bool}
 */
final readonly class PdoRateCommandRepository implements RateCommandRepositoryInterface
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
        private PDO               $pdo,
        private RateHistoryWriter $historyWriter,
        private ClockInterface    $clock,
        ?WriteTransactionInterface         $transaction = null,
    ) {
        UsableConnection::assert($pdo);
        $this->transaction = $transaction ?? new OwnTransaction($pdo);
        $this->ordering    = new ScopedOrderingManager();
        $this->order       = new ScopedOrderingConfig('maa_er_rates', 'provider_id');
    }

    // =========================================================
    //  Create
    // =========================================================

    public function create(CreateRateCommand $command): int
    {
        return $this->transaction->run(function () use ($command): int {
            $provider = $this->lock('SELECT `is_active`, `deleted_at` FROM `maa_er_providers` WHERE `id` = :id FOR UPDATE', $command->providerId);
            if ($provider === null) {
                throw ExchangeRatesNotFoundException::withId($command->providerId);
            }
            if (($provider['deleted_at'] ?? null) !== null) {
                throw ExchangeRatesConflictException::providerIsDeleted($command->providerId);
            }
            if (! in_array($provider['is_active'] ?? null, [1, '1'], true)) {
                throw ExchangeRatesConflictException::providerIsInactive($command->providerId);
            }

            $displayOrder = $this->nextPosition($command->providerId);

            $stmt = $this->pdo->prepare(
                'INSERT INTO `maa_er_rates`
                    (`provider_id`, `base_currency_code`, `target_currency_code`,
                     `rate`, `is_active`, `display_order`)
                 VALUES
                    (:provider_id, :base_code, :target_code, :rate, 1, :display_order)',
            );

            try {
                $stmt->execute([
                    'provider_id'   => $command->providerId,
                    'base_code'     => $command->baseCurrencyCode,
                    'target_code'   => $command->targetCurrencyCode,
                    'rate'          => $command->rate,
                    'display_order' => $displayOrder,
                ]);
            } catch (\PDOException $e) {
                // The pair of a provider is the only unique value of this INSERT, so 1062, a duplicate key, is always about it.
                if (in_array($e->errorInfo[1] ?? null, [1062, '1062'], true)) {
                    throw ExchangeRatesCodeAlreadyExistsException::withPair(
                        $command->baseCurrencyCode,
                        $command->targetCurrencyCode,
                        $command->providerId,
                        $e,
                    );
                }
                throw $e;
            }

            $newId = (int) $this->pdo->lastInsertId();

            $this->historyWriter->write(
                rateId: $newId,
                providerId: $command->providerId,
                baseCode: $command->baseCurrencyCode,
                targetCode: $command->targetCurrencyCode,
                rate: $command->rate,
                recordedAt: $command->recordedAt,
            );

            return $newId;
        });
    }

    // =========================================================
    //  Update rate value
    // =========================================================

    public function updateRate(UpdateRateCommand $command): ?RateUpdateResultEnum
    {
        return $this->change($command->id, function (?array $rate, int $providerId) use ($command): ?RateUpdateResultEnum {
            if ($rate === null) {
                throw ExchangeRatesNotFoundException::withId($command->id);
            }
            if ($rate['isDeleted']) {
                return null;
            }
            $isCurrent = is_numeric($rate['rate']) && is_numeric($command->rate) && bccomp($rate['rate'], $command->rate, 10) === 0;
            if ($isCurrent && $command->recordedAt === null && ! $command->confirmsUnchanged) {
                throw ExchangeRatesConflictException::rateValueUnchanged($command->id);
            }

            // Every history row of this rate: no other write adds one while the provider is locked.
            $latest = $this->latestMomentOf($command->id);
            $now    = $this->clock->now()->format('Y-m-d H:i:s');
            // A value without a moment is the newest one, also when the latest moment is ahead of this clock.
            $moment  = $command->recordedAt ?? ($latest !== null && $latest > $now ? $latest : $now);
            $isLate  = $latest !== null && $moment < $latest;
            $changes = ! $isLate && ! $isCurrent;

            if ($changes) {
                $this->set($command->id, '`rate` = :value', $command->rate);
            }
            // A value that changes nothing is recorded once for its moment, so sending it again adds nothing.
            if ($changes || ! $this->isRecorded($command->id, $command->rate, $moment)) {
                $this->historyWriter->write(
                    rateId: $command->id,
                    providerId: $providerId,
                    baseCode: $rate['base'],
                    targetCode: $rate['target'],
                    rate: $command->rate,
                    recordedAt: $moment,
                );
            }

            return match (true) {
                $changes => RateUpdateResultEnum::CurrentChanged,
                $isLate  => RateUpdateResultEnum::HistoryOnly,
                default  => RateUpdateResultEnum::CurrentConfirmed,
            };
        });
    }

    // =========================================================
    //  Status
    // =========================================================

    public function updateStatus(int $id, bool $isActive): bool
    {
        return $this->change($id, function (?array $rate) use ($id, $isActive): bool {
            if ($rate === null || $rate['isDeleted']) {
                return false;
            }
            $this->set($id, '`is_active` = :value', $isActive ? 1 : 0);

            return true;
        });
    }

    // =========================================================
    //  Display order
    // =========================================================

    public function updateDisplayOrder(int $id, int $displayOrder): bool
    {
        $this->transaction->assertCanWrite();

        return $this->transaction->holdOrder(fn(): bool => $this->change($id, function (?array $rate, int $providerId) use ($id, $displayOrder): bool {
            if ($rate === null || $rate['isDeleted']) {
                throw ExchangeRatesNotFoundException::withId($id);
            }

            $this->ordering->moveWithinScope($this->pdo, $this->order, $providerId, $id, max(1, $displayOrder));

            return ($this->lockRate($id)['position'] ?? null) !== $rate['position'];
        }));
    }

    // =========================================================
    //  Soft delete
    // =========================================================

    public function softDelete(int $id): bool
    {
        return $this->change($id, function (?array $rate) use ($id): bool {
            if ($rate === null || $rate['isDeleted']) {
                return false;
            }
            $this->set($id, '`deleted_at` = :value', $this->clock->now()->format('Y-m-d H:i:s'));

            return true;
        });
    }

    // =========================================================
    //  Restore
    // =========================================================

    public function restore(int $id): bool
    {
        return $this->change($id, function (?array $rate, int $providerId, bool $providerIsDeleted) use ($id): bool {
            if ($rate === null) {
                return false;
            }
            if ($providerIsDeleted) {
                throw ExchangeRatesConflictException::rateOfDeletedProvider($id, $providerId);
            }
            if (! $rate['isDeleted']) {
                return true;
            }
            // As for a new rate: the lock on the provider keeps the list of its rates still.
            $this->pdo->prepare('UPDATE `maa_er_rates` SET `deleted_at` = NULL, `is_active` = 0, `display_order` = :position WHERE `id` = :id')
                ->execute(['id' => $id, 'position' => $this->nextPosition($providerId)]);

            return true;
        });
    }

    // =========================================================
    //  Private helpers
    // =========================================================

    /**
     * Gives a change the locked rate, or null when there is none, its provider and whether that one is deleted.
     *
     * @template T
     * @param  callable(LockedRate|null, int, bool): T $change
     * @return T
     */
    private function change(int $id, callable $change): mixed
    {
        $this->transaction->assertCanWrite();

        // A rate never moves to another provider. Read before a transaction of its own, this gives that one no old view
        // of the data. A transaction of the caller may not see a rate added after its first read, so it reads again.
        $providerId = $this->providerOf($id, '')
            ?? ($this->transaction->lockingRead() === '' ? null : $this->providerOf($id, $this->transaction->lockingRead()));
        if ($providerId === null) {
            return $change(null, 0, false);
        }

        return $this->transaction->run(function () use ($id, $providerId, $change): mixed {
            $provider = $this->lock('SELECT `deleted_at` FROM `maa_er_providers` WHERE `id` = :id FOR UPDATE', $providerId);

            return $change($this->lockRate($id), $providerId, ($provider['deleted_at'] ?? null) !== null);
        });
    }

    private function providerOf(int $id, string $lockingRead): ?int
    {
        $stmt = $this->pdo->prepare('SELECT `provider_id` FROM `maa_er_rates` WHERE `id` = :id' . $lockingRead);
        $stmt->execute(['id' => $id]);
        $providerId = $stmt->fetchColumn();

        return is_int($providerId) || is_string($providerId) ? (int) $providerId : null;
    }

    private function latestMomentOf(int $rateId): ?string
    {
        $stmt = $this->pdo->prepare(
            'SELECT `recorded_at` FROM `maa_er_rate_history` WHERE `rate_id` = :id ORDER BY `recorded_at` DESC LIMIT 1'
            . $this->transaction->lockingRead(),
        );
        $stmt->execute(['id' => $rateId]);
        $moment = $stmt->fetchColumn();

        return is_string($moment) ? $moment : null;
    }

    private function isRecorded(int $rateId, string $rate, string $moment): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT 1 FROM `maa_er_rate_history` WHERE `rate_id` = :id AND `recorded_at` = :moment AND `rate` = :rate LIMIT 1'
            . $this->transaction->lockingRead(),
        );
        $stmt->execute(['id' => $rateId, 'moment' => $moment, 'rate' => $rate]);

        return $stmt->fetchColumn() !== false;
    }

    /** The place after the last rate of the provider. The lock on the provider keeps that list still. */
    private function nextPosition(int $providerId): int
    {
        return $this->transaction->lockingRead() === ''
            ? $this->ordering->getNextPosition($this->pdo, $this->order, $providerId)
            : $this->ordering->getNextPositionForUpdate($this->pdo, $this->order, $providerId);
    }

    private function set(int $id, string $column, int|string $value): void
    {
        $this->pdo->prepare('UPDATE `maa_er_rates` SET ' . $column . ' WHERE `id` = :id')->execute(['id' => $id, 'value' => $value]);
    }

    /** @return LockedRate|null */
    private function lockRate(int $id): ?array
    {
        $row = $this->lock(
            'SELECT `base_currency_code`, `target_currency_code`, `rate`, `display_order`, `deleted_at`
               FROM `maa_er_rates`
              WHERE `id` = :id
                FOR UPDATE',
            $id,
        );
        if ($row === null) {
            return null;
        }
        $position = $row['display_order'] ?? null;

        return [
            'base'      => is_string($row['base_currency_code'] ?? null) ? $row['base_currency_code'] : '',
            'target'    => is_string($row['target_currency_code'] ?? null) ? $row['target_currency_code'] : '',
            'rate'      => is_string($row['rate'] ?? null) ? $row['rate'] : '',
            'position'  => is_int($position) || is_string($position) ? (int) $position : 0,
            'isDeleted' => ($row['deleted_at'] ?? null) !== null,
        ];
    }

    /** @return array<string, mixed>|null */
    private function lock(string $select, int $id): ?array
    {
        $stmt = $this->pdo->prepare($select);
        $stmt->execute(['id' => $id]);

        /** @var array<string, mixed>|false $row */
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }
}
