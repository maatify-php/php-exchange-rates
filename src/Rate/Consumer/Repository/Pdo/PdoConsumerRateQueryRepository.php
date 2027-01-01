<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Rate\Consumer\Repository\Pdo;

use Maatify\ExchangeRates\Common\InputRules;
use Maatify\ExchangeRates\Rate\Consumer\Repository\ConsumerRateQueryRepositoryInterface;
use Maatify\ExchangeRates\Rate\Consumer\DTO\ConsumerRateCollectionDTO;
use Maatify\ExchangeRates\Rate\Consumer\DTO\ConsumerRateDTO;
use Maatify\ExchangeRates\Repository\Pdo\UsableConnection;
use PDO;
use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;

/**
 * Rate queries for consumers.
 *
 * Only exposes rates where:
 *   - rate.is_active    = 1
 *   - rate.deleted_at   IS NULL
 *   - provider.is_active = 1          ← guards against deactivated providers
 *   - provider.deleted_at IS NULL     ← guards against soft-deleted providers
 *
 * Management fields (deleted_at, updated_at) are never returned.
 *
 * providerId = null:
 *   Returns the first matching rate ordered by provider.display_order ASC,
 *   then rate.display_order ASC. The provider with the lowest display_order
 *   that has an active rate for the requested pair wins.
 */
final class PdoConsumerRateQueryRepository implements ConsumerRateQueryRepositoryInterface
{
    /** @throws ExchangeRatesInvalidArgumentException for a connection that does not throw its errors or changes the rows it reads */
    public function __construct(private readonly PDO $pdo)
    {
        UsableConnection::assert($pdo);
    }

    public function findCurrentRate(
        string $baseCurrencyCode,
        string $targetCurrencyCode,
        ?int   $providerId,
    ): ?string {
        $found = $this->findPairRate($baseCurrencyCode, $targetCurrencyCode, $providerId);

        return $found !== null && $found['isUsable'] ? $found['rate'] : null;
    }

    /**
     * The rate that answers for the pair, in one read: the first that current reads can use, in the order of the
     * providers. When there is none but the pair has a rate that is not deleted, of a provider that is not deleted,
     * one of those is returned as not usable: it or its provider is disabled. Null when there is no such rate.
     *
     * @return array{rate: numeric-string, isUsable: bool}|null
     *
     * @throws ExchangeRatesInvalidArgumentException  When a code is not a currency code
     */
    public function findPairRate(string $baseCurrencyCode, string $targetCurrencyCode, ?int $providerId): ?array
    {
        $params = [
            'base_code'   => InputRules::currency('base_currency_code', $baseCurrencyCode),
            'target_code' => InputRules::currency('target_currency_code', $targetCurrencyCode),
        ];

        $providerFilter = '';
        if ($providerId !== null) {
            $providerFilter        = 'AND `r`.`provider_id` = :provider_id';
            $params['provider_id'] = $providerId;
        }

        $stmt = $this->pdo->prepare(
            "SELECT `r`.`rate`, (`r`.`is_active` = 1 AND `p`.`is_active` = 1) AS `usable`
               FROM `maa_er_rates` `r`
         INNER JOIN `maa_er_providers` `p`
                 ON `p`.`id`         = `r`.`provider_id`
                AND `p`.`deleted_at` IS NULL
              WHERE `r`.`base_currency_code`   = :base_code
                AND `r`.`target_currency_code` = :target_code
                AND `r`.`deleted_at`           IS NULL
                {$providerFilter}
              ORDER BY `usable` DESC, `p`.`display_order` ASC, `r`.`display_order` ASC
              LIMIT 1",
        );
        $stmt->execute($params);

        /** @var array<string, mixed>|false $row */
        $row  = $stmt->fetch(PDO::FETCH_ASSOC);
        $rate = $row === false ? null : ($row['rate'] ?? null);
        if (! is_string($rate) || ! is_numeric($rate)) {
            return null;
        }

        return ['rate' => $rate, 'isUsable' => in_array($row['usable'] ?? null, [1, '1'], true)];
    }

    /**
     * The value at a moment: of the first rate of the pair that current reads can use and that had a value by then,
     * in the same order as the current rate.
     *
     * @return numeric-string|null
     *
     * @throws ExchangeRatesInvalidArgumentException  When a code is not a currency code or the moment is not one
     */
    public function findRateAt(string $baseCurrencyCode, string $targetCurrencyCode, string $moment, ?int $providerId): ?string
    {
        InputRules::moment('moment', $moment);

        $params = [
            'base_code'   => InputRules::currency('base_currency_code', $baseCurrencyCode),
            'target_code' => InputRules::currency('target_currency_code', $targetCurrencyCode),
        ];

        $providerFilter = '';
        if ($providerId !== null) {
            $providerFilter        = 'AND `r`.`provider_id` = :provider_id';
            $params['provider_id'] = $providerId;
        }

        $rates = $this->pdo->prepare(
            "SELECT `r`.`id`
               FROM `maa_er_rates` `r`
         INNER JOIN `maa_er_providers` `p`
                 ON `p`.`id`         = `r`.`provider_id`
                AND `p`.`is_active`  = 1
                AND `p`.`deleted_at` IS NULL
              WHERE `r`.`base_currency_code`   = :base_code
                AND `r`.`target_currency_code` = :target_code
                AND `r`.`is_active`            = 1
                AND `r`.`deleted_at`           IS NULL
                {$providerFilter}
              ORDER BY `p`.`display_order` ASC, `r`.`display_order` ASC",
        );
        $rates->execute($params);

        $history = $this->pdo->prepare(
            'SELECT `rate` FROM `maa_er_rate_history`
              WHERE `rate_id` = :rate_id AND `recorded_at` <= :moment
              ORDER BY `recorded_at` DESC, `id` DESC
              LIMIT 1',
        );
        foreach ($rates->fetchAll(PDO::FETCH_COLUMN) as $rateId) {
            $history->execute(['rate_id' => $rateId, 'moment' => $moment]);
            $rate = $history->fetchColumn();
            $history->closeCursor();
            if (is_string($rate) && is_numeric($rate)) {
                return $rate;
            }
        }

        return null;
    }

    public function listActiveForBase(
        string $baseCurrencyCode,
        ?int   $providerId,
    ): ConsumerRateCollectionDTO {
        $base   = InputRules::currency('base_currency_code', $baseCurrencyCode);
        $params = ['base_code' => $base];

        $providerFilter = '';
        if ($providerId !== null) {
            $providerFilter        = 'AND `r`.`provider_id` = :provider_id';
            $params['provider_id'] = $providerId;
        }

        $stmt = $this->pdo->prepare(
            "SELECT `r`.`provider_id`, `r`.`base_currency_code`,
                    `r`.`target_currency_code`, `r`.`rate`
               FROM `maa_er_rates` `r`
         INNER JOIN `maa_er_providers` `p`
                 ON `p`.`id`         = `r`.`provider_id`
                AND `p`.`is_active`  = 1
                AND `p`.`deleted_at` IS NULL
              WHERE `r`.`base_currency_code` = :base_code
                AND `r`.`is_active`          = 1
                AND `r`.`deleted_at`         IS NULL
                {$providerFilter}
              ORDER BY `p`.`display_order` ASC, `r`.`display_order` ASC",
        );
        $stmt->execute($params);

        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $items = [];
        foreach ($rows as $row) {
            $item = $this->hydrateListItem($row);
            if ($item !== null) {
                $items[] = $item;
            }
        }

        return new ConsumerRateCollectionDTO($items);
    }

    // =========================================================
    //  Hydration
    // =========================================================

    /** @param array<string, mixed> $row */
    private function hydrateListItem(array $row): ?ConsumerRateDTO
    {
        $providerId = $row['provider_id'] ?? null;

        if (! is_string($row['base_currency_code'] ?? null)) {
            return null;
        }

        return new ConsumerRateDTO(
            baseCurrencyCode: (string) $row['base_currency_code'],
            targetCurrencyCode: is_string($row['target_currency_code'] ?? null) ? (string) $row['target_currency_code'] : '',
            rate: is_string($row['rate'] ?? null) ? (string) $row['rate'] : '0',
            providerId: (is_int($providerId) || is_string($providerId)) ? (int) $providerId : 0,
        );
    }
}
