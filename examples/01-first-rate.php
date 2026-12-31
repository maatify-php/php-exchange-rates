<?php

declare(strict_types=1);

// The first script: add a source, save a rate, convert an amount.

use Maatify\ExchangeRates\Facade\ExchangeRates;
use Maatify\ExchangeRates\Facade\ExchangeRatesManager;

/** @var PDO $pdo */
$pdo = require __DIR__ . '/connection.php';

$manager = ExchangeRatesManager::fromPdo($pdo);
$manager->addProvider('ECB', 'European Central Bank');
$manager->setRate('ECB', 'USD', 'EGP', '48.756');

$rates = ExchangeRates::fromPdo($pdo);
echo $rates->currentRate('USD', 'EGP'), "\n";          // 48.7560000000
echo $rates->convert('10.10', 'USD', 'EGP'), "\n";     // 492.44
