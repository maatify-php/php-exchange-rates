<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Unit\DTO;

use Maatify\ExchangeRates\Provider\Management\DTO\ProviderCollectionDTO;
use Maatify\ExchangeRates\Provider\Management\DTO\ProviderDTO;
use Maatify\ExchangeRates\Provider\Management\DTO\ProviderListItemDTO;
use Maatify\ExchangeRates\Rate\Management\DTO\RateCollectionDTO;
use Maatify\ExchangeRates\Rate\Management\DTO\RateDTO;
use Maatify\ExchangeRates\Rate\Management\DTO\RateListItemDTO;
use Maatify\ExchangeRates\RateHistory\Management\DTO\RateHistoryCollectionDTO;
use Maatify\ExchangeRates\RateHistory\Management\DTO\RateHistoryListItemDTO;
use Maatify\ExchangeRates\Rate\Consumer\DTO\ConsumerRateCollectionDTO;
use Maatify\ExchangeRates\Rate\Consumer\DTO\ConsumerRateDTO;
use PHPUnit\Framework\TestCase;

/** The serialized keys and value types are what consumers read, so they are pinned exactly. */
final class DtoSerializationTest extends TestCase
{
    public function testProvider(): void
    {
        $dto = new ProviderDTO(3, 'European Central Bank', 'ECB', null, true, 2, '2026-03-10 12:00:00', '2026-03-11 12:00:00', null);

        self::assertSame([
            'id'            => 3,
            'name'          => 'European Central Bank',
            'code'          => 'ECB',
            'description'   => null,
            'is_active'     => true,
            'display_order' => 2,
            'created_at'    => '2026-03-10 12:00:00',
            'updated_at'    => '2026-03-11 12:00:00',
            'deleted_at'    => null,
        ], $dto->jsonSerialize());
    }

    public function testProviderListItem(): void
    {
        $dto = new ProviderListItemDTO(3, 'European Central Bank', 'ECB', false, 2, '2026-03-10 12:00:00');

        self::assertSame([
            'id'            => 3,
            'name'          => 'European Central Bank',
            'code'          => 'ECB',
            'is_active'     => false,
            'display_order' => 2,
            'created_at'    => '2026-03-10 12:00:00',
        ], $dto->jsonSerialize());

        self::assertCollection([$dto], new ProviderCollectionDTO([$dto]));
    }

    public function testRate(): void
    {
        $dto = new RateDTO(
            9,
            3,
            'European Central Bank',
            'ECB',
            'USD',
            'EGP',
            '48.7500000000',
            false,
            4,
            '2026-03-10 12:00:00',
            null,
            '2026-03-12 12:00:00',
        );

        self::assertSame([
            'id'                   => 9,
            'provider_id'          => 3,
            'provider_name'        => 'European Central Bank',
            'provider_code'        => 'ECB',
            'base_currency_code'   => 'USD',
            'target_currency_code' => 'EGP',
            'rate'                 => '48.7500000000',
            'is_active'            => false,
            'display_order'        => 4,
            'created_at'           => '2026-03-10 12:00:00',
            'updated_at'           => null,
            'deleted_at'           => '2026-03-12 12:00:00',
        ], $dto->jsonSerialize());
    }

    public function testRateListItem(): void
    {
        $dto = new RateListItemDTO(9, 3, 'European Central Bank', 'USD', 'EGP', '48.7500000000', true, 4);

        self::assertSame([
            'id'                   => 9,
            'provider_id'          => 3,
            'provider_name'        => 'European Central Bank',
            'base_currency_code'   => 'USD',
            'target_currency_code' => 'EGP',
            'rate'                 => '48.7500000000',
            'is_active'            => true,
            'display_order'        => 4,
        ], $dto->jsonSerialize());

        self::assertCollection([$dto], new RateCollectionDTO([$dto]));
    }

    public function testRateHistoryListItem(): void
    {
        $dto = new RateHistoryListItemDTO(
            21,
            9,
            3,
            'European Central Bank',
            'USD',
            'EGP',
            '48.7500000000',
            '2026-03-10 11:00:00',
            '2026-03-10 12:00:00',
        );

        self::assertSame([
            'id'                   => 21,
            'rate_id'              => 9,
            'provider_id'          => 3,
            'provider_name'        => 'European Central Bank',
            'base_currency_code'   => 'USD',
            'target_currency_code' => 'EGP',
            'rate'                 => '48.7500000000',
            'recorded_at'          => '2026-03-10 11:00:00',
            'created_at'           => '2026-03-10 12:00:00',
        ], $dto->jsonSerialize());

        self::assertCollection([$dto], new RateHistoryCollectionDTO([$dto]));
    }

    public function testConsumerRateDoesNotExposeTheProvider(): void
    {
        $dto = new ConsumerRateDTO('USD', 'EGP', '48.7500000000', 3);

        self::assertSame(3, $dto->providerId);
        self::assertSame([
            'base_currency_code'   => 'USD',
            'target_currency_code' => 'EGP',
            'rate'                 => '48.7500000000',
        ], $dto->jsonSerialize());

        self::assertCollection([$dto], new ConsumerRateCollectionDTO([$dto]));
    }

    public function testAnEmptyCollectionIsAnEmptyJsonList(): void
    {
        self::assertSame('[]', json_encode(new ConsumerRateCollectionDTO([])));
    }

    /**
     * @param list<\JsonSerializable>                                      $items
     * @param \IteratorAggregate<int, \JsonSerializable>&\JsonSerializable $collection
     */
    private static function assertCollection(array $items, \IteratorAggregate&\JsonSerializable $collection): void
    {
        self::assertSame($items, iterator_to_array($collection));
        self::assertSame($items, $collection->jsonSerialize());
        self::assertSame(json_encode($items), json_encode($collection));
    }
}
