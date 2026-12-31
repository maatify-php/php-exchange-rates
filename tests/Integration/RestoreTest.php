<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Integration;

use Maatify\ExchangeRates\Exception\ExchangeRatesCodeAlreadyExistsException;
use Maatify\ExchangeRates\Exception\ExchangeRatesConflictException;
use Maatify\ExchangeRates\Exception\ExchangeRatesNotFoundException;
use Maatify\ExchangeRates\Rate\Management\Command\UpdateRateCommand;
use Maatify\ExchangeRates\Tests\Integration\Support\MariaDbTestCase;

/** A deleted provider or rate comes back stopped and last, with what it had (ER-DEC-006). */
final class RestoreTest extends MariaDbTestCase
{
    public function testARestoredRateIsStoppedAndLastWithItsValueAndItsHistory(): void
    {
        $provider = $this->provider('ECB');
        $deleted  = $this->rate($provider, 'USD', 'EGP', '48', '2026-03-01 00:00:00');
        $this->rate($provider, 'EUR', 'EGP', '52');
        $this->rate($provider, 'GBP', 'EGP', '60');
        $this->rates()->softDelete($deleted);
        $history = $this->historyOf($deleted);

        $this->rates()->restore($deleted);

        $rate = $this->rateQueries()->getById($deleted);
        self::assertNull($rate->deletedAt);
        self::assertFalse($rate->isActive);
        self::assertSame(4, $rate->displayOrder);
        self::assertSame('48.0000000000', $rate->rate);
        self::assertSame($history, $this->historyOf($deleted));
        self::assertNull($this->consumer()->currentRate('USD', 'EGP'));

        $this->rates()->updateStatus($deleted, true);
        self::assertSame('48.0000000000', $this->consumer()->currentRate('USD', 'EGP'));
    }

    public function testARestoredProviderIsStoppedAndLastAndItsRatesWorkAgain(): void
    {
        $first = $this->provider('ECB');
        $this->provider('XE');
        $rate = $this->rate($first, 'USD', 'EGP', '48');
        $this->providers()->softDelete($first);

        $this->providers()->restore($first);

        $provider = $this->providerQueries()->getById($first);
        self::assertNull($provider->deletedAt);
        self::assertFalse($provider->isActive);
        self::assertSame(3, $provider->displayOrder);
        self::assertNull($this->consumer()->currentRate('USD', 'EGP'));

        $this->providers()->updateStatus($first, true);
        self::assertSame('48.0000000000', $this->consumer()->currentRate('USD', 'EGP'));
        self::assertNull($this->rateQueries()->getById($rate)->deletedAt);
    }

    /** The pair of a deleted rate is still taken. The way back is to restore the rate. */
    public function testADeletedPairIsBroughtBackByRestoringItsRate(): void
    {
        $provider = $this->provider('ECB');
        $rate     = $this->rate($provider, 'USD', 'EGP', '48');
        $this->rates()->softDelete($rate);

        try {
            $this->rate($provider, 'USD', 'EGP', '49');
            self::fail('The deleted pair was created again.');
        } catch (ExchangeRatesCodeAlreadyExistsException) {
        }

        $this->rates()->restore($rate);
        $this->rates()->updateStatus($rate, true);
        $this->rates()->updateRate(new UpdateRateCommand($rate, '49'));

        self::assertSame('49.0000000000', $this->consumer()->currentRate('USD', 'EGP'));
    }

    public function testARateOfADeletedProviderIsNotRestored(): void
    {
        $provider = $this->provider('ECB');
        $deleted  = $this->rate($provider, 'USD', 'EGP', '48');
        $live     = $this->rate($provider, 'EUR', 'EGP', '52');
        $this->rates()->softDelete($deleted);
        $this->providers()->softDelete($provider);

        foreach ([$deleted, $live] as $id) {
            try {
                $this->rates()->restore($id);
                self::fail('The rate was restored.');
            } catch (ExchangeRatesConflictException $e) {
                self::assertSame(
                    "ExchangeRates: rate_id [{$id}] cannot be restored while provider_id [{$provider}] is soft-deleted. Restore the provider first.",
                    $e->getMessage(),
                );
            }
        }
        self::assertNotNull($this->rateQueries()->getById($deleted)->deletedAt);

        $this->providers()->restore($provider);
        $this->rates()->restore($deleted);
        self::assertNull($this->rateQueries()->getById($deleted)->deletedAt);
    }

    /** Doing again what is done changes nothing. */
    public function testRestoringWhatIsNotDeletedChangesNothing(): void
    {
        $provider = $this->provider('ECB');
        $rate     = $this->rate($provider, 'USD', 'EGP', '48');
        $this->rate($provider, 'EUR', 'EGP', '52');
        $this->provider('XE');
        $before = [$this->providerQueries()->getById($provider), $this->rateQueries()->getById($rate)];

        $this->providers()->restore($provider);
        $this->rates()->restore($rate);

        self::assertEquals($before, [$this->providerQueries()->getById($provider), $this->rateQueries()->getById($rate)]);
    }

    public function testAMissingRowIsNotRestored(): void
    {
        foreach ([fn() => $this->providers()->restore(999), fn() => $this->rates()->restore(999)] as $restore) {
            try {
                $restore();
                self::fail('A missing row was restored.');
            } catch (ExchangeRatesNotFoundException $e) {
                self::assertSame('ExchangeRates: record with id [999] not found.', $e->getMessage());
            }
        }
    }
}
