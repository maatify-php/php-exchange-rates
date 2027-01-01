<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Integration;

use Maatify\ExchangeRates\Rate\Management\Command\UpdateRateCommand;
use Maatify\ExchangeRates\RateHistory\Management\DTO\RateHistoryListItemDTO;
use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;
use Maatify\ExchangeRates\Rate\Consumer\Repository\Pdo\PdoConsumerRateQueryRepository;
use Maatify\ExchangeRates\RateHistory\Management\Repository\Pdo\PdoRateHistoryQueryRepository;
use Maatify\ExchangeRates\RateHistory\Management\Repository\Pdo\RateHistoryWriter;
use Maatify\ExchangeRates\Tests\Integration\Support\MariaDbTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class RateHistoryTest extends MariaDbTestCase
{
    private int $ecb;
    private int $cbe;
    private int $usd;
    private int $eur;

    /**
     * ECB USD/EGP: 48 on 1 January, 50 on 3 January, 49 written last for 2 January.
     * CBE USD/EGP: 47 on 2 January. ECB EUR/EGP: 52 on 1 January.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->ecb = $this->provider('ECB', 'Europe bank');
        $this->cbe = $this->provider('CBE');
        $this->usd = $this->rate($this->ecb, 'USD', 'EGP', '48', '2026-01-01 00:00:00');
        $this->rate($this->cbe, 'USD', 'EGP', '47', '2026-01-02 06:00:00');
        $this->eur = $this->rate($this->ecb, 'EUR', 'EGP', '52', '2026-01-01 00:00:00');
        $this->rates()->updateRate(new UpdateRateCommand($this->usd, '50', '2026-01-03 00:00:00'));
        $this->rates()->updateRate(new UpdateRateCommand($this->usd, '49', '2026-01-02 00:00:00'));
    }

    public function testTheHistoryOfOneRateIsNewestMomentFirst(): void
    {
        $page = $this->history()->listByRateId($this->usd, 1, 2);

        self::assertSame(['50', '49'], self::wholeRates($page['data']));
        self::assertSame(['page' => 1, 'per_page' => 2, 'total' => 3, 'filtered' => 3], $page['pagination']);
        self::assertSame(['48'], self::wholeRates($this->history()->listByRateId($this->usd, 2, 2)['data']));

        $item = $page['data'][0];
        self::assertSame($this->usd, $item->rateId);
        self::assertSame($this->ecb, $item->providerId);
        self::assertSame('Europe bank', $item->providerName);
        self::assertSame('USD', $item->baseCurrencyCode);
        self::assertSame('EGP', $item->targetCurrencyCode);
        self::assertSame('50.0000000000', $item->rate);
        self::assertSame('2026-01-03 00:00:00', $item->recordedAt);
        self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $item->createdAt);
    }

    public function testEveryListGivesTheSameItems(): void
    {
        $items = $this->history()->listByRateId($this->usd)['data'];

        self::assertCount(3, $items);
        self::assertEquals($items, $this->history()->listByPair('USD', 'EGP', 1, 30, $this->ecb)['data']);
        self::assertEquals($items, $this->history()->list(1, 10, null, ['rate_id' => $this->usd])['data']);
    }

    public function testARateWithoutHistoryGivesAnEmptyPage(): void
    {
        self::assertSame(
            ['data' => [], 'pagination' => ['page' => 1, 'per_page' => 20, 'total' => 0, 'filtered' => 0]],
            $this->history()->listByRateId($this->usd + 1000),
        );
    }

    public function testTheHistoryOfAPairCoversAllProvidersOrOne(): void
    {
        $all = $this->history()->listByPair('usd', 'egp');
        self::assertSame(['50', '47', '49', '48'], self::wholeRates($all['data']));
        self::assertSame(['page' => 1, 'per_page' => 30, 'total' => 4, 'filtered' => 4], $all['pagination']);

        $one = $this->history()->listByPair('USD', 'EGP', 2, 2, $this->ecb);
        self::assertSame(['48'], self::wholeRates($one['data']));
        self::assertSame(['page' => 2, 'per_page' => 2, 'total' => 3, 'filtered' => 3], $one['pagination']);

        self::assertSame([], $this->history()->listByPair('EGP', 'USD')['data']);
    }

    /** @return array<string, array{?string, array<string, mixed>, list<string>}> */
    public static function lists(): array
    {
        return [
            'everything, newest moment first'     => [null, [], ['50', '47', '49', '52', '48']],
            'base currency'                       => [null, ['base_currency_code' => ' eur '], ['52']],
            'target currency'                     => [null, ['target_currency_code' => ' egp '], ['50', '47', '49', '52', '48']],
            'target currency without history'     => [null, ['target_currency_code' => 'SAR'], []],
            'from a moment, included'             => [null, ['recorded_from' => '2026-01-02 06:00:00'], ['50', '47']],
            'to a moment, included'               => [null, ['recorded_to' => '2026-01-02 00:00:00'], ['49', '52', '48']],
            'between two moments'                 => [null, ['recorded_from' => '2026-01-02 00:00:00', 'recorded_to' => '2026-01-02 23:59:59'], ['47', '49']],
            'search in the base'                  => ['eu', [], ['52']],
            'search in the target'                => [' gp ', [], ['50', '47', '49', '52', '48']],
            'search with a filter'                => ['usd', ['recorded_to' => '2026-01-01 00:00:00'], ['48']],
            'a percent sign is searched as text'  => ['%', [], []],
            'an underscore is searched as text'   => ['u_d', [], []],
            'blank filters are ignored'           => [' ', ['id' => '', 'rate_id' => '', 'provider_id' => '', 'base_currency_code' => ' ', 'target_currency_code' => ' ', 'recorded_from' => ' ', 'recorded_to' => ' '], ['50', '47', '49', '52', '48']],
            'null filters are ignored'            => [null, ['id' => null, 'rate_id' => null, 'provider_id' => null, 'base_currency_code' => null, 'target_currency_code' => null, 'recorded_from' => null, 'recorded_to' => null], ['50', '47', '49', '52', '48']],
        ];
    }

    /**
     * @param array<string, mixed> $filters
     * @param list<string>         $expected
     */
    #[DataProvider('lists')]
    public function testTheFullListFiltersAndCounts(?string $search, array $filters, array $expected): void
    {
        $page = $this->history()->list(1, 10, $search, $filters);

        self::assertSame($expected, self::wholeRates($page['data']));
        self::assertSame(
            ['page' => 1, 'per_page' => 10, 'total' => 5, 'filtered' => count($expected)],
            $page['pagination'],
        );
    }

    /** @return array<string, array{string, mixed}> */
    public static function unusableFilters(): array
    {
        return [
            'a moment in words'           => ['recorded_from', 'yesterday'],
            'a moment that is not a time' => ['recorded_to', 'abc'],
            'a day that does not exist'   => ['recorded_to', '2026-02-30 00:00:00'],
            'a day without a time'        => ['recorded_from', '2026-01-02'],
            'a moment that is a number'   => ['recorded_to', 5],
            'an id in words'              => ['id', 'x'],
            'an id with a decimal part'   => ['id', '1.9'],
            'an id in another notation'   => ['rate_id', '1e0'],
            'an id with a leading zero'   => ['rate_id', '01'],
            'an id of zero'               => ['provider_id', 0],
            'a negative id'               => ['provider_id', '-1'],
            'an id that does not fit'     => ['provider_id', '99999999999999999999'],
            'an id that is a boolean'     => ['id', true],
            'several ids'                 => ['rate_id', [1]],
            'several currencies'          => ['target_currency_code', ['EGP']],
            'a currency that is a number' => ['base_currency_code', 1.5],
        ];
    }

    #[DataProvider('unusableFilters')]
    public function testTheFullListRefusesAFilterItCannotUse(string $filter, mixed $value): void
    {
        $this->expectException(ExchangeRatesInvalidArgumentException::class);
        $this->expectExceptionMessage("[{$filter}]");

        $this->history()->list(1, 10, null, [$filter => $value]);
    }

    /** A repository is reachable without its service, so it keeps the rule of the column itself. */
    public function testTheRepositoriesRefuseAMomentThatIsNotOne(): void
    {
        $reads = [
            'the history'      => fn(): ?string => (new PdoRateHistoryQueryRepository($this->pdo))->findRateAt('USD', 'EGP', 'yesterday', null),
            'the usable rates' => fn(): ?string => (new PdoConsumerRateQueryRepository($this->pdo))->findRateAt('USD', 'EGP', 'yesterday', null),
        ];

        $refused = [];
        foreach ($reads as $name => $read) {
            try {
                $read();
            } catch (ExchangeRatesInvalidArgumentException) {
                $refused[] = $name;
            }
        }

        self::assertSame(array_keys($reads), $refused);
    }

    public function testTheFullListFiltersByIds(): void
    {
        self::assertSame(['52'], self::wholeRates($this->history()->list(1, 10, null, ['rate_id' => (string) $this->eur])['data']));
        self::assertSame(['47'], self::wholeRates($this->history()->list(1, 10, null, ['provider_id' => $this->cbe])['data']));

        $newest = $this->history()->list(1, 1, null, [])['data'][0];
        $byId   = $this->history()->list(1, 10, null, ['id' => $newest->id]);
        self::assertEquals([$newest], $byId['data']);
        self::assertSame(1, $byId['pagination']['filtered']);
    }

    public function testTheFullListKeepsThePageAndItsSizeInsideTheLimits(): void
    {
        $low = $this->history()->list(0, 0, null, []);
        self::assertSame(['50'], self::wholeRates($low['data']));
        self::assertSame(['page' => 1, 'per_page' => 1, 'total' => 5, 'filtered' => 5], $low['pagination']);

        self::assertSame(100, $this->history()->list(1, 101, null, [])['pagination']['per_page']);
        self::assertSame(['49', '52'], self::wholeRates($this->history()->list(2, 2, null, [])['data']));
    }

    /** @return array<string, array{string, bool, ?string}> */
    public static function moments(): array
    {
        return [
            'before the first value'              => ['2025-12-31 23:59:59', true, null],
            'exactly at the first value'          => ['2026-01-01 00:00:00', true, '48.0000000000'],
            'a value written late counts'         => ['2026-01-02 12:00:00', true, '49.0000000000'],
            'after the last value'                => ['2030-01-01 00:00:00', true, '50.0000000000'],
            'any provider gives the newest value' => ['2026-01-02 12:00:00', false, '47.0000000000'],
        ];
    }

    #[DataProvider('moments')]
    public function testTheRateAtAMoment(string $moment, bool $ecbOnly, ?string $expected): void
    {
        self::assertSame(
            $expected,
            $this->history()->findRateAt('usd', 'egp', $moment, $ecbOnly ? $this->ecb : null),
        );
    }

    public function testTheFullListPutsTheLastWrittenFirstInTheSameSecond(): void
    {
        foreach (['60', '61', '62'] as $value) {
            $this->rates()->updateRate(new UpdateRateCommand($this->usd, $value, '2026-01-04 00:00:00'));
        }

        // Reading this index backwards gives the right order by chance. Without it only the query decides.
        $last = $this->withoutIndex(
            'maa_er_rate_history',
            'idx_maa_er_rh_recorded_at',
            fn(): array => self::wholeRates($this->history()->list(1, 4, null, [])['data']),
        );

        self::assertSame(['62', '61', '60', '50'], $last);
    }

    public function testTheWriterReturnsTheIdOfItsRow(): void
    {
        $id = (new RateHistoryWriter($this->pdo, $this->clock))->write($this->usd, $this->ecb, 'usd', 'egp', '70');

        $row = $this->history()->list(1, 1, null, ['id' => $id])['data'][0];
        self::assertSame($id, $row->id);
        self::assertSame('70.0000000000', $row->rate);
        self::assertSame(self::NOW, $row->recordedAt);
    }

    public function testTheHistoryStaysAfterTheRateAndItsProviderAreDeleted(): void
    {
        $this->rates()->softDelete($this->usd);
        $this->providers()->softDelete($this->ecb);

        self::assertCount(3, $this->history()->listByRateId($this->usd)['data']);
        self::assertCount(3, $this->history()->listByPair('USD', 'EGP', 1, 30, $this->ecb)['data']);
        self::assertCount(5, $this->history()->list(1, 10, null, [])['data']);
        self::assertSame('48.0000000000', $this->history()->findRateAt('USD', 'EGP', '2026-01-01 12:00:00', $this->ecb));
        self::assertNull($this->history()->findRateAt('EGP', 'USD', '2026-01-01 12:00:00'));
    }

    public function testAMomentInAnotherFormatIsRefused(): void
    {
        $this->expectException(ExchangeRatesInvalidArgumentException::class);

        $this->history()->findRateAt('USD', 'EGP', '2026-01-01T12:00:00');
    }

    /**
     * @param  list<RateHistoryListItemDTO> $items
     * @return list<string> the whole part of each rate, which is unique in this data
     */
    private static function wholeRates(array $items): array
    {
        return array_map(static fn(RateHistoryListItemDTO $item): string => explode('.', $item->rate)[0], $items);
    }
}
