<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Integration;

use Maatify\ExchangeRates\Exception\ExchangeRatesInvalidArgumentException;
use Maatify\ExchangeRates\Rate\Consumer\Repository\Pdo\PdoConsumerRateQueryRepository;
use Maatify\ExchangeRates\Rate\Management\Command\UpdateRateCommand;
use Maatify\ExchangeRates\Tests\Integration\Support\MariaDbTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class ConsumerRateTest extends MariaDbTestCase
{
    private int $first;
    private int $second;
    private int $firstUsd;

    protected function setUp(): void
    {
        parent::setUp();

        $this->first    = $this->provider('FIRST');
        $this->second   = $this->provider('SECOND');
        $this->firstUsd = $this->rate($this->first, 'USD', 'EGP', '48.75');
        $this->rate($this->second, 'USD', 'EGP', '47.5');
        $this->rate($this->second, 'USD', 'SAR', '3.75');
    }

    public function testTheFirstProviderInOrderGivesTheRate(): void
    {
        self::assertSame('48.7500000000', $this->consumer()->currentRate('usd', 'egp'));
        self::assertSame('3.7500000000', $this->consumer()->currentRate('USD', 'SAR'), 'The next provider covers the pair.');

        $this->providers()->updateDisplayOrder($this->second, 1);
        self::assertSame('47.5000000000', $this->consumer()->currentRate('USD', 'EGP'));
    }

    public function testTheRateOrderDecidesBetweenProvidersInTheSamePlace(): void
    {
        $this->rates()->updateDisplayOrder($this->rate($this->first, 'EUR', 'EGP', '52'), 1);
        $this->pdo->exec('UPDATE `maa_er_providers` SET `display_order` = 1');

        self::assertSame('47.5000000000', $this->consumer()->currentRate('USD', 'EGP'));
    }

    public function testOneProviderCanBeChosen(): void
    {
        self::assertSame('47.5000000000', $this->consumer()->currentRate('USD', 'EGP', $this->second));
        self::assertNull($this->consumer()->currentRate('USD', 'SAR', $this->first));
    }

    public function testAnUpdatedValueIsUsedAtOnce(): void
    {
        $this->rates()->updateRate(new UpdateRateCommand($this->firstUsd, '50'));

        self::assertSame('50.0000000000', $this->consumer()->currentRate('USD', 'EGP'));
    }

    public function testAPairIsNeverReversedOrGuessed(): void
    {
        self::assertNull($this->consumer()->currentRate('EGP', 'USD'));
        self::assertNull($this->consumer()->convert('10', 'EGP', 'USD'));
    }

    /** @return array<string, array{\Closure(self): void}> */
    public static function removals(): array
    {
        return [
            'provider disabled' => [static fn(self $test) => $test->providers()->updateStatus($test->first, false)],
            'provider deleted'  => [static fn(self $test) => $test->providers()->softDelete($test->first)],
            'rate disabled'     => [static fn(self $test) => $test->rates()->updateStatus($test->firstUsd, false)],
            'rate deleted'      => [static fn(self $test) => $test->rates()->softDelete($test->firstUsd)],
        ];
    }

    /** @param \Closure(self): void $remove */
    #[DataProvider('removals')]
    public function testDisabledAndDeletedRowsAreNeverServed(\Closure $remove): void
    {
        $remove($this);

        self::assertSame('47.5000000000', $this->consumer()->currentRate('USD', 'EGP'));
        self::assertNull($this->consumer()->currentRate('USD', 'EGP', $this->first));
        self::assertSame([], $this->rows($this->first));
        self::assertSame([['USD', 'EGP', '47.5000000000', $this->second], ['USD', 'SAR', '3.7500000000', $this->second]], $this->rows(null));
    }

    public function testActiveRatesFollowTheProviderThenTheRateOrder(): void
    {
        $sar = $this->rate($this->first, 'USD', 'SAR', '3.74');
        $this->rate($this->first, 'EUR', 'EGP', '52');
        $this->rates()->updateDisplayOrder($sar, 1);

        self::assertSame([
            ['USD', 'SAR', '3.7400000000', $this->first],
            ['USD', 'EGP', '48.7500000000', $this->first],
            ['USD', 'EGP', '47.5000000000', $this->second],
            ['USD', 'SAR', '3.7500000000', $this->second],
        ], $this->rows(null));
        self::assertSame([
            ['USD', 'EGP', '47.5000000000', $this->second],
            ['USD', 'SAR', '3.7500000000', $this->second],
        ], $this->rows($this->second));

        $this->providers()->updateDisplayOrder($this->second, 1);
        self::assertSame([$this->second, $this->second, $this->first, $this->first], array_column($this->rows(null), 3));
        self::assertSame('[]', json_encode($this->consumer()->activeRatesForBase('GBP')));
    }

    public function testConvertUsesTheStoredRate(): void
    {
        self::assertSame('487.50', $this->consumer()->convert('10', 'USD', 'EGP'));
        self::assertSame('475.0000', $this->consumer()->convert('10', 'USD', 'EGP', $this->second, 4));
    }

    /** @return array<string, array{\Closure(self, string): mixed}> */
    public static function currencyReads(): array
    {
        return [
            'the current rate, base'   => [static fn(self $test, string $code) => $test->consumer()->currentRate($code, 'EGP')],
            'the current rate, target' => [static fn(self $test, string $code) => $test->consumer()->currentRate('USD', $code)],
            'the rates of a base'      => [static fn(self $test, string $code) => $test->consumer()->activeRatesForBase($code)],
            'the history of a pair'    => [static fn(self $test, string $code) => $test->history()->listByPair($code, 'EGP')],
            'the history, target'      => [static fn(self $test, string $code) => $test->history()->listByPair('USD', $code)],
            'the value at a moment'    => [static fn(self $test, string $code) => $test->history()->findRateAt($code, 'EGP', self::NOW)],
            'that value, target'       => [static fn(self $test, string $code) => $test->history()->findRateAt('USD', $code, self::NOW)],
            'the usable value, base'   => [static fn(self $test, string $code) => (new PdoConsumerRateQueryRepository($test->pdo))->findRateAt($code, 'EGP', self::NOW, null)],
            'the usable value, target' => [static fn(self $test, string $code) => (new PdoConsumerRateQueryRepository($test->pdo))->findRateAt('USD', $code, self::NOW, null)],
        ];
    }

    /**
     * The column compares without accents or trailing spaces, so only the check keeps another text from being read as
     * a currency code.
     *
     * @param \Closure(self, string): mixed $read
     */
    #[DataProvider('currencyReads')]
    public function testAReadRefusesWhatIsNotACurrencyCode(\Closure $read): void
    {
        $codes   = ["\u{DA}SD", "\u{FF35}SD", 'USDOLLAR', ''];
        $refused = [];
        foreach ($codes as $code) {
            try {
                $read($this, $code);
            } catch (ExchangeRatesInvalidArgumentException) {
                $refused[] = $code;
            }
        }

        self::assertSame($codes, $refused);
    }

    public function testAReadTakesACurrencyCodeAsTyped(): void
    {
        self::assertSame('48.7500000000', $this->consumer()->currentRate(' usd ', " egp\n"));
        self::assertCount(3, $this->consumer()->activeRatesForBase(' usd ')->jsonSerialize());
        self::assertSame(2, $this->history()->listByPair(' usd ', ' egp ')['pagination']['filtered']);
        self::assertSame('48.7500000000', $this->history()->findRateAt(' usd ', ' egp ', self::NOW, $this->first));
    }

    /** @return list<array{string, string, string, int}> */
    private function rows(?int $providerId): array
    {
        $rows = [];
        foreach ($this->consumer()->activeRatesForBase('usd', $providerId) as $rate) {
            $rows[] = [$rate->baseCurrencyCode, $rate->targetCurrencyCode, $rate->rate, $rate->providerId];
        }

        return $rows;
    }
}
