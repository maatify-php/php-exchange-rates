<?php

declare(strict_types=1);

// Two sources, values that arrive late, a rate at a past moment, and removing things.

use Maatify\ExchangeRates\Exception\ExchangeRatesConflictException;
use Maatify\ExchangeRates\Facade\ExchangeRates;
use Maatify\ExchangeRates\Facade\ExchangeRatesManager;

/** @var PDO $pdo */
$pdo = require __DIR__ . '/connection.php';

$manager = ExchangeRatesManager::fromPdo($pdo);
$rates   = ExchangeRates::fromPdo($pdo);
$utc     = new DateTimeZone('UTC');

$manager->addProvider('ECB', 'European Central Bank');
$manager->addProvider('FEED', 'A second feed');
$manager->setRate('ECB', 'USD', 'EGP', '48', new DateTimeImmutable('2026-03-01 00:00:00', $utc));
$manager->setRate('ECB', 'USD', 'EGP', '49', new DateTimeImmutable('2026-03-05 00:00:00', $utc));
$manager->setRate('FEED', 'USD', 'EGP', '47');

// A value with an older moment is only recorded.
echo $manager->setRate('ECB', 'USD', 'EGP', '46', new DateTimeImmutable('2026-03-02 00:00:00', $utc))->value, "\n"; // history_only
echo $rates->currentRate('USD', 'EGP'), "\n";                                                                     // 49.0000000000
echo $rates->rateAt('USD', 'EGP', new DateTimeImmutable('2026-03-03 00:00:00', $utc)), "\n";                      // 46.0000000000

// A disabled rate is not read: the next source in the order answers.
$manager->disableRate('ECB', 'USD', 'EGP');
echo $rates->currentRate('USD', 'EGP'), "\n";                                                                     // 47.0000000000
$manager->enableRate('ECB', 'USD', 'EGP');

// A deleted rate takes no value until it is restored. It comes back disabled.
$manager->deleteRate('ECB', 'USD', 'EGP');
try {
    $manager->setRate('ECB', 'USD', 'EGP', '50');
} catch (ExchangeRatesConflictException $e) {
    echo $e->getMessage(), "\n";
}
$manager->restoreRate('ECB', 'USD', 'EGP');
$manager->enableRate('ECB', 'USD', 'EGP');
echo $rates->currentRate('USD', 'EGP', 'ECB'), "\n";                                                              // 49.0000000000
