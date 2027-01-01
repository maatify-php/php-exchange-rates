# Usage Guide

How to use `maatify/php-exchange-rates` in an application. The exact contract of every class is in the [Package Reference](../../EXCHANGE_RATES_PACKAGE_REFERENCE.md); this guide shows the ways through it.

## Is it for you

It stores exchange rates that your application or a feed gives it, keeps the history of every value, and converts amounts exactly.

It does **not**:

- fetch rates from any provider; your code does that and hands the values over;
- decide which currencies exist, or check a code against your own list;
- compute a rate from its opposite pair or through a third currency;
- ship a panel, an HTTP API or a container configuration.

## Requirements

- PHP 8.4 or later within PHP 8, with `ext-bcmath`, `ext-mbstring`, `ext-pdo` and `ext-pdo_mysql`.
- MariaDB or MySQL through PDO, with `PDO::ERRMODE_EXCEPTION`, autocommit on and the default column names and `NULL`s of PDO. The tests run on MariaDB 11.4 and 11.8 and on MySQL 8.4.
- The three tables of [`schema/`](../../schema), in the order of the file names.
- A DSN with `charset=utf8mb4`, so names outside ASCII are stored as written.

## The calls

| You want to | Call | You get |
|---|---|---|
| Add a source of rates | `ExchangeRatesManager::addProvider(code, name)` | |
| Save a value | `ExchangeRatesManager::setRate(provider, from, to, rate, recordedAt?)` | What the value did: `RateUpdateResultEnum` |
| Read a rate, now or at a moment | `ExchangeRates::currentRate()`, `rateAt()` | A decimal string or `null` |
| Convert an amount | `ExchangeRates::convert()` | A decimal string |
| Do the writes in your own transaction | `ExchangeRatesInTransaction` | |
| Build an admin screen | The services of [section 9 of the Reference](../../EXCHANGE_RATES_PACKAGE_REFERENCE.md#9-construction) | DTOs and pages |

Inputs are strings for rates and amounts, never `float`. A provider is named by its code and a rate by its two currencies. Outputs are decimal strings. A refusal is an exception whose type carries the HTTP status ([Exceptions](../../EXCHANGE_RATES_PACKAGE_REFERENCE.md#3-exceptions)).

## Capability map

| Capability | Walkthrough | Example |
|---|---|---|
| Providers, rates, conversion | [First rate](#first-rate) | [`01-first-rate.php`](../../examples/01-first-rate.php) |
| Late values, history at a moment, several sources | [Values that arrive late](#values-that-arrive-late) | [`02-manage-rates.php`](../../examples/02-manage-rates.php) |
| Disable, delete, restore | [Removing and bringing back](#removing-and-bringing-back) | [`02-manage-rates.php`](../../examples/02-manage-rates.php) |
| Which source answers first | [The order of the sources](#the-order-of-the-sources) | [`04-services-for-an-admin-screen.php`](../../examples/04-services-for-an-admin-screen.php) |
| Your own transaction | [Your own transaction](#your-own-transaction) | [`03-your-own-transaction.php`](../../examples/03-your-own-transaction.php) |
| Lists, filters, history pages, all rates of a currency | [Screens and reports](#screens-and-reports) | [`04-services-for-an-admin-screen.php`](../../examples/04-services-for-an-admin-screen.php) |

Run an example from the package root on an empty database, with `EXCHANGE_RATES_DSN`, `EXCHANGE_RATES_USER` and `EXCHANGE_RATES_PASSWORD` set ([`examples/connection.php`](../../examples/connection.php)):

```bash
php examples/01-first-rate.php
```

## First rate

```php
$manager = ExchangeRatesManager::fromPdo($pdo);
$manager->addProvider('ECB', 'European Central Bank');   // once
$manager->setRate('ECB', 'USD', 'EGP', '48.756');

$rates = ExchangeRates::fromPdo($pdo);
echo $rates->convert('10.10', 'USD', 'EGP');             // 492.44
```

- **Input:** the code and the name of a source, then a pair and a value: `1 USD = 48.756 EGP`.
- **Result:** `convert()` gives `492.44`: `10.10 × 48.756 = 492.4356`, rounded half away from zero.
- **Boundary:** each call saves everything or nothing. The application calls `addProvider()` once; a second time is a conflict.

`fromPdo()` uses UTC. Pass your own `ClockInterface` as the second argument when your application stores times in another zone, and use the same clock in every facade.

## Values that arrive late

Give `recordedAt`, the moment your source published the value, when you have it:

```php
// A pair that has no value yet, on the provider added above.
$manager->setRate('ECB', 'EUR', 'EGP', '49', new DateTimeImmutable('2026-03-05 00:00:00 UTC'));
$manager->setRate('ECB', 'EUR', 'EGP', '46', new DateTimeImmutable('2026-03-02 00:00:00 UTC')); // HistoryOnly
$rates->rateAt('EUR', 'EGP', new DateTimeImmutable('2026-03-03 00:00:00 UTC'));                  // 46.0000000000
```

- **Result:** the current rate stays `49`; the older value is in the history.
- **Boundary:** a moment in the future is refused. Without `recordedAt` the value is the newest one. A script that sends the same dated values twice adds nothing.

With several sources, `currentRate()`, `rateAt()` and `convert()` use the first working one in the order of the providers, or the one you name.

A moment is moved to the time zone of the clock. With a zone that has summer time, the order of two moments inside the hour that comes twice is not kept; UTC, the default, has no such hour.

## The order of the sources

A new provider is the last one. To prefer another, move it with the service, which works with ids:

```php
$manager->addProvider('FEED', 'A second feed');
$manager->setRate('FEED', 'USD', 'EGP', '47');

$clock     = new SystemClock(new DateTimeZone('UTC')); // the time the facades use when given none
$providers = new ProviderQueryService(new PdoProviderQueryRepository($pdo));
$commands  = new ProviderCommandService(new PdoProviderCommandRepository($pdo, $clock));

$commands->updateDisplayOrder($providers->getByCode('FEED')->id, 1); // FEED answers first now
```

- **Result:** `currentRate()` without a provider reads `FEED` before the others.
- **Boundary:** the move is a complete write, so it is refused inside your own transaction.

## Removing and bringing back

- `disableRate()` or `disableProvider()`: nothing of it is read until it is enabled. Values can still be saved to a disabled rate.
- `deleteRate()` or `deleteProvider()`: a soft delete. The history stays. A deleted pair cannot be added again; `restoreRate()` brings it back, disabled, then `enableRate()`.

```php
$manager->deleteRate('ECB', 'USD', 'EGP');
$manager->restoreRate('ECB', 'USD', 'EGP');
$manager->enableRate('ECB', 'USD', 'EGP');
```

- **Input:** the provider's code and the pair.
- **Result:** after `enableRate()` the rate is read again, with its value and its history.
- **Boundary:** each of the three calls is a complete write. A restored row comes back disabled and last in its order.

## Your own transaction

```php
$inside = ExchangeRatesInTransaction::fromPdo($pdo);

$pdo->beginTransaction();
try {
    $inside->setRate('ECB', 'USD', 'EGP', '48.756');
    // your own writes
    $pdo->commit();
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}
```

- **Result:** the rate and your writes are saved together, or neither.
- **Boundary:** the package commits nothing. After one of its own exceptions you may go on; after a `PDOException` or an exception of `maatify/php-persistence` roll everything back. The database may already have done so, which is why the code asks `inTransaction()` first. The writes hold their locks until your transaction ends, and other writes, of other providers too, can wait for them. Keep it short. At `READ COMMITTED` the rates of other providers are not held back, except those of the last one after your transaction added or restored a provider.

If the connection is lost while a commit runs, yours or the package's, you do not know whether it was saved. Read before you write again.

## Screens and reports

The services work with ids and give DTOs: paginated lists with search and filters, the history of a rate and of a pair, and all the active rates of a currency. Build them as in [section 9 of the Reference](../../EXCHANGE_RATES_PACKAGE_REFERENCE.md#9-construction); example 4 shows them together with the facades.

```php
$list = new RateQueryService(new PdoRateQueryRepository($pdo));
$page = $list->list(1, 20, 'EGP', ['is_active' => 1]);   // page, rows a page, search text, filters

foreach ($page['data'] as $rate) {
    echo $rate->baseCurrencyCode, ' ', $rate->targetCurrencyCode, ' ', $rate->rate, PHP_EOL;
}
echo $page['pagination']['filtered'];                    // all the rows that match, of every page
```

- **Input:** a page number and size, a search text and [the filters of the list](../../EXCHANGE_RATES_PACKAGE_REFERENCE.md#filters-and-search).
- **Result:** `data` holds the rows of the page as DTOs, and `pagination` the page, its size, `total` and `filtered`.
- **Boundary:** a filter value that cannot be used is refused, and a key the list does not name is not read. Only `RateHistoryQueryService::list()` limits the size of a page, so set your own limit for the others. Check the permissions of your own users before a list or a write: the package knows nothing about them.
