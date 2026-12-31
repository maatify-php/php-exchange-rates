<?php

declare(strict_types=1);

// The detailed services, which work with ids, list and filter, and give the history of a rate.

use Maatify\ExchangeRates\Facade\ExchangeRates;
use Maatify\ExchangeRates\Facade\ExchangeRatesManager;
use Maatify\ExchangeRates\Provider\Management\Repository\Pdo\PdoProviderCommandRepository;
use Maatify\ExchangeRates\Provider\Management\Service\ProviderCommandService;
use Maatify\ExchangeRates\Provider\Management\Repository\Pdo\PdoProviderQueryRepository;
use Maatify\ExchangeRates\Provider\Management\Service\ProviderQueryService;
use Maatify\ExchangeRates\Rate\Consumer\Repository\Pdo\PdoConsumerRateQueryRepository;
use Maatify\ExchangeRates\Rate\Consumer\Service\ConsumerRateQueryService;
use Maatify\ExchangeRates\Rate\Management\Repository\Pdo\PdoRateQueryRepository;
use Maatify\ExchangeRates\Rate\Management\Service\RateQueryService;
use Maatify\ExchangeRates\RateHistory\Management\Repository\Pdo\PdoRateHistoryQueryRepository;
use Maatify\ExchangeRates\RateHistory\Management\Service\RateHistoryQueryService;
use Maatify\SharedCommon\Infrastructure\SystemClock;

/** @var PDO $pdo */
$pdo = require __DIR__ . '/connection.php';

$manager = ExchangeRatesManager::fromPdo($pdo);
$manager->addProvider('ECB', 'European Central Bank');
$manager->setRate('ECB', 'USD', 'EGP', '48');
$manager->setRate('ECB', 'USD', 'SAR', '3.75');

$providers = new ProviderQueryService(new PdoProviderQueryRepository($pdo));
$provider  = $providers->getByCode('ECB');

$rates = new RateQueryService(new PdoRateQueryRepository($pdo));
$page  = $rates->list(page: 1, perPage: 20, globalSearch: null, columnFilters: ['provider_id' => $provider->id]);
echo $page['pagination']['filtered'], "\n"; // 2

$history = new RateHistoryQueryService(new PdoRateHistoryQueryRepository($pdo));
echo $history->listByPair('USD', 'EGP')['data'][0]->rate, "\n"; // 48.0000000000

$consumer = new ConsumerRateQueryService(new PdoConsumerRateQueryRepository($pdo));
foreach ($consumer->activeRatesForBase('USD') as $rate) {
    echo $rate->targetCurrencyCode, ' ', $rate->rate, "\n";
}

// The first provider in the order answers. A move puts another one first.
$manager->addProvider('FEED', 'A second feed');
$manager->setRate('FEED', 'USD', 'EGP', '47');
$commands = new ProviderCommandService(new PdoProviderCommandRepository($pdo, new SystemClock(new DateTimeZone('UTC'))));
echo ExchangeRates::fromPdo($pdo)->currentRate('USD', 'EGP'), "\n"; // 48.0000000000
$commands->updateDisplayOrder($providers->getByCode('FEED')->id, 1);
echo ExchangeRates::fromPdo($pdo)->currentRate('USD', 'EGP'), "\n"; // 47.0000000000
