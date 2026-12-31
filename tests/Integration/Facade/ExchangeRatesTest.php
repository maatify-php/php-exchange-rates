<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Integration\Facade;

use DateTimeImmutable;
use DateTimeZone;
use Maatify\ExchangeRates\Exception\ExchangeRatesConflictException;
use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;
use Maatify\ExchangeRates\Exception\ExchangeRatesNotFoundException;
use Maatify\ExchangeRates\Facade\ExchangeRates;
use Maatify\ExchangeRates\Rate\Management\Command\UpdateRateCommand;
use Maatify\ExchangeRates\Tests\Integration\Support\ForeignDriverPdo;
use Maatify\ExchangeRates\Tests\Integration\Support\InterruptedPdo;
use Maatify\ExchangeRates\Tests\Integration\Support\MariaDbTestCase;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use RoundingMode;

/** The reading facade: the current rate, the rate at a moment and a conversion (ER-DEC-007, ER-DEC-008). */
final class ExchangeRatesTest extends MariaDbTestCase
{
    public function testTheFirstWorkingProviderInTheOrderGivesTheRate(): void
    {
        $ecb   = $this->provider('ECB');
        $feed  = $this->provider('FEED');
        $first = $this->rate($ecb, 'USD', 'EGP', '48');
        $this->rate($feed, 'USD', 'EGP', '47');

        self::assertSame('48.0000000000', $this->read()->currentRate('USD', 'EGP'));
        self::assertSame('47.0000000000', $this->read()->currentRate(' usd ', 'egp', ' feed '));

        $this->rates()->updateStatus($first, false);
        self::assertSame('47.0000000000', $this->read()->currentRate('USD', 'EGP'));
        self::assertNull($this->read()->currentRate('USD', 'EGP', 'ECB'));

        $this->providers()->softDelete($feed);
        self::assertNull($this->read()->currentRate('USD', 'EGP'));
        self::assertNull($this->read()->currentRate('USD', 'EGP', 'FEED'));
        self::assertNull($this->read()->currentRate('EGP', 'USD'));
    }

    public function testAProviderThatDoesNotExistIsNotTakenForOneWithoutARate(): void
    {
        $this->expectException(ExchangeRatesNotFoundException::class);
        $this->expectExceptionMessage('ExchangeRates: provider [NOPE] does not exist. Add it with ExchangeRatesManager::addProvider() first.');

        $this->read()->currentRate('USD', 'EGP', 'nope');
    }

    public function testAConversionIsExactAndThenRounded(): void
    {
        $this->rate($this->provider('ECB'), 'USD', 'EGP', '48.756');

        // 10.10 x 48.756 = 492.4356
        self::assertSame('492.44', $this->read()->convert('10.10', 'USD', 'EGP'));
        self::assertSame('492.43', $this->read()->convert('10.10', 'USD', 'EGP', null, 2, RoundingMode::TowardsZero));
        self::assertSame('492.435600', $this->read()->convert('10.10', 'USD', 'EGP', null, 6));
        self::assertSame('492', $this->read()->convert('10.10', 'usd', 'egp', 'ecb', 0));
        // The last decimal of a long amount takes part before the rounding: 0.005000025312 and 0.004999976556.
        self::assertSame('0.01', $this->read()->convert('0.000102552', 'USD', 'EGP'));
        self::assertSame('0.00', $this->read()->convert('0.000102551', 'USD', 'EGP'));
    }

    /**
     * With two reads of the rates, one added between them would be reported as disabled. So a conversion, refused
     * or not, reads them in one statement.
     */
    public function testAConversionReadsTheRatesOnce(): void
    {
        $connection = $this->newConnection([], InterruptedPdo::class);
        $read       = ExchangeRates::fromPdo($connection, $this->clock);
        $refused    = fn() => $read->convert('1', 'USD', 'EGP');

        foreach ([
            'no rate'       => static function (): void {},
            'a disabled one' => function (): void {
                $this->rates()->updateStatus($this->rate($this->provider('ECB'), 'USD', 'EGP', '48'), false);
            },
        ] as $case => $arrange) {
            $arrange();
            $connection->prepared = [];
            $this->refusalOf($refused, $case === 'no rate' ? ExchangeRatesNotFoundException::class : ExchangeRatesConflictException::class);
            self::assertCount(1, preg_grep('/maa_er_rates/', $connection->prepared) ?: [], $case);
        }
    }

    public function testACurrencyIntoItselfNeedsNoRate(): void
    {
        self::assertSame('10.01', $this->read()->convert('10.005', 'USD', 'usd'));
        self::assertSame('10.00', $this->read()->convert('10.005', 'EGP', 'EGP', null, 2, RoundingMode::HalfEven));
    }

    public function testAConversionWithoutARateSaysWhy(): void
    {
        $rate = $this->rate($this->provider('ECB'), 'USD', 'EGP', '48');

        self::assertSame('ExchangeRates: there is no rate from USD to GBP.', $this->refusalOf(fn() => $this->read()->convert('1', 'USD', 'GBP')));
        // The other direction is not computed.
        self::assertSame('ExchangeRates: there is no rate from EGP to USD.', $this->refusalOf(fn() => $this->read()->convert('1', 'EGP', 'USD')));

        // A disabled rate is there, so it is not "not found" (ER-DEC-003).
        $this->rates()->updateStatus($rate, false);
        self::assertSame(
            'ExchangeRates: a rate from USD to EGP exists, but it or its provider is disabled.',
            $this->refusalOf(fn() => $this->read()->convert('1', 'USD', 'EGP'), ExchangeRatesConflictException::class),
        );
        $this->rates()->updateStatus($rate, true);
        $this->rates()->softDelete($rate);
        self::assertSame('ExchangeRates: there is no rate from USD to EGP.', $this->refusalOf(fn() => $this->read()->convert('1', 'USD', 'EGP')));
    }

    /** @return array<string, array{\Closure(ExchangeRates): mixed}> */
    public static function badInput(): array
    {
        return [
            'negative amount'       => [static fn(ExchangeRates $read) => $read->convert('-1', 'USD', 'EGP')],
            'amount that is no number' => [static fn(ExchangeRates $read) => $read->convert('1,5', 'USD', 'EGP')],
            'scale below zero'      => [static fn(ExchangeRates $read) => $read->convert('1', 'USD', 'EGP', null, -1)],
            'scale above the limit' => [static fn(ExchangeRates $read) => $read->convert('1', 'USD', 'EGP', null, 1001)],
            'short currency'        => [static fn(ExchangeRates $read) => $read->currentRate('US', 'EGP')],
            'long currency'         => [static fn(ExchangeRates $read) => $read->convert('1', 'USD', 'EGPP')],
            'no currency'           => [static fn(ExchangeRates $read) => $read->rateAt('', 'EGP', new DateTimeImmutable('2026-01-01'))],
            'blank provider'        => [static fn(ExchangeRates $read) => $read->currentRate('USD', 'EGP', ' ')],
        ];
    }

    /** @param \Closure(ExchangeRates): mixed $call */
    #[DataProvider('badInput')]
    public function testBadInputIsRefused(\Closure $call): void
    {
        $this->expectException(ExchangeRatesInvalidArgumentException::class);

        $call($this->read());
    }

    public function testTheRateAtAMomentIsOfTheFirstWorkingProviderThatHadOne(): void
    {
        $ecb   = $this->provider('ECB');
        $feed  = $this->provider('FEED');
        $first = $this->rate($ecb, 'USD', 'EGP', '48', '2026-03-01 00:00:00');
        $this->rates()->updateRate(new UpdateRateCommand($first, '49', '2026-03-05 00:00:00'));
        $this->rate($feed, 'USD', 'EGP', '47', '2026-02-01 00:00:00');

        self::assertSame('48.0000000000', $this->read()->rateAt('USD', 'EGP', $this->utc('2026-03-04 23:59:59')));
        self::assertSame('49.0000000000', $this->read()->rateAt('usd', 'egp', $this->utc('2026-03-05 00:00:00')));
        // The same moment, written in another zone.
        self::assertSame('49.0000000000', $this->read()->rateAt('USD', 'EGP', new DateTimeImmutable('2026-03-05 02:00:00', new DateTimeZone('+02:00'))));
        self::assertSame('48.0000000000', $this->read()->rateAt('USD', 'EGP', new DateTimeImmutable('2026-03-05 01:00:00', new DateTimeZone('+02:00'))));
        // ECB had no rate yet.
        self::assertSame('47.0000000000', $this->read()->rateAt('USD', 'EGP', $this->utc('2026-02-15 00:00:00')));
        self::assertNull($this->read()->rateAt('USD', 'EGP', $this->utc('2026-02-15 00:00:00'), 'ECB'));
        self::assertNull($this->read()->rateAt('USD', 'EGP', $this->utc('2026-01-01 00:00:00')));

        $this->rates()->updateStatus($first, false);
        self::assertSame('47.0000000000', $this->read()->rateAt('USD', 'EGP', $this->utc('2026-03-06 00:00:00')));
    }

    public function testAConnectionThatIsNotMySqlOrDoesNotThrowIsRefused(): void
    {
        $silent = $this->newConnection();
        $silent->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
        self::assertSame(
            'ExchangeRates: the connection must throw its errors. Set PDO::ATTR_ERRMODE to PDO::ERRMODE_EXCEPTION.',
            $this->refusalOf(static fn() => ExchangeRates::fromPdo($silent), ExchangeRatesInvalidArgumentException::class),
        );

        $foreign = $this->newConnection([], ForeignDriverPdo::class);
        self::assertSame(
            'ExchangeRates: the connection must be to MySQL or MariaDB through pdo_mysql, not [sqlite].',
            $this->refusalOf(static fn() => ExchangeRates::fromPdo($foreign), ExchangeRatesInvalidArgumentException::class),
        );
    }

    private function read(): ExchangeRates
    {
        return ExchangeRates::fromPdo($this->pdo, $this->clock);
    }

    private function utc(string $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment, new DateTimeZone('UTC'));
    }

    /**
     * @param \Closure(): mixed        $call
     * @param class-string<\Throwable> $class
     */
    private function refusalOf(\Closure $call, string $class = ExchangeRatesNotFoundException::class): string
    {
        try {
            $call();
        } catch (\Throwable $e) {
            self::assertInstanceOf($class, $e);

            return $e->getMessage();
        }
        self::fail('The call was accepted.');
    }
}
