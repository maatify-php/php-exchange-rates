<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Integration;

use Maatify\ExchangeRates\Enum\RateUpdateResultEnum;
use Maatify\ExchangeRates\Exception\ExchangeRatesConflictException;
use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;
use Maatify\ExchangeRates\Rate\Management\Command\UpdateRateCommand;
use Maatify\ExchangeRates\Tests\Integration\Support\MariaDbTestCase;

/**
 * Which value is the current rate (ER-DEC-005). The history is ordered by the moment, and the current rate
 * is the value of the latest one, so a value that arrives late never replaces a newer one.
 */
final class RateRulesTest extends MariaDbTestCase
{
    private const FIRST = '2026-03-01 00:00:00';
    private const SECOND = '2026-03-02 00:00:00';
    private const THIRD = '2026-03-03 00:00:00';

    public function testAnOlderValueSentLateIsOnlyRecorded(): void
    {
        $rate = $this->rate($this->provider('ECB'), 'USD', 'EGP', '48', self::FIRST);
        $this->update($rate, '50', self::THIRD);

        $result = $this->update($rate, '49', self::SECOND);

        self::assertSame('50.0000000000', $this->current());
        self::assertSame('50.0000000000', $this->history()->findRateAt('USD', 'EGP', self::NOW));
        self::assertSame('49.0000000000', $this->history()->findRateAt('USD', 'EGP', self::SECOND));
        self::assertSame(RateUpdateResultEnum::HistoryOnly, $result);
    }

    public function testANewerValueBecomesCurrent(): void
    {
        $rate = $this->rate($this->provider('ECB'), 'USD', 'EGP', '48', self::FIRST);

        $result = $this->update($rate, '49', self::SECOND);

        self::assertSame('49.0000000000', $this->current());
        self::assertSame([['48.0000000000', self::FIRST], ['49.0000000000', self::SECOND]], $this->historyOf($rate));
        self::assertSame(RateUpdateResultEnum::CurrentChanged, $result);
    }

    /** Another server, or a clock that was set back, wrote a moment that is later than the time here. */
    public function testAValueWithoutAMomentBecomesCurrentAndIsNeverRecordedBeforeTheLatestOne(): void
    {
        $rate = $this->rate($this->provider('ECB'), 'USD', 'EGP', '48');
        $this->clock->moveTo('2026-03-10 11:55:00');

        $result = $this->update($rate, '49');

        self::assertSame('49.0000000000', $this->current());
        self::assertSame([['48.0000000000', self::NOW], ['49.0000000000', self::NOW]], $this->historyOf($rate));
        self::assertSame(RateUpdateResultEnum::CurrentChanged, $result);
    }

    public function testTheCurrentValueAtALaterMomentIsAConfirmationThatALateValueCannotPass(): void
    {
        $rate = $this->rate($this->provider('ECB'), 'USD', 'EGP', '48', self::FIRST);

        $confirmed = $this->update($rate, '48', self::THIRD);
        $late      = $this->update($rate, '49', self::SECOND);

        self::assertSame('48.0000000000', $this->current());
        self::assertSame(
            [['48.0000000000', self::FIRST], ['48.0000000000', self::THIRD], ['49.0000000000', self::SECOND]],
            $this->historyOf($rate),
        );
        self::assertSame([RateUpdateResultEnum::CurrentConfirmed, RateUpdateResultEnum::HistoryOnly], [$confirmed, $late]);
    }

    /** A script that runs again must not grow the history. */
    public function testAValueThatIsAlreadyRecordedAtItsMomentWritesNothing(): void
    {
        $rate = $this->rate($this->provider('ECB'), 'USD', 'EGP', '48', self::FIRST);
        $this->update($rate, '50', self::THIRD);
        $before = $this->historyOf($rate);

        $results = [
            $this->update($rate, '48', self::FIRST),
            $this->update($rate, '50.0', self::THIRD),
            $this->update($rate, '48.00', self::FIRST),
        ];

        self::assertSame($before, $this->historyOf($rate));
        self::assertSame('50.0000000000', $this->current());
        self::assertSame(
            [RateUpdateResultEnum::HistoryOnly, RateUpdateResultEnum::CurrentConfirmed, RateUpdateResultEnum::HistoryOnly],
            $results,
        );
    }

    /** The current value without a moment says nothing new, as before. */
    public function testTheCurrentValueWithoutAMomentIsAConflict(): void
    {
        $rate = $this->rate($this->provider('ECB'), 'USD', 'EGP', '48', self::FIRST);

        try {
            $this->update($rate, '48');
            self::fail('The same value was accepted.');
        } catch (ExchangeRatesConflictException $e) {
            self::assertSame("ExchangeRates: rate_id [{$rate}] already has the submitted value. No change recorded.", $e->getMessage());
        }
        self::assertSame([['48.0000000000', self::FIRST]], $this->historyOf($rate));
    }

    public function testAValueThatGoesBackInTheSameSecondBecomesCurrent(): void
    {
        $rate = $this->rate($this->provider('ECB'), 'USD', 'EGP', '48', self::FIRST);
        $this->update($rate, '49', self::FIRST);

        $result = $this->update($rate, '48', self::FIRST);

        self::assertSame('48.0000000000', $this->current());
        self::assertSame('48.0000000000', $this->history()->findRateAt('USD', 'EGP', self::FIRST));
        self::assertCount(3, $this->historyOf($rate));
        self::assertSame(RateUpdateResultEnum::CurrentChanged, $result);
    }

    public function testTheLastWrittenIsTheRateOfItsSecond(): void
    {
        $provider = $this->provider('ECB');
        $rate     = $this->rate($provider, 'USD', 'EGP', '48', self::FIRST);
        $this->update($rate, '49', self::FIRST);

        self::assertSame('49.0000000000', $this->history()->findRateAt('USD', 'EGP', self::FIRST));
        self::assertSame('49.0000000000', $this->history()->findRateAt('USD', 'EGP', self::NOW, $provider));
    }

    /** A difference in the last decimal of a large value must not be rounded away. */
    public function testValuesAreComparedToTheirLastDecimal(): void
    {
        $rate = $this->rate($this->provider('ECB'), 'USD', 'EGP', '99999999999999.0000000001', self::FIRST);
        $this->update($rate, '1', self::THIRD);

        $this->update($rate, '99999999999999.0000000002', self::FIRST);

        self::assertCount(3, $this->historyOf($rate));
    }

    public function testAMomentAfterTheTimeOfTheClockIsRefused(): void
    {
        $provider = $this->provider('ECB');
        $rate     = $this->rate($provider, 'USD', 'EGP', '48', self::FIRST);
        $later    = '2026-03-10 12:00:01';

        foreach ([
            fn(): mixed => $this->rate($provider, 'EUR', 'EGP', '52', $later),
            fn(): mixed => $this->update($rate, '49', $later),
        ] as $write) {
            try {
                $write();
                self::fail('A moment after now was accepted.');
            } catch (ExchangeRatesInvalidArgumentException $e) {
                self::assertSame("ExchangeRates: [recorded_at] must not be in the future. Got [{$later}].", $e->getMessage());
            }
        }
        self::assertSame(1, $this->countRows('maa_er_rates'));
        self::assertSame([['48.0000000000', self::FIRST]], $this->historyOf($rate));

        $this->update($rate, '49', self::NOW);
        self::assertSame('49.0000000000', $this->current());
    }

    /** A rate written straight into the table has no moment, so the first value that arrives is the current one. */
    public function testARateWithoutHistoryTakesTheFirstValue(): void
    {
        $rate = $this->rateWithoutHistory('48');

        $result = $this->update($rate, '49', '2020-01-01 00:00:00');

        self::assertSame('49.0000000000', $this->current());
        self::assertSame([['49.0000000000', '2020-01-01 00:00:00']], $this->historyOf($rate));
        self::assertSame(RateUpdateResultEnum::CurrentChanged, $result);
    }

    public function testARateWithoutHistoryRecordsItsCurrentValue(): void
    {
        $rate = $this->rateWithoutHistory('48');

        $result = $this->update($rate, '48', self::FIRST);

        self::assertSame([['48.0000000000', self::FIRST]], $this->historyOf($rate));
        self::assertSame(RateUpdateResultEnum::CurrentConfirmed, $result);
    }

    /** Data from before these rules stays as it is until a newer value arrives. */
    public function testACurrentRateThatDiffersFromItsHistoryStaysUntilANewerValue(): void
    {
        $rate = $this->rate($this->provider('ECB'), 'USD', 'EGP', '48', self::FIRST);
        $this->update($rate, '50', self::THIRD);
        $this->pdo->exec("UPDATE `maa_er_rates` SET `rate` = 49 WHERE `id` = {$rate}");

        $this->update($rate, '47', self::SECOND);
        self::assertSame('49.0000000000', $this->current());

        $this->update($rate, '51', self::NOW);
        self::assertSame('51.0000000000', $this->current());
    }

    private function update(int $rate, string $value, ?string $recordedAt = null): RateUpdateResultEnum
    {
        return $this->rates()->updateRate(new UpdateRateCommand($rate, $value, $recordedAt));
    }

    private function current(): ?string
    {
        return $this->consumer()->currentRate('USD', 'EGP');
    }

    private function rateWithoutHistory(string $value): int
    {
        $provider = $this->provider('ECB');
        $this->pdo->exec(
            'INSERT INTO `maa_er_rates` (`provider_id`, `base_currency_code`, `target_currency_code`, `rate`, `display_order`)'
            . " VALUES ({$provider}, 'USD', 'EGP', '{$value}', 1)",
        );

        return (int) $this->pdo->lastInsertId();
    }
}
