<?php

declare(strict_types=1);

namespace Maatify\ExchangeRates\Tests\Integration;

use Maatify\ExchangeRates\Provider\Management\Command\CreateProviderCommand;
use Maatify\ExchangeRates\Rate\Management\Command\CreateRateCommand;
use Maatify\ExchangeRates\Rate\Management\Command\UpdateRateCommand;
use Maatify\ExchangeRates\Tests\Integration\Support\MariaDbTestCase;
use PDO;
use Pdo\Mysql;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The six public services together on one connection, as an application uses them.
 */
final class ServicesWorkflowTest extends MariaDbTestCase
{
    /** @return array<string, array{array<int, bool>}> */
    public static function connections(): array
    {
        return [
            'statements emulated by the driver' => [[PDO::ATTR_EMULATE_PREPARES => true]],
            'statements prepared by the server' => [[PDO::ATTR_EMULATE_PREPARES => false]],
            'results read without a buffer'     => [[Mysql::ATTR_USE_BUFFERED_QUERY => false]],
        ];
    }

    /** @param array<int, bool> $options */
    #[DataProvider('connections')]
    public function testTheServicesWorkTogether(array $options): void
    {
        $pdo       = $this->newConnection($options);
        $providers = $this->providers($pdo);
        $rates     = $this->rates($pdo);
        $consumer  = $this->consumer($pdo);

        $backup = $providers->create(new CreateProviderCommand('Backup', 'backup', null));
        $main   = $providers->create(new CreateProviderCommand('Main', 'main', null));
        $providers->updateDisplayOrder($main, 1);
        $rates->create(new CreateRateCommand($backup, 'USD', 'EGP', '47'));
        $rate = $rates->create(new CreateRateCommand($main, 'USD', 'EGP', '48.75', '2026-03-01 00:00:00'));
        $eur  = $rates->create(new CreateRateCommand($main, 'EUR', 'EGP', '52'));
        $rates->updateRate(new UpdateRateCommand($rate, '49.5'));
        $rates->updateDisplayOrder($eur, 1);

        self::assertSame('49.50', $consumer->convert('1', 'USD', 'EGP'));
        self::assertCount(2, $consumer->activeRatesForBase('USD')->jsonSerialize());

        $history = $this->history($pdo);
        self::assertSame('48.7500000000', $history->findRateAt('USD', 'EGP', '2026-03-05 00:00:00', $main));
        self::assertCount(2, $history->listByRateId($rate)['data']);
        self::assertCount(3, $history->listByPair('USD', 'EGP')['data']);
        self::assertCount(2, $history->list(1, 10, 'usd', ['provider_id' => $main, 'target_currency_code' => 'EGP'])['data']);

        $providerQueries = $this->providerQueries($pdo);
        self::assertSame($main, $providerQueries->getByCode('MAIN')->id);
        self::assertCount(1, $providerQueries->list(1, 10, 'main', ['is_active' => 1])['data']);

        $rateQueries = $this->rateQueries($pdo);
        self::assertSame(2, $rateQueries->getById($rate)->displayOrder);
        self::assertCount(1, $rateQueries->list(1, 10, 'usd', ['provider_id' => $main, 'is_active' => 1])['data']);

        $rates->softDelete($rate);
        self::assertSame(self::NOW, $rateQueries->getById($rate)->deletedAt);
        self::assertSame('47.00', $consumer->convert('1', 'USD', 'EGP'), 'The backup takes over.');
    }
}
