<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Unit\Service;

use Maatify\ExchangeRates\Rate\Consumer\Repository\ConsumerRateQueryRepositoryInterface;
use Maatify\ExchangeRates\Rate\Consumer\Service\ConsumerRateQueryService;
use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConsumerRateQueryServiceTest extends TestCase
{
    /** @return array<string, array{string, string, int, string}> */
    public static function conversions(): array
    {
        return [
            'two decimals'                  => ['100.00', '48.7500000000', 2, '4875.00'],
            'no decimals'                   => ['3', '48.7500000000', 0, '146'],
            'scale above the exact result'  => ['1', '48.7500000000', 12, '48.750000000000'],
            'more digits than a float has'  => ['12345678901234567890.12', '3.0000000001', 12, '37037036704938271560.483456789012'],
            'more than ten decimals'        => ['0.000000000001', '48.7500000000', 14, '0.00000000004875'],
            'zero amount'                   => ['0', '48.7500000000', 2, '0.00'],
            // The result is cut, never rounded: 1.999 becomes 1.99.
            'cut, not rounded'              => ['1.999', '1.0000000000', 2, '1.99'],
            'smaller than the scale'        => ['0.01', '0.0100000000', 2, '0.00'],
        ];
    }

    #[DataProvider('conversions')]
    public function testConvertMultipliesByTheRate(string $amount, string $rate, int $scale, string $expected): void
    {
        self::assertSame($expected, $this->serviceWith($rate)->convert($amount, 'USD', 'EGP', null, $scale));
    }

    public function testConvertUsesTwoDecimalsByDefault(): void
    {
        self::assertSame('48.75', $this->serviceWith('48.7500000000')->convert('1', 'USD', 'EGP'));
    }

    public function testTheLargestScaleIsAccepted(): void
    {
        self::assertSame('48.75' . str_repeat('0', 998), $this->serviceWith('48.7500000000')->convert('1', 'USD', 'EGP', null, 1000));
    }

    public function testConvertReturnsNullWithoutARate(): void
    {
        self::assertNull($this->serviceWith(null)->convert('1', 'USD', 'EGP'));
    }

    /** @return array<string, array{string, int, string}> */
    public static function refusals(): array
    {
        return [
            'negative scale'  => ['1', -1, '[scale] must be between 0 and 1000. Got [-1]'],
            'huge scale'      => ['1', 1001, '[scale] must be between 0 and 1000. Got [1001]'],
            'line break'      => ["1\n", 2, "invalid decimal for [amount]: [1\n]"],
            'empty amount'    => ['', 2, 'invalid decimal for [amount]: []'],
            'negative amount' => ['-1', 2, 'invalid decimal for [amount]: [-1]'],
            'exponent'        => ['1e3', 2, 'invalid decimal for [amount]: [1e3]'],
            'open point'      => ['1.', 2, 'invalid decimal for [amount]: [1.]'],
            'comma'           => ['1,000', 2, 'invalid decimal for [amount]: [1,000]'],
        ];
    }

    #[DataProvider('refusals')]
    public function testConvertRefusesBadInputWithoutReadingARate(string $amount, int $scale, string $message): void
    {
        $repository = $this->createMock(ConsumerRateQueryRepositoryInterface::class);
        $repository->expects(self::never())->method('findCurrentRate');

        $this->expectException(ExchangeRatesInvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        (new ConsumerRateQueryService($repository))->convert($amount, 'USD', 'EGP', null, $scale);
    }

    public function testTheChosenProviderReachesTheRepository(): void
    {
        $repository = $this->createMock(ConsumerRateQueryRepositoryInterface::class);
        $repository->expects(self::exactly(2))
            ->method('findCurrentRate')
            ->with('USD', 'EGP', 7)
            ->willReturn('2.0000000000');
        $service = new ConsumerRateQueryService($repository);

        self::assertSame('2.0000000000', $service->currentRate('USD', 'EGP', 7));
        self::assertSame('4.00', $service->convert('2', 'USD', 'EGP', 7));
    }

    private function serviceWith(?string $rate): ConsumerRateQueryService
    {
        $repository = $this->createStub(ConsumerRateQueryRepositoryInterface::class);
        $repository->method('findCurrentRate')->willReturn($rate);

        return new ConsumerRateQueryService($repository);
    }
}
