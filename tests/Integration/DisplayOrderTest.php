<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Integration;

use Maatify\ExchangeRates\Tests\Integration\Support\MariaDbTestCase;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;

final class DisplayOrderTest extends MariaDbTestCase
{
    /** @return array<string, array{string, int, array<string, int>}> */
    public static function moves(): array
    {
        return [
            'down'                         => ['A', 3, ['B' => 1, 'C' => 2, 'A' => 3, 'D' => 4]],
            'up'                           => ['D', 2, ['A' => 1, 'D' => 2, 'B' => 3, 'C' => 4]],
            'to the end'                   => ['A', 4, ['B' => 1, 'C' => 2, 'D' => 3, 'A' => 4]],
            'past the end means the end'   => ['B', 99, ['A' => 1, 'C' => 2, 'D' => 3, 'B' => 4]],
            'below one means the start'    => ['C', 0, ['C' => 1, 'A' => 2, 'B' => 3, 'D' => 4]],
            'negative means the start'     => ['C', -5, ['C' => 1, 'A' => 2, 'B' => 3, 'D' => 4]],
            'its own place changes nothing' => ['B', 2, ['A' => 1, 'B' => 2, 'C' => 3, 'D' => 4]],
        ];
    }

    /** @param array<string, int> $expected */
    #[DataProvider('moves')]
    public function testAProviderMovesAndTheOthersCloseUp(string $moved, int $position, array $expected): void
    {
        $ids = [];
        foreach (['A', 'B', 'C', 'D'] as $code) {
            $ids[$code] = $this->provider($code);
        }

        $this->providers()->updateDisplayOrder($ids[$moved], $position);

        self::assertSame($expected, $this->providerPositions());
    }

    /** @param array<string, int> $expected */
    #[DataProvider('moves')]
    public function testARateMovesInsideItsProviderOnly(string $moved, int $position, array $expected): void
    {
        $other = $this->provider('OTHER');
        foreach (['A', 'B', 'C', 'D', 'E', 'F'] as $letter) {
            $this->rate($other, str_repeat($letter, 3), 'EGP', '1');
        }
        $provider = $this->provider('ECB');
        $ids      = [];
        foreach (['A', 'B', 'C', 'D'] as $letter) {
            $ids[$letter] = $this->rate($provider, str_repeat($letter, 3), 'EGP', '1');
        }

        $this->rates()->updateDisplayOrder($ids[$moved], $position);

        self::assertSame($expected, $this->ratePositions($provider));
        self::assertSame(['A' => 1, 'B' => 2, 'C' => 3, 'D' => 4, 'E' => 5, 'F' => 6], $this->ratePositions($other));
    }

    public function testTheRepositorySaysWhetherTheRowMoved(): void
    {
        $provider = $this->provider('ECB');
        $id       = $this->rate($provider, 'AAA', 'EGP', '1');
        $this->rate($provider, 'BBB', 'EGP', '1');

        self::assertTrue($this->rateRepository()->updateDisplayOrder($id, 2));
        self::assertFalse($this->rateRepository()->updateDisplayOrder($id, 2));

        $this->provider('FED');
        self::assertTrue($this->providerRepository()->updateDisplayOrder($provider, 2));
        self::assertFalse($this->providerRepository()->updateDisplayOrder($provider, 2));
    }

    public function testADeletedRowLeavesItsPlaceEmptyAndIsNotCounted(): void
    {
        $provider = $this->provider('ECB');
        $this->rate($provider, 'AAA', 'EGP', '1');
        $middle = $this->rate($provider, 'BBB', 'EGP', '1');
        $this->rate($provider, 'CCC', 'EGP', '1');
        $last = $this->rate($provider, 'DDD', 'EGP', '1');

        $this->rates()->softDelete($middle);
        $this->rates()->softDelete($last);
        self::assertSame(['A' => 1, 'C' => 3], $this->ratePositions($provider));

        $new = $this->rate($provider, 'EEE', 'EGP', '1');
        self::assertSame(['A' => 1, 'C' => 3, 'E' => 4], $this->ratePositions($provider));

        $this->rates()->updateDisplayOrder($new, 1);
        self::assertSame(['E' => 1, 'A' => 2, 'C' => 4], $this->ratePositions($provider));
        self::assertSame(2, $this->rateQueries()->getById($middle)->displayOrder);
    }

    public function testADeletedProviderIsNotCountedEither(): void
    {
        $this->provider('A');
        $middle = $this->provider('B');
        $this->provider('C');
        $last = $this->provider('D');

        $this->providers()->softDelete($middle);
        $this->providers()->softDelete($last);
        $new = $this->provider('E');
        self::assertSame(['A' => 1, 'C' => 3, 'E' => 4], $this->providerPositions());

        $this->providers()->softDelete($new);
        $this->providers()->updateDisplayOrder($this->providerQueries()->getByCode('A')->id, 99);
        self::assertSame(['C' => 2, 'A' => 3], $this->providerPositions());
    }

    public function testMovingOneOfTwoRowsInTheSamePlaceLeavesTheOtherThere(): void
    {
        foreach (['A', 'B', 'C', 'D'] as $code) {
            $this->provider($code);
        }
        $this->pdo->exec("UPDATE `maa_er_providers` SET `display_order` = 3 WHERE `code` = 'D'");

        $this->providers()->updateDisplayOrder($this->providerQueries()->getByCode('C')->id, 1);

        self::assertSame(['C' => 1, 'A' => 2, 'B' => 3, 'D' => 3], $this->providerPositions());
    }

    public function testAMoveThatFailsHalfWayChangesNothing(): void
    {
        $this->provider('A');
        $this->provider('B');
        $last = $this->provider('C');
        $this->refuse('UPDATE', 'maa_er_providers', "NEW.`code` = 'C'");

        try {
            $this->providers()->updateDisplayOrder($last, 1);
            self::fail('The move was not refused.');
        } catch (PDOException $e) {
            self::assertStringContainsString('refused by the test', $e->getMessage());
        } finally {
            $this->allow();
        }
        self::assertSame(['A' => 1, 'B' => 2, 'C' => 3], $this->providerPositions());
    }

    /** @return array<string, int> */
    private function providerPositions(): array
    {
        $positions = [];
        foreach ($this->providerQueries()->list(1, 100)['data'] as $item) {
            $positions[$item->code] = $item->displayOrder;
        }

        return $positions;
    }

    /** @return array<string, int> first letter of the base currency => position */
    private function ratePositions(int $providerId): array
    {
        $positions = [];
        foreach ($this->rateQueries()->list(1, 100, null, ['provider_id' => $providerId])['data'] as $item) {
            $positions[$item->baseCurrencyCode[0]] = $item->displayOrder;
        }

        return $positions;
    }
}
