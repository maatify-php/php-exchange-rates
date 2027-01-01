<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Integration;

use Maatify\ExchangeRates\Rate\Management\Command\CreateRateCommand;
use Maatify\ExchangeRates\Rate\Management\Command\UpdateRateCommand;
use Maatify\ExchangeRates\Rate\Management\DTO\RateListItemDTO;
use Maatify\ExchangeRates\Exception\ExchangeRatesCodeAlreadyExistsException;
use Maatify\ExchangeRates\Exception\ExchangeRatesConflictException;
use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;
use Maatify\ExchangeRates\Exception\ExchangeRatesNotFoundException;
use Maatify\ExchangeRates\Tests\Integration\Support\MariaDbTestCase;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;

final class RateManagementTest extends MariaDbTestCase
{
    public function testANewRateIsActiveComesLastInItsProviderAndStartsItsHistory(): void
    {
        $ecb = $this->provider('ECB', 'Europe bank');
        $cbe = $this->provider('CBE');
        $this->rate($cbe, 'USD', 'EGP', '48');

        $first  = $this->rate($ecb, 'usd', 'egp', '48.75', '2024-06-15 12:00:00');
        $second = $this->rate($ecb, 'EUR', 'EGP', '52');

        $rate = $this->rateQueries()->getById($first);
        self::assertSame($first, $rate->id);
        self::assertSame($ecb, $rate->providerId);
        self::assertSame('Europe bank', $rate->providerName);
        self::assertSame('ECB', $rate->providerCode);
        self::assertSame('USD', $rate->baseCurrencyCode);
        self::assertSame('EGP', $rate->targetCurrencyCode);
        self::assertSame('48.7500000000', $rate->rate);
        self::assertTrue($rate->isActive);
        self::assertSame(1, $rate->displayOrder);
        self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $rate->createdAt);
        self::assertNull($rate->updatedAt);
        self::assertNull($rate->deletedAt);
        self::assertSame(2, $this->rateQueries()->getById($second)->displayOrder);

        self::assertSame([['48.7500000000', '2024-06-15 12:00:00']], $this->historyOf($first));
        self::assertSame([['52.0000000000', self::NOW]], $this->historyOf($second), 'Without a moment the clock is used.');
    }

    public function testTheWholePrecisionIsStored(): void
    {
        $provider = $this->provider('ECB');

        $small = $this->rate($provider, 'IDR', 'BTC', '0.0000000001');
        $large = $this->rate($provider, 'BTC', 'IDR', '99999999999999.9999999999');

        self::assertSame('0.0000000001', $this->rateQueries()->getById($small)->rate);
        self::assertSame('99999999999999.9999999999', $this->rateQueries()->getById($large)->rate);
        self::assertSame([['99999999999999.9999999999', self::NOW]], $this->historyOf($large));
    }

    public function testAPairIsUsedOncePerProvider(): void
    {
        $ecb = $this->provider('ECB');
        $this->rate($ecb, 'USD', 'EGP', '48');

        try {
            $this->rate($ecb, 'USD', 'EGP', '49');
            self::fail('The pair was accepted twice.');
        } catch (ExchangeRatesCodeAlreadyExistsException $e) {
            self::assertSame(
                "ExchangeRates: a rate for pair [USD/EGP] already exists for provider_id [{$ecb}].",
                $e->getMessage(),
            );
        }
        self::assertSame(1, $this->countRows('maa_er_rates'));
        self::assertSame(1, $this->countRows('maa_er_rate_history'));

        $this->rate($ecb, 'EGP', 'USD', '0.02');
        $this->rate($this->provider('CBE'), 'USD', 'EGP', '48');
        self::assertSame(3, $this->countRows('maa_er_rates'));
    }

    public function testARateNeedsAnExistingActiveProvider(): void
    {
        $inactive = $this->provider('OFF');
        $this->providers()->updateStatus($inactive, false);
        $deleted = $this->provider('OLD');
        $this->providers()->softDelete($deleted);
        $both = $this->provider('GONE');
        $this->providers()->updateStatus($both, false);
        $this->providers()->softDelete($both);
        $missing = $both + 1000;

        $refusals = [
            [$both, ExchangeRatesConflictException::providerIsDeleted($both)],
            [$inactive, ExchangeRatesConflictException::providerIsInactive($inactive)],
            [$deleted, ExchangeRatesConflictException::providerIsDeleted($deleted)],
            [$missing, ExchangeRatesNotFoundException::withId($missing)],
        ];
        foreach ($refusals as [$provider, $expected]) {
            try {
                $this->rate($provider, 'USD', 'EGP', '48');
                self::fail('The provider was accepted.');
            } catch (ExchangeRatesConflictException|ExchangeRatesNotFoundException $e) {
                self::assertInstanceOf($expected::class, $e);
                self::assertSame($expected->getMessage(), $e->getMessage());
            }
        }
        self::assertSame(0, $this->countRows('maa_er_rates'));
    }

    public function testANewValueIsAddedToTheHistoryAndTheOldOneStays(): void
    {
        $provider = $this->provider('ECB');
        $id       = $this->rate($provider, 'USD', 'EGP', '48', '2024-06-15 12:00:00');
        $other    = $this->rate($provider, 'EUR', 'EGP', '52');

        $this->rates()->updateRate(new UpdateRateCommand($id, '49.2', '2024-06-16 12:00:00'));
        $this->clock->moveTo('2026-03-11 09:30:00');
        $this->rates()->updateRate(new UpdateRateCommand($id, '50'));

        self::assertSame('50.0000000000', $this->rateQueries()->getById($id)->rate);
        self::assertNotNull($this->rateQueries()->getById($id)->updatedAt);
        self::assertSame([
            ['48.0000000000', '2024-06-15 12:00:00'],
            ['49.2000000000', '2024-06-16 12:00:00'],
            ['50.0000000000', '2026-03-11 09:30:00'],
        ], $this->historyOf($id));
        self::assertSame('52.0000000000', $this->rateQueries()->getById($other)->rate);
        self::assertCount(1, $this->historyOf($other));
    }

    public function testTheSameValueIsRefusedHoweverItIsWritten(): void
    {
        $id = $this->rate($this->provider('ECB'), 'USD', 'EGP', '48.75');

        try {
            $this->rates()->updateRate(new UpdateRateCommand($id, '048.7500'));
            self::fail('The same value was accepted.');
        } catch (ExchangeRatesConflictException $e) {
            self::assertSame(
                "ExchangeRates: rate_id [{$id}] already has the submitted value. No change recorded.",
                $e->getMessage(),
            );
        }
        self::assertCount(1, $this->historyOf($id));
    }

    public function testTheSmallestChangeIsAccepted(): void
    {
        $id = $this->rate($this->provider('ECB'), 'USD', 'EGP', '48.1000000001');

        $this->rates()->updateRate(new UpdateRateCommand($id, '48.1000000002'));

        self::assertSame('48.1000000002', $this->rateQueries()->getById($id)->rate);
        self::assertCount(2, $this->historyOf($id));
    }

    public function testADisabledRateOfADisabledProviderCanBeUpdatedAndStaysAsItWas(): void
    {
        $provider = $this->provider('ECB');
        $this->rate($provider, 'EUR', 'EGP', '52');
        $id = $this->rate($provider, 'USD', 'EGP', '48');
        $this->rates()->updateStatus($id, false);
        $this->providers()->updateStatus($provider, false);

        $this->rates()->updateRate(new UpdateRateCommand($id, '50'));

        $rate = $this->rateQueries()->getById($id);
        self::assertSame('50.0000000000', $rate->rate);
        self::assertFalse($rate->isActive);
        self::assertSame(2, $rate->displayOrder);
    }

    public function testRatesOfADeletedProviderStayVisibleToTheAdmin(): void
    {
        $provider = $this->provider('ECB');
        $id       = $this->rate($provider, 'USD', 'EGP', '48');

        $this->providers()->softDelete($provider);

        self::assertNull($this->rateQueries()->getById($id)->deletedAt);
        self::assertSame(['USD/EGP'], self::pairs($this->rateQueries()->list(1, 10)['data']));
    }

    public function testStatusCanBeTurnedOffAndOnForOneRate(): void
    {
        $provider = $this->provider('ECB');
        $id       = $this->rate($provider, 'USD', 'EGP', '48');
        $other    = $this->rate($provider, 'EUR', 'EGP', '52');

        $this->rates()->updateStatus($id, false);
        self::assertFalse($this->rateQueries()->getById($id)->isActive);
        self::assertTrue($this->rateQueries()->getById($other)->isActive);

        $this->rates()->updateStatus($id, true);
        self::assertTrue($this->rateQueries()->getById($id)->isActive);
    }

    public function testADeletedRateKeepsItsRowAndItsHistory(): void
    {
        $id = $this->rate($this->provider('ECB'), 'USD', 'EGP', '48');

        $this->rates()->softDelete($id);

        self::assertSame(self::NOW, $this->rateQueries()->getById($id)->deletedAt);
        self::assertCount(1, $this->historyOf($id));
    }

    /** @return array<string, array{\Closure(self, int): void}> */
    public static function changes(): array
    {
        return [
            'update'  => [static function (self $test, int $id): void {
                $test->rates()->updateRate(new UpdateRateCommand($id, '50'));
            }],
            'disable' => [static fn(self $test, int $id) => $test->rates()->updateStatus($id, false)],
            'reorder' => [static fn(self $test, int $id) => $test->rates()->updateDisplayOrder($id, 1)],
            'delete'  => [static fn(self $test, int $id) => $test->rates()->softDelete($id)],
        ];
    }

    /** @param \Closure(self, int): void $change */
    #[DataProvider('changes')]
    public function testAMissingOrDeletedRateCannotBeChanged(\Closure $change): void
    {
        $provider = $this->provider('ECB');
        $this->rate($provider, 'EUR', 'EGP', '52');
        $id = $this->rate($provider, 'USD', 'EGP', '48');
        $this->rates()->softDelete($id);
        $before = $this->rateQueries()->getById($id);

        foreach ([$id, $id + 1000] as $target) {
            try {
                $change($this, $target);
                self::fail('The change was accepted.');
            } catch (ExchangeRatesNotFoundException $e) {
                self::assertSame("ExchangeRates: record with id [{$target}] not found.", $e->getMessage());
            }
        }
        self::assertEquals($before, $this->rateQueries()->getById($id));
        self::assertCount(1, $this->historyOf($id));
    }

    public function testAMissingIdIsNotFound(): void
    {
        $this->expectException(ExchangeRatesNotFoundException::class);
        $this->expectExceptionMessage('record with id [1000] not found');

        $this->rateQueries()->getById(1000);
    }

    /** @return array<string, array{string}> */
    public static function tablesOfACreation(): array
    {
        return ['the rate itself' => ['maa_er_rates'], 'its first history row' => ['maa_er_rate_history']];
    }

    #[DataProvider('tablesOfACreation')]
    public function testNothingIsSavedWhenOneWriteOfACreationFails(string $table): void
    {
        $provider = $this->provider('ECB');
        $this->refuse('INSERT', $table);

        try {
            $this->rates()->create(new CreateRateCommand($provider, 'USD', 'EGP', '48'));
            self::fail('The write was not refused.');
        } catch (PDOException $e) {
            self::assertStringContainsString('refused by the test', $e->getMessage());
        } finally {
            $this->allow();
        }
        self::assertSame(0, $this->countRows('maa_er_rates'));
        self::assertGreaterThan(0, $this->rate($provider, 'USD', 'EGP', '48'), 'The connection stays usable.');
    }

    public function testTheOldValueStaysWhenTheHistoryOfTheNewOneCannotBeWritten(): void
    {
        $id = $this->rate($this->provider('ECB'), 'USD', 'EGP', '48');
        $this->refuse('INSERT', 'maa_er_rate_history');

        try {
            $this->rates()->updateRate(new UpdateRateCommand($id, '50'));
            self::fail('The history write was not refused.');
        } catch (PDOException $e) {
            self::assertStringContainsString('refused by the test', $e->getMessage());
        } finally {
            $this->allow();
        }
        self::assertSame('48.0000000000', $this->rateQueries()->getById($id)->rate);
    }

    public function testTheRepositoryAnswersForMissingRowsWithoutTheService(): void
    {
        $this->expectException(ExchangeRatesNotFoundException::class);
        $this->expectExceptionMessage('record with id [1000] not found');
        $this->rateRepository()->updateRate(new UpdateRateCommand(1000, '50'));
    }

    /** @return array<string, array{?string, array<string, string|int|bool>, list<string>}> */
    public static function lists(): array
    {
        return [
            'no filter hides the deleted' => [null, [], ['USD/SAR', 'USD/EGP', 'EUR/EGP']],
            'active'                      => [null, ['is_active' => 1], ['USD/SAR', 'USD/EGP']],
            'inactive'                    => [null, ['is_active' => '0'], ['EUR/EGP']],
            'base currency in any case'   => [null, ['base_currency_code' => 'usd'], ['USD/SAR', 'USD/EGP']],
            'deleted only'                => [null, ['deleted' => 1], ['GBP/EGP']],
            'not deleted'                 => [null, ['deleted' => 0], ['USD/SAR', 'USD/EGP', 'EUR/EGP']],
            'search in the base'          => ['eur', [], ['EUR/EGP']],
            'start of the target'         => [' eg ', [], ['USD/EGP', 'EUR/EGP']],
            'end of the target'           => ['gp', [], ['USD/EGP', 'EUR/EGP']],
            'search with a filter'        => ['egp', ['is_active' => 1], ['USD/EGP']],
            'blank search'                => [' ', [], ['USD/SAR', 'USD/EGP', 'EUR/EGP']],
            'nothing matches'             => ['zzz', [], []],
            'a percent sign is text'      => ['%', [], []],
            'an underscore is text'       => ['u_d', [], []],
            'blank filters are ignored'   => [null, ['provider_id' => '', 'is_active' => '', 'base_currency_code' => ' ', 'deleted' => ' '], ['USD/SAR', 'USD/EGP', 'EUR/EGP']],
            'a flag as a boolean'         => [null, ['is_active' => false], ['EUR/EGP']],
            'a currency as typed'         => [null, ['base_currency_code' => ' usd '], ['USD/SAR', 'USD/EGP']],
        ];
    }

    /** @return array<string, array{string, mixed}> */
    public static function unusableFilters(): array
    {
        return [
            'a provider in words'          => ['provider_id', 'ECB'],
            'an id with a decimal part'    => ['provider_id', '1.9'],
            'an id of zero'                => ['provider_id', 0],
            'a flag in words'              => ['is_active', 'true'],
            'a deletion in words'          => ['deleted', 'yes'],
            'several currencies'           => ['base_currency_code', ['USD']],
        ];
    }

    #[DataProvider('unusableFilters')]
    public function testTheListRefusesAFilterItCannotUse(string $filter, mixed $value): void
    {
        $this->expectException(ExchangeRatesInvalidArgumentException::class);
        $this->expectExceptionMessage("[{$filter}]");

        $this->rateQueries()->list(1, 10, null, [$filter => $value]);
    }

    /**
     * Rates of different providers can share a position; the newest one is listed first.
     *
     * @param array<string, string|int|bool> $filters
     * @param list<string>                   $expected
     */
    #[DataProvider('lists')]
    public function testListFiltersAndCounts(?string $search, array $filters, array $expected): void
    {
        $ecb = $this->provider('ECB');
        $this->rate($ecb, 'USD', 'EGP', '48');
        $eur = $this->rate($ecb, 'EUR', 'EGP', '52');
        $gbp = $this->rate($ecb, 'GBP', 'EGP', '61');
        $this->rate($this->provider('SAMA'), 'USD', 'SAR', '3.75');
        $this->rates()->updateStatus($eur, false);
        $this->rates()->softDelete($gbp);

        $page = $this->rateQueries()->list(1, 10, $search, $filters);

        self::assertSame($expected, self::pairs($page['data']));
        foreach ($page['data'] as $item) {
            self::assertSame($item->baseCurrencyCode !== 'EUR', $item->isActive);
        }
        self::assertSame(
            ['page' => 1, 'per_page' => 10, 'total' => 4, 'filtered' => count($expected)],
            $page['pagination'],
        );
    }

    public function testListOfOneProviderInPages(): void
    {
        $ecb = $this->provider('ECB', 'Europe bank');
        $id  = $this->rate($ecb, 'USD', 'EGP', '48');
        $this->rate($ecb, 'EUR', 'EGP', '52');
        $this->rate($ecb, 'GBP', 'EGP', '61');
        $this->rate($this->provider('SAMA'), 'USD', 'SAR', '3.75');

        $first  = $this->rateQueries()->list(1, 2, null, ['provider_id' => $ecb]);
        $second = $this->rateQueries()->list(2, 2, null, ['provider_id' => (string) $ecb]);

        self::assertSame(['USD/EGP', 'EUR/EGP'], self::pairs($first['data']));
        self::assertSame(['GBP/EGP'], self::pairs($second['data']));
        self::assertSame(['page' => 2, 'per_page' => 2, 'total' => 4, 'filtered' => 3], $second['pagination']);
        self::assertEquals(
            new RateListItemDTO($id, $ecb, 'Europe bank', 'USD', 'EGP', '48.0000000000', true, 1),
            $first['data'][0],
        );
    }

    /**
     * @param  list<RateListItemDTO> $items
     * @return list<string>
     */
    private static function pairs(array $items): array
    {
        return array_map(
            static fn(RateListItemDTO $item): string => $item->baseCurrencyCode . '/' . $item->targetCurrencyCode,
            $items,
        );
    }
}
