<?php

declare(strict_types=1);

// Saving rates inside a transaction you own, with writes of your own.

use Maatify\ExchangeRates\Exception\ExchangeRatesExceptionInterface;
use Maatify\ExchangeRates\Facade\ExchangeRates;
use Maatify\ExchangeRates\Facade\ExchangeRatesInTransaction;
use Maatify\ExchangeRates\Facade\ExchangeRatesManager;

/** @var PDO $pdo */
$pdo = require __DIR__ . '/connection.php';
$pdo->exec('CREATE TABLE IF NOT EXISTS `example_log` (`line` VARCHAR(100) NOT NULL) ENGINE=InnoDB');

ExchangeRatesManager::fromPdo($pdo)->addProvider('ECB', 'European Central Bank');
$inside = ExchangeRatesInTransaction::fromPdo($pdo);

$pdo->beginTransaction();
try {
    $inside->setRate('ECB', 'USD', 'EGP', '48.756');
    try {
        $inside->setRate('NOPE', 'USD', 'EGP', '1'); // refused: this write alone is undone
    } catch (ExchangeRatesExceptionInterface $e) {
        echo $e->getMessage(), "\n";
    }
    $pdo->exec("INSERT INTO `example_log` VALUES ('rates imported')");
    $pdo->commit();
} catch (Throwable $e) {
    // A PDOException, or an exception of maatify/php-persistence: nothing of the transaction is kept. The database
    // may have ended it already, and then PDO has none to roll back.
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

echo ExchangeRates::fromPdo($pdo)->currentRate('USD', 'EGP'), "\n"; // 48.7560000000
