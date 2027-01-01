<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Integration;

use Maatify\ExchangeRates\Provider\Management\Command\CreateProviderCommand;
use Maatify\ExchangeRates\Provider\Management\Command\UpdateProviderCommand;
use Maatify\ExchangeRates\Provider\Management\DTO\ProviderListItemDTO;
use Maatify\ExchangeRates\Exception\ExchangeRatesCodeAlreadyExistsException;
use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;
use Maatify\ExchangeRates\Exception\ExchangeRatesNotFoundException;
use Maatify\ExchangeRates\Tests\Integration\Support\MariaDbTestCase;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;

final class ProviderManagementTest extends MariaDbTestCase
{
    public function testANewProviderIsActiveAndComesLast(): void
    {
        $first  = $this->providers()->create(new CreateProviderCommand('البنك المركزي', 'cbe', 'Daily feed'));
        $second = $this->provider('ECB');

        $provider = $this->providerQueries()->getById($first);
        self::assertSame($first, $provider->id);
        self::assertSame('البنك المركزي', $provider->name);
        self::assertSame('CBE', $provider->code);
        self::assertSame('Daily feed', $provider->description);
        self::assertTrue($provider->isActive);
        self::assertSame(1, $provider->displayOrder);
        self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $provider->createdAt);
        self::assertNull($provider->updatedAt);
        self::assertNull($provider->deletedAt);

        self::assertSame(2, $this->providerQueries()->getById($second)->displayOrder);
        self::assertNull($this->providerQueries()->getById($second)->description);
    }

    public function testACodeIsUsedOnceEvenAfterItsProviderIsDeleted(): void
    {
        $id = $this->provider('ECB');
        self::assertProviderCodeIsTaken(fn() => $this->provider('ecb'));

        $this->providers()->softDelete($id);
        self::assertProviderCodeIsTaken(fn() => $this->provider('ECB'));
        self::assertSame(1, $this->countRows('maa_er_providers'));
    }

    public function testUpdateChangesTheNameAndDescriptionOnly(): void
    {
        $id = $this->provider('ECB');
        $this->providers()->updateStatus($id, false);

        $this->providers()->update(new UpdateProviderCommand($id, 'European Central Bank', 'Daily feed'));

        $provider = $this->providerQueries()->getById($id);
        self::assertSame('European Central Bank', $provider->name);
        self::assertSame('Daily feed', $provider->description);
        self::assertSame('ECB', $provider->code);
        self::assertSame(1, $provider->displayOrder);
        self::assertFalse($provider->isActive);
        self::assertNotNull($provider->updatedAt);

        $this->providers()->update(new UpdateProviderCommand($id, 'European Central Bank', null));
        self::assertNull($this->providerQueries()->getById($id)->description);
    }

    public function testStatusCanBeTurnedOffAndOnForOneProvider(): void
    {
        $id    = $this->provider('ECB');
        $other = $this->provider('CBE');

        $this->providers()->updateStatus($id, false);
        self::assertFalse($this->providerQueries()->getById($id)->isActive);
        self::assertFalse($this->providerQueries()->getByCode('ECB')->isActive);
        self::assertTrue($this->providerQueries()->getById($other)->isActive);

        $this->providers()->updateStatus($id, true);
        self::assertTrue($this->providerQueries()->getById($id)->isActive);
    }

    public function testADeletedProviderKeepsItsRowAndIsFoundByIdOnly(): void
    {
        $id = $this->provider('ECB');

        $this->providers()->softDelete($id);

        self::assertSame(self::NOW, $this->providerQueries()->getById($id)->deletedAt);
        $this->expectException(ExchangeRatesNotFoundException::class);
        $this->expectExceptionMessage('record with code [ECB] not found');
        $this->providerQueries()->getByCode('ECB');
    }

    public function testAProviderIsFoundByItsCodeInAnyCase(): void
    {
        $id = $this->provider('ECB');

        self::assertEquals($this->providerQueries()->getById($id), $this->providerQueries()->getByCode(' ecb '));
    }

    /** @return array<string, array{\Closure(self, int): void}> */
    public static function changes(): array
    {
        return [
            'update'  => [static fn(self $test, int $id) => $test->providers()->update(new UpdateProviderCommand($id, 'New name', null))],
            'disable' => [static fn(self $test, int $id) => $test->providers()->updateStatus($id, false)],
            'reorder' => [static fn(self $test, int $id) => $test->providers()->updateDisplayOrder($id, 1)],
            'delete'  => [static fn(self $test, int $id) => $test->providers()->softDelete($id)],
        ];
    }

    /** @param \Closure(self, int): void $change */
    #[DataProvider('changes')]
    public function testAMissingOrDeletedProviderCannotBeChanged(\Closure $change): void
    {
        $this->provider('CBE');
        $id = $this->provider('ECB');
        $this->providers()->softDelete($id);
        $before = $this->providerQueries()->getById($id);

        foreach ([$id, $id + 1000] as $target) {
            try {
                $change($this, $target);
                self::fail('The change was accepted.');
            } catch (ExchangeRatesNotFoundException $e) {
                self::assertSame("ExchangeRates: record with id [{$target}] not found.", $e->getMessage());
            }
        }
        self::assertEquals($before, $this->providerQueries()->getById($id));
    }

    public function testAMissingIdIsNotFound(): void
    {
        $this->expectException(ExchangeRatesNotFoundException::class);
        $this->expectExceptionMessage('record with id [1000] not found');

        $this->providerQueries()->getById(1000);
    }

    /** @return array<string, array{?string, array<string, string|int|bool>, list<string>}> */
    public static function lists(): array
    {
        return [
            'no filter hides the deleted' => [null, [], ['ECB', 'CBE', 'FIXER']],
            'active'                      => [null, ['is_active' => 1], ['ECB', 'FIXER']],
            'inactive'                    => [null, ['is_active' => '0'], ['CBE']],
            'deleted only'                => [null, ['deleted' => 1], ['OLD']],
            'not deleted'                 => [null, ['deleted' => 0], ['ECB', 'CBE', 'FIXER']],
            'exact name'                  => [null, ['name' => 'Egypt bank'], ['CBE']],
            'part of a name'              => [null, ['name' => 'Egypt'], []],
            'exact code'                  => [null, ['code' => 'ECB'], ['ECB']],
            'search in the name'          => [' bank ', [], ['ECB', 'CBE']],
            'search in the code'          => ['fix', [], ['FIXER']],
            'search with a filter'        => ['bank', ['is_active' => 1], ['ECB']],
            'blank search'                => ['  ', [], ['ECB', 'CBE', 'FIXER']],
            'search in the deleted'       => ['old', ['deleted' => 1], ['OLD']],
            'nothing matches'             => ['zzz', [], []],
            'blank filters are ignored'   => [null, ['is_active' => '', 'deleted' => ' ', 'name' => '', 'code' => ' '], ['ECB', 'CBE', 'FIXER']],
            'a flag as a boolean'         => [null, ['is_active' => false], ['CBE']],
            'a code as typed'             => [null, ['code' => ' ecb '], ['ECB']],
        ];
    }

    /** @return array<string, array{string, list<string>}> */
    public static function literalSearches(): array
    {
        return [
            'an underscore'           => ['_', ['MY_FEED']],
            'an underscore in a word' => ['y_f', ['MY_FEED']],
            'a percent sign'          => ['%', ['PERCENT']],
            'a number and a percent'  => ['100%', ['PERCENT']],
            'an exclamation mark'     => ['!', ['BANG']],
            'two exclamation marks'   => ['!!', []],
            'a backslash'             => ['\\', ['SLASH']],
        ];
    }

    /** @param list<string> $expected */
    #[DataProvider('literalSearches')]
    public function testTheSearchTakesEveryCharacterAsText(string $search, array $expected): void
    {
        $this->provider('MY_FEED', 'First');
        $this->provider('MYXFEED', 'Second');
        $this->provider('PERCENT', '100% feed');
        $this->provider('PLAIN', '100 feed');
        $this->provider('BANG', 'Yes! feed');
        $this->provider('SLASH', 'Back\\slash');

        self::assertSame($expected, self::codes($this->providerQueries()->list(1, 10, $search)['data']));
    }

    /** @return array<string, array{string, mixed}> */
    public static function unusableFilters(): array
    {
        return [
            'a flag in words'     => ['is_active', 'true'],
            'a flag out of range' => ['is_active', 2],
            'a deletion in words' => ['deleted', 'yes'],
            'several names'       => ['name', ['Egypt bank']],
            'a code that is float' => ['code', 1.5],
        ];
    }

    #[DataProvider('unusableFilters')]
    public function testTheListRefusesAFilterItCannotUse(string $filter, mixed $value): void
    {
        $this->expectException(ExchangeRatesInvalidArgumentException::class);
        $this->expectExceptionMessage("[{$filter}]");

        $this->providerQueries()->list(1, 10, null, [$filter => $value]);
    }

    /**
     * @param array<string, string|int|bool> $filters
     * @param list<string>                   $expected
     */
    #[DataProvider('lists')]
    public function testListFiltersAndCounts(?string $search, array $filters, array $expected): void
    {
        $this->provider('ECB', 'Europe bank');
        $cbe = $this->provider('CBE', 'Egypt bank');
        $old = $this->provider('OLD', 'Closed feed');
        $this->provider('FIXER', 'Fixer feed');
        $this->providers()->updateStatus($cbe, false);
        $this->providers()->softDelete($old);

        $page = $this->providerQueries()->list(1, 10, $search, $filters);

        self::assertSame($expected, self::codes($page['data']));
        foreach ($page['data'] as $item) {
            self::assertSame($item->code !== 'CBE', $item->isActive);
        }
        self::assertSame(
            ['page' => 1, 'per_page' => 10, 'total' => 4, 'filtered' => count($expected)],
            $page['pagination'],
        );
    }

    public function testListPagesFollowTheDisplayOrder(): void
    {
        $this->provider('A');
        $this->provider('B');
        $this->providers()->updateDisplayOrder($this->provider('C'), 1);

        $first  = $this->providerQueries()->list(1, 2);
        $second = $this->providerQueries()->list(2, 2);
        $third  = $this->providerQueries()->list(3, 2);

        self::assertSame(['C', 'A'], self::codes($first['data']));
        self::assertSame(['B'], self::codes($second['data']));
        self::assertSame([], $third['data']);
        self::assertSame(['page' => 2, 'per_page' => 2, 'total' => 3, 'filtered' => 3], $second['pagination']);
    }

    public function testProvidersInTheSamePlaceAreListedOldestFirst(): void
    {
        foreach (['A', 'B', 'C', 'D'] as $code) {
            $this->provider($code);
        }
        $this->pdo->exec('UPDATE `maa_er_providers` SET `display_order` = 1');

        // Reading this index gives the right order by chance. Without it only the query decides.
        $first = $this->withoutIndex(
            'maa_er_providers',
            'idx_maa_er_providers_display_order',
            fn(): array => self::codes($this->providerQueries()->list(1, 2)['data']),
        );

        self::assertSame(['A', 'B'], $first);
    }

    public function testADatabaseFailureIsNotHidden(): void
    {
        $this->refuse('INSERT', 'maa_er_providers');

        try {
            $this->provider('ECB');
            self::fail('The write was not refused.');
        } catch (PDOException $e) {
            self::assertStringContainsString('refused by the test', $e->getMessage());
        } finally {
            $this->allow();
        }
    }

    public function testAListItemCarriesItsRow(): void
    {
        $id = $this->provider('ECB', 'Europe bank');

        $item     = $this->providerQueries()->list(1, 10)['data'][0];
        $provider = $this->providerQueries()->getById($id);

        self::assertEquals(
            new ProviderListItemDTO($id, 'Europe bank', 'ECB', true, 1, $provider->createdAt),
            $item,
        );
    }

    /** @param \Closure(): int $create */
    private static function assertProviderCodeIsTaken(\Closure $create): void
    {
        try {
            $create();
            self::fail('The code was accepted twice.');
        } catch (ExchangeRatesCodeAlreadyExistsException $e) {
            self::assertSame('ExchangeRates: provider code [ECB] already exists.', $e->getMessage());
        }
    }

    /**
     * @param  list<ProviderListItemDTO> $items
     * @return list<string>
     */
    private static function codes(array $items): array
    {
        return array_map(static fn(ProviderListItemDTO $item): string => $item->code, $items);
    }
}
