<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Unit\Service;

use Maatify\ExchangeRates\Exception\ExchangeRatesNotFoundException;
use Maatify\ExchangeRates\Rate\Management\Command\UpdateRateCommand;
use Maatify\ExchangeRates\Rate\Management\Repository\RateCommandRepositoryInterface;
use Maatify\ExchangeRates\Rate\Management\Service\RateCommandService;
use Maatify\ExchangeRates\Tests\Support\FixedClock;
use PHPUnit\Framework\TestCase;

final class RateCommandServiceTest extends TestCase
{
    public function testARateTheRepositoryDidNotFindIsReportedAsNotFound(): void
    {
        $commands = $this->createMock(RateCommandRepositoryInterface::class);
        $commands->expects(self::once())->method('updateRate')->willReturn(null);

        $this->expectException(ExchangeRatesNotFoundException::class);
        $this->expectExceptionMessage('record with id [9] not found');

        (new RateCommandService($commands, new FixedClock('2026-03-10 12:00:00')))->updateRate(new UpdateRateCommand(9, '2'));
    }
}
