<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Unit\Command;

use Maatify\ExchangeRates\Rate\Management\Command\CreateRateCommand;
use Maatify\ExchangeRates\Rate\Management\Command\UpdateRateCommand;
use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RateCommandsTest extends TestCase
{
    public function testCreateTrimsAndUppercasesTheCurrencyCodesAndKeepsTheRateText(): void
    {
        $command = new CreateRateCommand(7, ' usd', "Egp\n", '48.7500', '2024-06-15 12:00:00');

        self::assertSame(7, $command->providerId);
        self::assertSame('USD', $command->baseCurrencyCode);
        self::assertSame('EGP', $command->targetCurrencyCode);
        self::assertSame('48.7500', $command->rate);
        self::assertSame('2024-06-15 12:00:00', $command->recordedAt);
    }

    public function testTheMomentIsOptional(): void
    {
        self::assertNull((new CreateRateCommand(1, 'USD', 'EGP', '1'))->recordedAt);
        self::assertNull((new UpdateRateCommand(1, '1'))->recordedAt);
    }

    /** @return array<string, array{int, string, string, string}> */
    public static function refusedPairs(): array
    {
        return [
            'zero provider'       => [0, 'USD', 'EGP', 'field [provider_id] must be a positive integer'],
            'negative provider'   => [-3, 'USD', 'EGP', 'field [provider_id] must be a positive integer'],
            'empty base'          => [1, '', 'EGP', '[base_currency_code] must be a valid ISO 4217 code (3 uppercase A-Z letters). Got []'],
            'short base'          => [1, 'US', 'EGP', '[base_currency_code] must be a valid ISO 4217 code'],
            'long base'           => [1, 'USDT', 'EGP', '[base_currency_code] must be a valid ISO 4217 code'],
            'digit in the base'   => [1, 'US1', 'EGP', '[base_currency_code] must be a valid ISO 4217 code'],
            'non latin base'      => [1, 'دول', 'EGP', '[base_currency_code] must be a valid ISO 4217 code'],
            'short target'        => [1, 'USD', 'EG', '[target_currency_code] must be a valid ISO 4217 code'],
            'long target'         => [1, 'USD', 'EGPP', '[target_currency_code] must be a valid ISO 4217 code'],
            'same currency'       => [1, 'USD', 'USD', 'base_currency_code and target_currency_code must be different'],
            'same after trimming' => [1, 'USD', ' usd ', 'base_currency_code and target_currency_code must be different'],
        ];
    }

    #[DataProvider('refusedPairs')]
    public function testCreateRefusesAPair(int $providerId, string $base, string $target, string $message): void
    {
        $this->expectException(ExchangeRatesInvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        new CreateRateCommand($providerId, $base, $target, '1');
    }

    public function testUpdateRefusesAnIdBelowOne(): void
    {
        $this->expectException(ExchangeRatesInvalidArgumentException::class);
        $this->expectExceptionMessage('field [id] must be a positive integer');

        new UpdateRateCommand(0, '1');
    }

    /** @return array<string, array{string}> */
    public static function acceptedRates(): array
    {
        return [
            'whole number'       => ['48'],
            'leading zeros'      => ['0048.5'],
            'ten decimal places' => ['0.0000000001'],
            'largest value'      => ['99999999999999.9999999999'],
            'zeros before a value that fits' => ['000000000000000048'],
        ];
    }

    #[DataProvider('acceptedRates')]
    public function testBothCommandsAcceptTheRate(string $rate): void
    {
        self::assertSame($rate, (new CreateRateCommand(1, 'USD', 'EGP', $rate))->rate);
        self::assertSame($rate, (new UpdateRateCommand(1, $rate))->rate);
    }

    /** @return array<string, array{string, string}> */
    public static function refusedRates(): array
    {
        return [
            'empty'                 => ['', 'invalid decimal for [rate]: []'],
            'text'                  => ['abc', 'invalid decimal for [rate]: [abc]'],
            'negative'              => ['-1', 'invalid decimal for [rate]: [-1]'],
            'plus sign'             => ['+1', 'invalid decimal for [rate]: [+1]'],
            'exponent'              => ['1e3', 'invalid decimal for [rate]: [1e3]'],
            'comma'                 => ['1,5', 'invalid decimal for [rate]: [1,5]'],
            'space'                 => [' 1', 'invalid decimal for [rate]: [ 1]'],
            'no digits after point' => ['1.', 'invalid decimal for [rate]: [1.]'],
            'no digits before'      => ['.5', 'invalid decimal for [rate]: [.5]'],
            'eleven decimals'       => ['1.00000000001', 'invalid decimal for [rate]: [1.00000000001]'],
            'line break after it'   => ["1\n", "invalid decimal for [rate]: [1\n]"],
            'too large'             => ['100000000000000', 'rate must be less than 100000000000000. Got [100000000000000]'],
            'zero'                  => ['0', 'rate must be greater than zero. Got [0]'],
            'zero with decimals'    => ['0.0000000000', 'rate must be greater than zero. Got [0.0000000000]'],
        ];
    }

    #[DataProvider('refusedRates')]
    public function testCreateRefusesTheRate(string $rate, string $message): void
    {
        $this->expectException(ExchangeRatesInvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        new CreateRateCommand(1, 'USD', 'EGP', $rate);
    }

    #[DataProvider('refusedRates')]
    public function testUpdateRefusesTheRate(string $rate, string $message): void
    {
        $this->expectException(ExchangeRatesInvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        new UpdateRateCommand(1, $rate);
    }

    /** @return array<string, array{string}> */
    public static function refusedMoments(): array
    {
        return [
            'empty'                    => [''],
            'date only'                => ['2024-06-15'],
            'no seconds'               => ['2024-06-15 12:00'],
            'ISO separator'            => ['2024-06-15T12:00:00'],
            'day that does not exist'  => ['2024-02-30 12:00:00'],
            'hour that does not exist' => ['2024-06-15 25:00:00'],
            'relative'                 => ['now'],
            'text'                     => ['not a date'],
            'hour 24'                  => ['2024-06-15 24:00:00'],
            'second 60'                => ['2024-06-15 12:00:60'],
            'line break after it'      => ["2024-06-15 12:00:00\n"],
            'before year zero'         => ['-0001-01-01 00:00:00'],
            'year zero'                => ['0000-01-01 00:00:00'],
            'five digit year'          => ['10000-01-01 00:00:00'],
        ];
    }

    /** @return array<string, array{string}> */
    public static function acceptedMoments(): array
    {
        return [
            'leap day'                        => ['2024-02-29 23:59:59'],
            'last moment of the column'       => ['9999-12-31 23:59:59'],
            'hour that New York skipped'      => ['2024-03-10 02:30:00'],
        ];
    }

    /** A moment is a wall clock reading. The time zone of PHP does not decide whether it exists. */
    #[DataProvider('acceptedMoments')]
    public function testBothCommandsAcceptTheMomentInAnyPhpTimeZone(string $moment): void
    {
        $timeZone = date_default_timezone_get();
        date_default_timezone_set('America/New_York');

        try {
            self::assertSame($moment, (new CreateRateCommand(1, 'USD', 'EGP', '1', $moment))->recordedAt);
            self::assertSame($moment, (new UpdateRateCommand(1, '1', $moment))->recordedAt);
        } finally {
            date_default_timezone_set($timeZone);
        }
    }

    #[DataProvider('refusedMoments')]
    public function testCreateRefusesTheMoment(string $moment): void
    {
        $this->expectException(ExchangeRatesInvalidArgumentException::class);
        $this->expectExceptionMessage('[recorded_at] must be a valid datetime string (Y-m-d H:i:s). Got [' . $moment . ']');

        new CreateRateCommand(1, 'USD', 'EGP', '1', $moment);
    }

    #[DataProvider('refusedMoments')]
    public function testUpdateRefusesTheMoment(string $moment): void
    {
        $this->expectException(ExchangeRatesInvalidArgumentException::class);
        $this->expectExceptionMessage('[recorded_at] must be a valid datetime string (Y-m-d H:i:s). Got [' . $moment . ']');

        new UpdateRateCommand(1, '1', $moment);
    }
}
