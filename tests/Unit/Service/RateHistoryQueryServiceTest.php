<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Unit\Service;

use Maatify\ExchangeRates\RateHistory\Management\Repository\RateHistoryQueryRepositoryInterface;
use Maatify\ExchangeRates\RateHistory\Management\Service\RateHistoryQueryService;
use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RateHistoryQueryServiceTest extends TestCase
{
    private const PAGE = ['data' => [], 'pagination' => ['page' => 1, 'per_page' => 1, 'total' => 0, 'filtered' => 0]];

    public function testDefaultPageSizes(): void
    {
        $repository = $this->createMock(RateHistoryQueryRepositoryInterface::class);
        $repository->expects(self::once())->method('listByRateId')->with(9, 1, 20)->willReturn(self::PAGE);
        $repository->expects(self::once())->method('listByPair')->with('USD', 'EGP', 1, 30, null)->willReturn(self::PAGE);
        $service = new RateHistoryQueryService($repository);

        self::assertSame(self::PAGE, $service->listByRateId(9));
        self::assertSame(self::PAGE, $service->listByPair('USD', 'EGP'));
    }

    public function testAValidMomentReachesTheRepository(): void
    {
        $repository = $this->createMock(RateHistoryQueryRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('findRateAt')
            ->with('USD', 'EGP', '2024-06-15 12:00:00', 7)
            ->willReturn('48.7500000000');

        self::assertSame(
            '48.7500000000',
            (new RateHistoryQueryService($repository))->findRateAt('USD', 'EGP', '2024-06-15 12:00:00', 7),
        );
    }

    public function testAMomentInAnHourThatThePhpTimeZoneSkipsReachesTheRepository(): void
    {
        $repository = $this->createMock(RateHistoryQueryRepositoryInterface::class);
        $repository->expects(self::once())->method('findRateAt')->with('USD', 'EGP', '2024-03-10 02:30:00', null)->willReturn(null);
        $timeZone = date_default_timezone_get();
        date_default_timezone_set('America/New_York');

        try {
            self::assertNull((new RateHistoryQueryService($repository))->findRateAt('USD', 'EGP', '2024-03-10 02:30:00'));
        } finally {
            date_default_timezone_set($timeZone);
        }
    }

    /** @return array<string, array{string}> */
    public static function refusedMoments(): array
    {
        return [
            'empty'                   => [''],
            'date only'               => ['2024-06-15'],
            'day that does not exist' => ['2024-02-30 12:00:00'],
            'text'                    => ['not a date'],
            'line break after it'     => ["2024-06-15 12:00:00\n"],
            'before year zero'        => ['-0001-01-01 00:00:00'],
        ];
    }

    #[DataProvider('refusedMoments')]
    public function testARefusedMomentNeverReachesTheRepository(string $moment): void
    {
        $repository = $this->createMock(RateHistoryQueryRepositoryInterface::class);
        $repository->expects(self::never())->method('findRateAt');

        $this->expectException(ExchangeRatesInvalidArgumentException::class);
        $this->expectExceptionMessage('[at_datetime] must be a valid datetime string (Y-m-d H:i:s). Got [' . $moment . ']');

        (new RateHistoryQueryService($repository))->findRateAt('USD', 'EGP', $moment);
    }
}
