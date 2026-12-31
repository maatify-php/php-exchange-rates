<?php

declare(strict_types=1);

/*
 * The connection every example uses. It reads EXCHANGE_RATES_DSN, EXCHANGE_RATES_USER and
 * EXCHANGE_RATES_PASSWORD, and by default connects to the database "exchange_rates" on this machine.
 * Run the examples on an empty database: each one creates the tables and adds its own data.
 */

require getenv('EXCHANGE_RATES_AUTOLOAD') ?: __DIR__ . '/../vendor/autoload.php';

$pdo = new PDO(
    getenv('EXCHANGE_RATES_DSN') ?: 'mysql:host=127.0.0.1;dbname=exchange_rates;charset=utf8mb4',
    getenv('EXCHANGE_RATES_USER') ?: 'root',
    getenv('EXCHANGE_RATES_PASSWORD') ?: '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
);

// The schema files of the package, in their order. Each table is created only when it is missing.
foreach (glob(__DIR__ . '/../schema/*.sql') ?: [] as $file) {
    $pdo->exec((string) file_get_contents($file));
}

return $pdo;
