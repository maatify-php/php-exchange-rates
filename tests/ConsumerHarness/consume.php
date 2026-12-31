<?php

declare(strict_types=1);

/*
 * The consumer workflow of the Consumer Verification Harness. scripts/consumer-harness.sh copies this file into a
 * fresh project that installed the package with Composer, and runs it there: the production autoload and the
 * public API only, on a database created for this run.
 *
 *   php consume.php                                     the whole workflow
 *   php consume.php writer <database> <n> <isolation>   one of the processes that write at the same time
 */

use Composer\InstalledVersions;
use Maatify\Exceptions\Exception\MaatifyException;
use Maatify\ExchangeRates\Enum\RateUpdateResultEnum;
use Maatify\ExchangeRates\Exception\ExchangeRatesTransactionException;
use Maatify\ExchangeRates\Facade\ExchangeRates;
use Maatify\ExchangeRates\Facade\ExchangeRatesInTransaction;
use Maatify\ExchangeRates\Facade\ExchangeRatesManager;

require getcwd() . '/vendor/autoload.php';

const WRITERS = 4;
const WRITES  = 10;

function connect(?string $database = null): PDO
{
    $dsn = sprintf(
        'mysql:host=%s;port=%s;charset=utf8mb4',
        (string) getenv('EXCHANGE_RATES_INTEGRATION_DB_HOST'),
        (string) getenv('EXCHANGE_RATES_INTEGRATION_DB_PORT'),
    );

    return new PDO(
        $database === null ? $dsn : $dsn . ';dbname=' . $database,
        (string) getenv('EXCHANGE_RATES_INTEGRATION_DB_USER'),
        (string) getenv('EXCHANGE_RATES_INTEGRATION_DB_PASSWORD'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
}

function check(bool $holds, string $what): void
{
    if (! $holds) {
        fwrite(STDERR, 'FAILED: ' . $what . PHP_EOL);
        exit(1);
    }
    echo 'ok  ', $what, PHP_EOL;
}

/** @return list<mixed> */
function column(PDO $pdo, string $sql): array
{
    $statement = $pdo->query($sql);

    return $statement === false ? [] : array_values($statement->fetchAll(PDO::FETCH_COLUMN));
}

function moment(int $seconds): DateTimeImmutable
{
    return (new DateTimeImmutable('2026-01-01 00:00:00', new DateTimeZone('UTC')))->modify('+' . $seconds . ' seconds');
}

/** One of the processes that write at the same time: the same pairs, and a provider of its own. */
function write(string $database, int $writer, string $isolation): void
{
    $pdo = connect($database);
    $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL ' . $isolation);
    $manager = ExchangeRatesManager::fromPdo($pdo);

    // Wait until every process is ready, so that they really write together.
    echo 'ready', PHP_EOL;
    fgets(STDIN);

    $manager->setRate('ECB', 'GBP', 'EGP', (string) ($writer + 1), moment($writer));
    $code = $writer < 2 ? 'ECB' : 'FEED';
    for ($i = 1; $i <= WRITES; $i++) {
        $manager->setRate($code, 'USD', 'EGP', (string) (100 * $writer + $i), moment(WRITERS * $i + $writer));
    }
    $manager->addProvider('OWN' . $writer, 'Added by writer ' . $writer);
}

/** Starts the writers on one database and lets them go together. */
function writeAtTheSameTime(string $database): void
{
    $processes = [];
    for ($writer = 0; $writer < WRITERS; $writer++) {
        $isolation = $writer % 2 === 0 ? 'REPEATABLE READ' : 'READ COMMITTED';
        $pipes     = [];
        $process   = proc_open(
            [PHP_BINARY, __FILE__, 'writer', $database, (string) $writer, $isolation],
            [['pipe', 'r'], ['pipe', 'w'], STDERR],
            $pipes,
        );
        /** @var array<int, resource> $pipes */
        if ($process === false || ! isset($pipes[0], $pipes[1])) {
            check(false, 'a writing process starts');
            exit(1);
        }
        check(fgets($pipes[1]) === 'ready' . PHP_EOL, 'writer ' . $writer . ' is ready');
        $processes[$writer] = [$process, $pipes];
    }
    foreach ($processes as [, $pipes]) {
        fwrite($pipes[0], "go\n");
    }
    foreach ($processes as $writer => [$process, $pipes]) {
        stream_get_contents($pipes[1]);
        check(proc_close($process) === 0, 'writer ' . $writer . ' finishes every write');
    }
}

function consume(string $database): void
{
    $install = (string) InstalledVersions::getInstallPath('maatify/php-exchange-rates');
    check(is_dir($install . '/src') && ! is_link($install), 'Composer installed a copy of the package in vendor/');

    $pdo = connect($database);
    foreach (glob($install . '/schema/*.sql') ?: [] as $file) {
        $pdo->exec((string) file_get_contents($file));
    }

    // A first use.
    $manager = ExchangeRatesManager::fromPdo($pdo);
    $rates   = ExchangeRates::fromPdo($pdo);
    $manager->addProvider('ECB', 'European Central Bank');
    check($manager->setRate('ECB', 'USD', 'EGP', '48.756', moment(0)) === RateUpdateResultEnum::CurrentChanged, 'a rate is saved');
    check($rates->convert('10.10', 'USD', 'EGP') === '492.44', 'an amount is converted and rounded');
    check($rates->rateAt('USD', 'EGP', moment(0)) === '48.7560000000', 'the rate at a moment is read');

    // The transaction of the application.
    $inside = ExchangeRatesInTransaction::fromPdo($pdo);
    $pdo->beginTransaction();
    $inside->setRate('ECB', 'USD', 'SAR', '3.75');
    $pdo->rollBack();
    check($rates->currentRate('USD', 'SAR') === null, 'a rollback of the application undoes the write');
    $pdo->beginTransaction();
    $inside->setRate('ECB', 'USD', 'SAR', '3.75');
    try {
        $manager->deleteRate('ECB', 'USD', 'SAR');
        check(false, 'a complete write is refused inside a transaction');
    } catch (ExchangeRatesTransactionException) {
        check(true, 'a complete write is refused inside a transaction');
    }
    $pdo->commit();
    check($rates->currentRate('USD', 'SAR') === '3.7500000000', 'a commit of the application saves the write');

    // Removing and bringing back.
    $manager->deleteRate('ECB', 'USD', 'SAR');
    check($rates->currentRate('USD', 'SAR') === null, 'a deleted rate is not read');
    $manager->restoreRate('ECB', 'USD', 'SAR');
    $manager->enableRate('ECB', 'USD', 'SAR');
    check($rates->currentRate('USD', 'SAR') === '3.7500000000', 'a restored and enabled rate is read again');

    // A refusal carries its answer.
    try {
        $manager->setRate('ECB', 'USD', 'EGP', '-1');
        check(false, 'invalid input is refused');
    } catch (MaatifyException $e) {
        check($e->getHttpStatus() === 400, 'invalid input is refused with status 400');
    }

    // Several processes at once.
    $manager->addProvider('FEED', 'A second feed');
    writeAtTheSameTime($database);

    check(column($pdo, 'SELECT COUNT(*) FROM maa_er_rates GROUP BY provider_id, base_currency_code, target_currency_code HAVING COUNT(*) > 1') === [], 'no pair was added twice');
    check(count(column($pdo, 'SELECT id FROM maa_er_providers')) === 2 + WRITERS, 'every process added its provider');
    check(column($pdo, 'SELECT display_order FROM maa_er_providers GROUP BY display_order HAVING COUNT(*) > 1') === [], 'every provider has a place of its own');
    check(column($pdo, 'SELECT display_order FROM maa_er_rates GROUP BY provider_id, display_order HAVING COUNT(*) > 1') === [], 'every rate has a place of its own');
    check(
        count(column($pdo, "SELECT h.id FROM maa_er_rate_history h JOIN maa_er_rates r ON r.id = h.rate_id WHERE r.base_currency_code = 'GBP'")) === WRITERS,
        'every value of the new pair is in its history',
    );
    // The latest moment of each provider: writer 1 for ECB, writer 3 for FEED.
    check($rates->currentRate('USD', 'EGP', 'FEED') === (100 * 3 + WRITES) . '.0000000000', 'the current rate of FEED is the value of its latest moment');
    check($rates->currentRate('USD', 'EGP', 'ECB') === (100 * 1 + WRITES) . '.0000000000', 'the current rate of ECB is the value of its latest moment');
    check($rates->currentRate('GBP', 'EGP') === WRITERS . '.0000000000', 'the new pair ends at the value of its latest moment');
}

/** @var list<string> $argv */
if (($argv[1] ?? '') === 'writer') {
    write($argv[2], (int) $argv[3], $argv[4]);
    exit(0);
}

$database = 'exchange_rates_consumer_' . bin2hex(random_bytes(6));
connect()->exec('CREATE DATABASE `' . $database . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
// The process exits on the first failed check, so the database is removed on the way out.
register_shutdown_function(static function () use ($database): void {
    connect()->exec('DROP DATABASE IF EXISTS `' . $database . '`');
});
consume($database);
echo 'The consumer workflow passed.', PHP_EOL;
