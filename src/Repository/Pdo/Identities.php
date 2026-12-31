<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Repository\Pdo;

use PDO;

/**
 * The row behind a code or a pair. A code and a pair never change and no row is ever removed, so an id that was
 * found stays the right one.
 *
 * @internal
 */
final readonly class Identities
{
    public function __construct(private PDO $pdo) {}

    /**
     * The provider with this code, a deleted one too, locked until the transaction ends.
     *
     * @return array{id: int, isDeleted: bool, isActive: bool}|null
     */
    public function lockProvider(string $code): ?array
    {
        $stmt = $this->pdo->prepare('SELECT `id`, `deleted_at`, `is_active` FROM `maa_er_providers` WHERE `code` = :code FOR UPDATE');
        $stmt->execute(['code' => $code]);
        $row = $stmt->fetch(PDO::FETCH_NUM);
        if (! is_array($row) || ! is_numeric($row[0] ?? null)) {
            return null;
        }

        return ['id' => (int) $row[0], 'isDeleted' => ($row[1] ?? null) !== null, 'isActive' => in_array($row[2] ?? null, [1, '1'], true)];
    }

    /** The id of the provider with this code, a deleted one too, without a lock. */
    public function providerId(string $code): ?int
    {
        $stmt = $this->pdo->prepare('SELECT `id` FROM `maa_er_providers` WHERE `code` = :code');
        $stmt->execute(['code' => $code]);
        $id = $stmt->fetchColumn();

        return is_numeric($id) ? (int) $id : null;
    }

    /**
     * The rate of a provider for a pair, a deleted one too, by a plain read. With $latest, a pair that read does not
     * find is read again with a lock, which also sees a row added after the first read of the transaction. That
     * second read locks the place of the pair in the index, also when there is no such row.
     */
    public function rateId(int $providerId, string $base, string $target, bool $latest): ?int
    {
        $select = 'SELECT `id` FROM `maa_er_rates`'
            . ' WHERE `base_currency_code` = :base AND `target_currency_code` = :target AND `provider_id` = :provider';
        $values = ['base' => $base, 'target' => $target, 'provider' => $providerId];

        foreach ($latest ? ['', ' LOCK IN SHARE MODE'] : [''] as $lock) {
            $stmt = $this->pdo->prepare($select . $lock);
            $stmt->execute($values);
            $id = $stmt->fetchColumn();
            $stmt->closeCursor();
            if (is_numeric($id)) {
                return (int) $id;
            }
        }

        return null;
    }
}
