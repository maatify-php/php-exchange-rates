# EXCHANGE_RATES — Package Reference

**Package:** `maatify/php-exchange-rates`
**Namespace root:** `Maatify\ExchangeRates\`
**Implementation status:** unreleased, no version is published. This reference is not a compliance declaration.
**PHPStan:** level max, zero suppressions

This reference documents the current ExchangeRates implementation. Changes
follow the standards recorded in the package's
[Standards Manifest](https://github.com/maatify-php/php-exchange-rates/blob/main/docs/php-engineering-standards/STANDARDS_MANIFEST.md).

## Source topology

```text
Source Topology: Multi Capability

Capabilities:
- Provider
- Rate
- RateHistory
```

Each capability holds its `Management/` side. `Rate` also has a `Consumer/` side, which exposes only rates a consumer may use. `Facade/` holds the three [facades](#facades), which serve all the capabilities, and `Service/` the internal service both writing facades use. `Exception/` and `Enum/`, which holds the error codes and the result of a rate update, are shared by the whole package. `Common/` holds internal input rules that several capabilities use, and `Repository/Pdo/` holds what several PDO repositories use: the transaction of a write, the lock on the order, the row behind a code or a pair, the pages of a list and the check of the connection. Neither is public API.

**Operational reads:** in scope. The package owns providers, rates and their history, and the query services of the `Management/` sides list, filter and count them, so an application does not read the tables itself. Their reports are rows and the two counts of a page, `total` and `filtered`. Not provided: aggregates or grouped results, such as a minimum, an average or the changes per period; a filter by target currency on the rate list, whose search covers it; and exports, permissions and screens, which belong to the application.

---

## Table of Contents

- [Facades](#facades)
1. [Design Rules](#1-design-rules)
2. [Schema](#2-schema)
3. [Exceptions](#3-exceptions)
4. [Writes, transactions and locks](#4-writes-transactions-and-locks)
5. [Management — Provider](#5-management--provider)
6. [Management — Rate](#6-management--rate)
7. [Management — RateHistory](#7-management--ratehistory)
8. [Consumer — Rate](#8-consumer--rate)
9. [Construction](#9-construction)
10. [Financial Rules](#10-financial-rules)
11. [Extension Guide](#11-extension-guide)
12. [Consumer workflow](#12-consumer-workflow)

---

## Facades

The way in for an application that wants rates and nothing more ([ER-DEC-007](https://github.com/maatify-php/php-exchange-rates/blob/main/docs/decisions/ER-DEC-007-public-facades.md)). They name a provider by its code and a rate by its currencies, so no id is needed. Each is built from a connection:

```php
use Maatify\ExchangeRates\Facade\{ExchangeRates, ExchangeRatesInTransaction, ExchangeRatesManager};

$manager = ExchangeRatesManager::fromPdo($pdo);             // writes, each call complete
$rates   = ExchangeRates::fromPdo($pdo);                    // reads and converts
$inside  = ExchangeRatesInTransaction::fromPdo($pdo);       // writes inside your own transaction
```

`fromPdo()` takes a `ClockInterface` as a second argument. Without one it uses UTC. It refuses a connection that is not `pdo_mysql` or does not use `PDO::ERRMODE_EXCEPTION`, or that changes the rows it reads, with `ExchangeRatesInvalidArgumentException`. Autocommit stays on, as in [section 9](#9-construction).

A code and a currency are accepted in any case and with spaces around them. A provider code is compared as its column compares it, so accents do not tell two codes apart. A `DateTimeImmutable` is moved to the time zone of the clock and stored to the second. With a zone that has summer time, the order of two moments inside the hour that comes twice is not kept.

### `ExchangeRates`

Reads only a rate that is enabled and not deleted, of a provider that is enabled and not deleted. With no provider given, the first such rate in the order of the providers answers. It writes nothing and works inside a transaction.

| Method | Answer |
|---|---|
| `currentRate(string $from, string $to, ?string $provider = null)` | The rate as a decimal string, or `null` |
| `rateAt(string $from, string $to, DateTimeImmutable $at, ?string $provider = null)` | The latest value at or before `$at`, of the first such provider that had one, or `null`. It reads the history, by the rows that answer current reads now |
| `convert(string $amount, string $from, string $to, ?string $provider = null, int $scale = 2, RoundingMode $rounding = RoundingMode::HalfAwayFromZero)` | A decimal string with `$scale` places |

- `convert()` computes the exact product and then rounds it ([ER-DEC-008](https://github.com/maatify-php/php-exchange-rates/blob/main/docs/decisions/ER-DEC-008-rounding.md)). `ConsumerRateQueryService::convert()` cuts instead, and stays as it is.
- A currency into itself is the amount rounded. No rate and no provider is looked up.
- The opposite pair is never computed.
- With no rate, `convert()` throws `ExchangeRatesNotFoundException`. When a rate exists but it or its provider is disabled, it throws `ExchangeRatesConflictException` instead, which says so.
- A provider code that does not exist is not found, in all three methods, except when `convert()` is given one currency twice; a deleted or disabled provider has no rate to read.

### `ExchangeRatesManager`

Every call is complete by itself: the package begins the transaction, commits it, rolls it back and starts again after a deadlock. Inside an open transaction it throws `ExchangeRatesTransactionException` before anything is written.

| Method | What it does |
|---|---|
| `addProvider(string $code, string $name, ?string $description = null)` | Adds a provider after the last one. The code of a live or a deleted provider is a conflict, and the message says which |
| `disableProvider(string $code)`, `enableProvider(string $code)` | Its rates stay; while disabled none is read |
| `deleteProvider(string $code)` | Soft delete |
| `restoreProvider(string $code)` | Brings it back disabled and last ([Restore](#restore)) |
| `setRate(string $provider, string $from, string $to, string $rate, ?DateTimeImmutable $recordedAt = null): RateUpdateResultEnum` | Adds the rate the first time, then follows [the current rate and its history](#the-current-rate-and-its-history). The current value without a moment is `CurrentConfirmed`, not a conflict |
| `disableRate(...)`, `enableRate(...)`, `deleteRate(...)`, `restoreRate(...)` | The same for one rate, named by `(string $provider, string $from, string $to)` |

| The case | What happens |
|---|---|
| The provider or the rate does not exist | `ExchangeRatesNotFoundException`, naming what is missing |
| `setRate()`, `disableProvider()`, `enableProvider()`, `disableRate()` or `enableRate()` on a deleted one | `ExchangeRatesConflictException`: restore it first |
| `deleteProvider()` or `deleteRate()` of a deleted one; `restore…()` of one that is not deleted; disabling a disabled one | Succeeds and changes nothing |
| `setRate()` of a disabled rate, or of an existing rate of a disabled provider | Saved; it stays disabled |
| `setRate()` of a new pair of a disabled provider | `ExchangeRatesConflictException` |
| `restoreRate()` of a rate of a deleted provider | `ExchangeRatesConflictException`: restore the provider first |
| `disableRate()`, `enableRate()` or `deleteRate()` of a rate, not deleted itself, of a deleted provider | Saved, as the services do; nothing of it is read |

### `ExchangeRatesInTransaction`

The same methods as `ExchangeRatesManager`, inside a transaction you begin and end. Without one it throws `ExchangeRatesTransactionException` (`ExchangeRatesNoTransactionException`). It commits nothing.

```php
$pdo->beginTransaction();
try {
    $inside->setRate('ECB', 'USD', 'EGP', '48.756');
    // your own writes
    $pdo->commit();
} catch (\Throwable $e) {
    // The database may have ended the transaction already, and then PDO has none to roll back.
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}
```

- When the package refuses a write with one of its own exceptions, that write alone is undone, and you may go on and commit your own work.
- When a `PDOException` or an exception of `maatify/php-persistence` comes out, roll the whole transaction back. The database may already have ended it, after a deadlock (1213) or, in MariaDB with `innodb_snapshot_isolation`, when a row changed after your transaction first read (1020). PDO may then report it open or closed, so ask `inTransaction()` before `rollBack()`, or the error of the rollback replaces the one that matters.
- A write decides from rows it locks, and reads the history it decides from with a lock, so a value that another process saved after your transaction began is not passed by.
- The locks stay until your transaction ends, and they reach further than the rows written. Adding a provider waits while you hold a rate of the last one. At `REPEATABLE READ`, the default, writes of other rates and providers can wait too, because the reads of the history lock ranges of its index; at `READ COMMITTED` they do not. An `addProvider()` or `restoreProvider()` of yours also holds the row of the provider that was last, so the writes of that provider wait at either level. A write that waits longer than `innodb_lock_wait_timeout` ends in a `PDOException`. So keep the transaction short, or begin it at `READ COMMITTED`.
- A write that changes the order (`addProvider()`, `restoreProvider()`) holds the lock on the order only while it writes. Another such write can then wait for your transaction while your next one waits for it; the lock times out after 5 seconds with `ExchangeRatesStorageException`.
- If the connection is lost while `commit()` runs, you do not know whether the transaction was saved. Read before you write again; the same holds for a call of `ExchangeRatesManager`.

---

## 1. Design Rules

### Independence guarantee
The package has **zero FK dependencies on host tables**.

- `base_currency_code` and `target_currency_code` are plain `CHAR(3)` ISO 4217 strings.
- The host is responsible for validating that a code exists in its `currencies` table before passing it to the package.
- No JOIN on host tables anywhere in the package.

### Rate convention
```
rate = how many target units equal 1 base unit
```
| base | target | rate | meaning |
|---|---|---|---|
| USD | EGP | 48.7500000000 | 1 USD = 48.75 EGP |
| EUR | USD | 1.0820000000 | 1 EUR = 1.082 USD |
| KWD | USD | 3.2600000000 | 1 KWD = 3.26 USD |

### Soft delete policy
- `deleted_at DATETIME NULL` — `NULL` = active, `NOT NULL` = soft-deleted
- Soft-deleted rows are excluded from all query defaults
- Pass `columnFilters['deleted' => 1]` to the management list to see deleted rows
- Hard delete is **not supported** — history integrity depends on `RESTRICT` FKs
- **Soft-deleted rates and providers cannot be reordered** — `updateDisplayOrder()` throws `ExchangeRatesNotFoundException` if the row is soft-deleted
- A soft-deleted row comes back with `restore()`; see [Restore](#restore)

### display_order — two scopes

| Table | Scope | Meaning |
|---|---|---|
| `maa_er_providers` | Global (no scope column) | Provider priority for consumer `null`-provider queries — lower = higher priority |
| `maa_er_rates` | Scoped to `provider_id` | Rate ordering within each provider |

Both are auto-assigned on create and on restore: the row takes the place after the last one.
Neither appears in any `CreateCommand` or `UpdateCommand`.
Both are updated via dedicated `updateDisplayOrder()` service calls only.

### Consumer provider priority (`providerId = null`)
When `ConsumerRateQueryService` is called with `providerId = null`, the query orders by:
```sql
ORDER BY p.display_order ASC, r.display_order ASC
```
The provider with the **lowest `display_order`** that has an active, non-deleted rate for the requested pair is used. Deactivated or soft-deleted providers are excluded via `INNER JOIN`.

### Soft delete + unique pair
A soft-deleted `(base, target, provider_id)` triple **cannot be recreated** — the `UNIQUE KEY` is not released on soft delete. Bring the existing row back with [`restore()`](#restore). This is intentional to preserve rate history integrity.

### The current rate and its history

The history of a rate is ordered by `recorded_at`, and of two values of one second the one written last comes after. The current rate, `maa_er_rates.rate`, is the value of the latest moment ([ER-DEC-005](https://github.com/maatify-php/php-exchange-rates/blob/main/docs/decisions/ER-DEC-005-which-rate-is-the-current-one.md)). So `updateRate()` answers with a `RateUpdateResultEnum`:

| The value sent | What is saved | Result |
|---|---|---|
| Without `recordedAt` | It becomes current, recorded at the later of the time of the clock and the latest moment | `CurrentChanged` |
| Without `recordedAt`, equal to the current value | Nothing: `ExchangeRatesConflictException` | |
| With a moment older than the latest one | Added to the history only | `HistoryOnly` |
| Another value, with a moment not older than the latest one | It becomes current and is added to the history | `CurrentChanged` |
| The current value, with a moment not older than the latest one | Added to the history as a confirmation | `CurrentConfirmed` |

- A value that changes nothing and is already in the history at its moment is not added again, so a script that runs twice does not grow the history.
- `recordedAt` may not be after the time of the clock. `RateCommandService` refuses it for `create()` and `updateRate()`; the repository does not check it. The two are compared as written, so give `recordedAt` in the time zone of the clock: a time copied from a source in another zone is off by the difference.
- A rate without any history takes the first value it is given, whatever its moment.
- The package repairs no data that did not come through it. A current rate that differs from its latest history row stays until a newer value arrives. A history moment that is still to come turns every dated value before it into `HistoryOnly`. An application that takes these rules to data an older version wrote looks for both while that version can write no value, and lets it write none before this one serves.

### Restore

`restore()` of a provider or a rate undoes a soft delete ([ER-DEC-006](https://github.com/maatify-php/php-exchange-rates/blob/main/docs/decisions/ER-DEC-006-restore.md)):

- The row comes back **inactive**, in the place after the last one, with its value and its history. Enable it with `updateStatus()` when its value may be used again.
- A rate of a deleted provider is refused with `ExchangeRatesConflictException`, also when the rate itself is not deleted. Restore the provider first: that restores none of its rates and deletes none.
- Otherwise a row that is not deleted stays as it is, and the call succeeds. A missing row is not found.

### Pages

`list()`, `listByRateId()` and `listByPair()` answer with the same shape:

```php
[
    'data'       => [/* the rows of this page, as DTOs */],
    'pagination' => ['page' => 1, 'per_page' => 20, 'total' => 205, 'filtered' => 40],
]
```

- `total` counts without the search and the filters, so for providers and rates it includes the deleted rows. `filtered` counts with the search and the filters, and leaves the deleted rows out unless the `deleted` filter asks for them. `listByRateId()` and `listByPair()` have no filters, so both count the same rows.
- A page number or a page size below 1 is read as 1. A page after the last one is empty and keeps its number.
- `RateHistoryQueryService::list()` gives at most 100 rows a page. The other lists have no upper limit, so the application sets one.
- Rows with the same place or the same moment are ordered by `id`, so a row is never repeated on the next page while the data stays the same.
- A provider, rate or history DTO serializes to JSON with its property names in snake_case, and a collection as the list of its items. `ConsumerRateDTO` is shown in [section 8](#8-consumer--rate).

### Filters and search

The `list()` methods of the three query services take a search text and column filters.

- A filter that is absent, `null` or a blank string is not applied. Keys that a list does not name are not read.
- A value a filter cannot use is refused with `ExchangeRatesInvalidArgumentException`, so a value is never read as another one. Each list names its filters and their values below.
- The search finds its text, without the spaces around it, anywhere in the columns it covers. Every character stands for itself, `%` and `_` included. A blank search is not applied.
- Text filters and the search compare as the columns do (`utf8mb4_unicode_ci`), so case and accents do not count.
- The PDO repositories check the filters. A query repository of your own must check them too.

| Kind of filter | Accepted |
|---|---|
| Id | A positive integer, or its digits without a sign or a leading zero |
| Flag | `0`, `1`, `'0'`, `'1'`, `false` or `true` |
| Text | A string or an integer |
| Moment | A real date and time as `Y-m-d H:i:s`; spaces around it are dropped |

### Financial precision
- All rate values are `DECIMAL(24,10)` in MySQL
- PHP: always `string` — **never** cast to `float`
- All arithmetic: `bcmath` with explicit scale
- Every value is checked before any `bcmath` call; see [Accepted input](#accepted-input)

---

## 2. Schema

### Run order (mandatory)
```
schema/01_providers.sql   →  maa_er_providers
schema/02_rates.sql       →  maa_er_rates
schema/03_rate_history.sql →  maa_er_rate_history
```

### `maa_er_providers`

| Column | Type | Notes |
|---|---|---|
| `id` | INT UNSIGNED AUTO_INCREMENT | PK |
| `name` | VARCHAR(100) | Human-readable label |
| `code` | VARCHAR(50) UNIQUE | Uppercase key — immutable after creation |
| `description` | TEXT NULL | Optional notes |
| `is_active` | TINYINT(1) DEFAULT 1 | Enabled / disabled |
| `display_order` | INT UNSIGNED DEFAULT 0 | Global priority — auto-assigned on create |
| `created_at` | DATETIME DEFAULT NOW | |
| `updated_at` | DATETIME NULL ON UPDATE | |
| `deleted_at` | DATETIME NULL | Soft delete |

### `maa_er_rates`

| Column | Type | Notes |
|---|---|---|
| `id` | INT UNSIGNED AUTO_INCREMENT | PK |
| `provider_id` | INT UNSIGNED | FK → `maa_er_providers.id` RESTRICT |
| `base_currency_code` | CHAR(3) | ISO 4217 — host-validated |
| `target_currency_code` | CHAR(3) | ISO 4217 — host-validated |
| `rate` | DECIMAL(24,10) | PHP: string + bcmath |
| `is_active` | TINYINT(1) DEFAULT 1 | |
| `display_order` | INT UNSIGNED DEFAULT 0 | Scoped to `provider_id` — auto-assigned on create |
| `created_at` | DATETIME DEFAULT NOW | |
| `updated_at` | DATETIME NULL ON UPDATE | |
| `deleted_at` | DATETIME NULL | Soft delete — does NOT release the UNIQUE KEY |

Unique key: `(base_currency_code, target_currency_code, provider_id)`

### `maa_er_rate_history`

| Column | Type | Notes |
|---|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT | PK — BIGINT for high-frequency scenarios |
| `rate_id` | INT UNSIGNED | FK → `maa_er_rates.id` RESTRICT |
| `provider_id` | INT UNSIGNED | Denormalised — FK → `maa_er_providers.id` RESTRICT |
| `base_currency_code` | CHAR(3) | Denormalised snapshot |
| `target_currency_code` | CHAR(3) | Denormalised snapshot |
| `rate` | DECIMAL(24,10) | The value at this moment |
| `recorded_at` | DATETIME | Provider publish time — **set by application**, not auto, and not after the time of the clock |
| `created_at` | DATETIME DEFAULT NOW | When written to DB |

> `recorded_at` is intentionally **not** `DEFAULT CURRENT_TIMESTAMP` to support bulk backfill with exact provider timestamps.

The index `(rate_id, recorded_at)` serves every new value, which reads the latest moment of its rate.

---

## 3. Exceptions

Three kinds of exception leave the package ([ER-DEC-003](https://github.com/maatify-php/php-exchange-rates/blob/main/docs/decisions/ER-DEC-003-exceptions-that-leave-the-package.md)):

- **Its own**, for every condition it knows. They implement `ExchangeRatesExceptionInterface` and are built on `maatify/exceptions`, so they are also `MaatifyException`.
- **Those of `maatify/php-persistence`**, unchanged, from the transactions, the ordering and the pages it runs. They implement `PhpPersistenceExceptionInterface` and are `MaatifyException` too. They mean that the database or the connection did not do what the package asked, for example `PaginationExecutionException` when a count cannot be read, so they are not answers to a wrong input.
- **`PDOException`**, unchanged, for a database failure it does not expect, such as a lost connection.

A value to be stored that a column cannot hold is refused before it reaches the database, and so is a currency code, a moment, an id filter or a flag that a read cannot use. A name and a search text to look up, and the code given to `getByCode()` or `findByCode()`, are only compared with what is stored, so one that nothing matches finds nothing.

### Answering from the type

| Class | Base type | HTTP status | Error code | Message may be shown |
|---|---|---|---|---|
| `ExchangeRatesInvalidArgumentException` | `InvalidArgumentMaatifyException` | 400 | `INVALID_ARGUMENT` | Yes |
| `ExchangeRatesNotFoundException` | `ResourceNotFoundMaatifyException` | 404 | `RESOURCE_NOT_FOUND` | Yes |
| `ExchangeRatesCodeAlreadyExistsException` | `GenericConflictMaatifyException` | 409 | `CONFLICT` | Yes |
| `ExchangeRatesConflictException` | `GenericConflictMaatifyException` | 409 | `CONFLICT` | Yes |
| `ExchangeRatesStorageException` | `SystemMaatifyException` | 500 | `EXCHANGE_RATES_STORAGE_FAILURE` | No |
| `ExchangeRatesTransactionException` | `SystemMaatifyException` | 500 | `EXCHANGE_RATES_TRANSACTION_ALREADY_OPEN` | No |
| `ExchangeRatesNoTransactionException`, a kind of `ExchangeRatesTransactionException` | `SystemMaatifyException` | 500 | `EXCHANGE_RATES_TRANSACTION_NOT_OPEN` | No |

```php
use Maatify\Exceptions\Exception\MaatifyException;

try {
    $rateCommandService->create($command);
} catch (MaatifyException $e) {
    $status  = $e->getHttpStatus();
    $message = $e->isSafe() ? $e->getMessage() : 'Internal error';
}
```

Catch `ExchangeRatesExceptionInterface` instead to handle this package alone. A refused value that a message repeats is cut to 64 characters and is always valid UTF-8.

### Exception reference

| Class | Named constructors | When thrown |
|---|---|---|
| `ExchangeRatesNotFoundException` | `withId(int, ?Throwable)` `withCode(string)` `withPair(string, string)` `withRateId(int)` `providerByCode(string)` `rateOfProvider(string, string, string)` `noRate(string, string)` | The record is missing or deleted; also a rate created for a provider that does not exist, and a conversion without a rate |
| `ExchangeRatesInvalidArgumentException` | `emptyField(string)` `invalidId(string)` `invalidText(string)` `invalidDecimal(string, string)` `invalidAmount(string)` `invalidCurrencyCode(string, string)` `sameCurrencyPair()` `rateMustBePositive(string)` `rateTooLarge(string, string)` `invalidDatetime(string, string)` `momentInTheFuture(string, string)` `fieldTooLong(string, int)` `fieldTooLarge(string, int)` `invalidScale(int, int)` `invalidFlag(string)` `connectionNotThrowing()` `connectionNotMySql(string)` `connectionRewritesRows()` | Invalid value in any command or input, or a connection a facade or a repository cannot use |
| `ExchangeRatesCodeAlreadyExistsException` | `withCode(string, ?Throwable)` `withPair(string, string, int, ?Throwable)` `ofDeletedProvider(string, ?Throwable)` | Duplicate provider code or duplicate pair and provider. The `PDOException` that proves it is the previous exception |
| `ExchangeRatesConflictException` | `providerIsDeleted(int)` `providerIsInactive(int)` `rateValueUnchanged(int)` `rateOfDeletedProvider(int, int)` `providerCodeIsDeleted(string)` `providerCodeIsDisabled(string)` `rateIsDisabled(string, string)` `rateOfCodeIsDeleted(string, string, string)` | The current state of the provider or the rate does not allow the change |
| `ExchangeRatesStorageException` | `orderIsBusy()` | Another write kept changing the display order for more than 5 seconds. Nothing was written, and `isRetryable()` is true |
| `ExchangeRatesTransactionException` | `alreadyOpen()` | A write was called while a transaction is open on the connection. Nothing was read or written |
| `ExchangeRatesNoTransactionException` | `noneIsOpen()` | A write of `ExchangeRatesInTransaction` was called without a transaction. Nothing was read or written |

### Accepted input

| Input | Rule |
|---|---|
| Provider name, code | Valid UTF-8, not blank, at most 100 and 50 characters |
| Provider description | Valid UTF-8, at most 65535 bytes |
| Currency code | Three letters; trimmed and made uppercase |
| Rate | Digits with up to 10 decimal places, above zero and below 100000000000000 |
| Amount in `convert()` | Digits, with decimal places if needed |
| Scale in `convert()` | 0 to `ConsumerRateQueryService::MAX_SCALE`, which is 1000 |
| Column filters of a `list()` | See [Filters and search](#filters-and-search) |
| `recordedAt`, `atDatetime` | A real date and time as `Y-m-d H:i:s`, from year 1 to 9999. No time zone takes part, so an hour that a zone skips once a year is accepted. A `recordedAt` after the time of the clock is refused by `RateCommandService` |

---

## 4. Writes, transactions and locks

### Who owns the transaction

The package does ([ER-DEC-004](https://github.com/maatify-php/php-exchange-rates/blob/main/docs/decisions/ER-DEC-004-the-package-owns-its-transactions.md)). Every method of `ProviderCommandService`, `RateCommandService` and `ExchangeRatesManager` is one complete write: it begins a transaction, commits it, and rolls it back when anything fails. The caller begins and commits nothing. A caller who owns the transaction uses [`ExchangeRatesInTransaction`](#exchangeratesintransaction).

A write called while a transaction is open on the same connection throws `ExchangeRatesTransactionException` before it reads or writes. Joining that transaction would report a change as saved while its owner can still roll it back. The queries have no such rule and run anywhere.

### Writes at the same time

| Write | Locks, in this order |
|---|---|
| Create a provider, move a provider, restore a provider | The order lock, then rows of `maa_er_providers` |
| Update, enable, disable or delete a provider | The row of the provider |
| Create a rate | The row of its provider |
| Update, enable, disable, delete or restore a rate | The row of its provider, then the row of the rate |
| Move a rate | The order lock, the row of its provider, then rows of `maa_er_rates` |

- A write decides from the rows it has locked, so a rate is not added to a provider that another process has just deleted or disabled, and two new rows never take the same place.
- When MySQL or MariaDB ends a deadlock by rolling a write back, that write starts again, up to three times. After that the `PDOException` leaves the package.
- The order lock is a named lock of the server (`GET_LOCK`), and its name holds the name of the database. A write waits up to 5 seconds for it, then throws `ExchangeRatesStorageException::orderIsBusy()`.
- The lock is given back after the write has ended. If that fails, the result of the write stands and the failure is not reported: the server frees the lock when the connection ends.
- A named lock belongs to one server. On a cluster that accepts writes on several servers, two of them can change the order at the same moment. The package is not verified there.

These rules hold for writes that go through the package. SQL run by hand does not take the order lock.

---

## 5. Management — Provider

### Commands

#### `CreateProviderCommand`
```php
new CreateProviderCommand(
    name:        'European Central Bank',  // string, max 100 chars
    code:        'ecb',                    // string → uppercased → 'ECB', max 50 chars — immutable
    description: 'Daily XML feed',         // ?string
)
```

#### `UpdateProviderCommand`
```php
new UpdateProviderCommand(
    id:          42,
    name:        'ECB Updated',
    description: null,
)
```
`code` is **not updatable** — it is the stable identity key.

### Interfaces

Every method of the two command repositories is one complete write and throws `ExchangeRatesTransactionException` inside an open transaction. An implementation of your own must keep both rules; see [section 4](#4-writes-transactions-and-locks).

#### `ProviderCommandRepositoryInterface`
| Method | Returns | Notes |
|---|---|---|
| `create(CreateProviderCommand)` | `int` | Auto-assigns `display_order` (global scope). Throws `ExchangeRatesCodeAlreadyExistsException` when the code is taken |
| `update(UpdateProviderCommand)` | `bool` | `true` when the provider has these values afterwards, `false` when it is missing or deleted |
| `updateStatus(int $id, bool $isActive)` | `bool` | `true` when the row has this status afterwards, `false` when it is missing or deleted |
| `updateDisplayOrder(int $id, int $displayOrder)` | `bool` | `true` when the place changed. A place below 1 means the start, one after the last means the end. Throws `ExchangeRatesNotFoundException` when the row is missing or deleted |
| `softDelete(int $id)` | `bool` | `false` when the row is missing or already deleted |
| `restore(int $id)` | `bool` | Undoes a soft delete; see [Restore](#restore). `false` when the row is missing |

#### `ProviderQueryRepositoryInterface`
| Method | Returns | Notes |
|---|---|---|
| `findById(int $id)` | `?ProviderDTO` | **Includes soft-deleted rows.** Returns `null` only when id does not exist. Caller must check `$dto->deletedAt`. |
| `findByCode(string $code)` | `?ProviderDTO` | Excludes soft-deleted. The code is trimmed and made uppercase, then compared as the column compares it |
| `list(int $page, int $perPage, ?string $globalSearch, array $columnFilters)` | `array` | See [Pages](#pages). Throws `ExchangeRatesInvalidArgumentException` for a filter it cannot use |

### DTOs

#### `ProviderDTO`
```php
$dto->id            // int
$dto->name          // string
$dto->code          // string
$dto->description   // ?string
$dto->isActive      // bool
$dto->displayOrder  // int
$dto->createdAt     // string 'Y-m-d H:i:s'
$dto->updatedAt     // ?string
$dto->deletedAt     // ?string — null means active
```

#### `ProviderListItemDTO`
```php
$dto->id            // int
$dto->name          // string
$dto->code          // string
$dto->isActive      // bool
$dto->displayOrder  // int
$dto->createdAt     // string
```

### Services

#### `ProviderCommandService`
```php
// Constructor — single dependency
public function __construct(
    private readonly ProviderCommandRepositoryInterface $commandRepo,
) {}
```

| Method | Throws | Notes |
|---|---|---|
| `create(CreateProviderCommand): int` | `ExchangeRatesCodeAlreadyExistsException` `ExchangeRatesStorageException` | Returns new id |
| `update(UpdateProviderCommand): void` | `ExchangeRatesNotFoundException` | Saving the stored values again succeeds |
| `updateStatus(int $id, bool $isActive): void` | `ExchangeRatesNotFoundException` | Setting the current status again succeeds |
| `updateDisplayOrder(int $id, int $displayOrder): void` | `ExchangeRatesNotFoundException` `ExchangeRatesStorageException` | |
| `softDelete(int $id): void` | `ExchangeRatesNotFoundException` | |
| `restore(int $id): void` | `ExchangeRatesNotFoundException` `ExchangeRatesStorageException` | See [Restore](#restore) |

#### `ProviderQueryService`
| Method | Throws | Notes |
|---|---|---|
| `getById(int $id): ProviderDTO` | `ExchangeRatesNotFoundException` | |
| `getByCode(string $code): ProviderDTO` | `ExchangeRatesNotFoundException` | The code is trimmed and made uppercase, then compared as the column compares it |
| `list(int $page, int $perPage, ?string $globalSearch = null, array $columnFilters = []): array` | `ExchangeRatesInvalidArgumentException` | For a filter that cannot be used; see [Filters and search](#filters-and-search) |

### Column filters for `list()`

| Key | Type | Behaviour |
|---|---|---|
| `name` | Text | The whole name, compared as the column compares it; spaces before it count |
| `code` | Text | The whole code; trimmed and made uppercase |
| `is_active` | Flag | Filter by status |
| `deleted` | Flag | `1` = show only deleted; `0` = exclude deleted (default) |

The search covers `name` and `code`. See [Filters and search](#filters-and-search).

---

## 6. Management — Rate

### Commands

#### `CreateRateCommand`
```php
new CreateRateCommand(
    providerId:         42,
    baseCurrencyCode:   'usd',            // → 'USD'
    targetCurrencyCode: 'egp',            // → 'EGP'
    rate:               '48.7500000000',  // decimal string — validated
    recordedAt:         null,             // ?string 'Y-m-d H:i:s' — defaults to the clock's time
)
```

`display_order` is **not** in this command — auto-assigned within `provider_id` scope.

#### `UpdateRateCommand`
```php
new UpdateRateCommand(
    id:         99,
    rate:       '49.2000000000',
    recordedAt: '2024-06-15 12:00:00',  // ?string — for backfill
    confirmsUnchanged: false,           // true: the current value without recordedAt is a confirmation
)
```

### Interfaces

#### `RateCommandRepositoryInterface`
| Method | Returns | Notes |
|---|---|---|
| `create(CreateRateCommand)` | `int` | Inserts the rate and its first history row. Throws `ExchangeRatesNotFoundException` when the provider does not exist, `ExchangeRatesConflictException` when it is deleted or inactive, and `ExchangeRatesCodeAlreadyExistsException` when it already has the pair |
| `updateRate(UpdateRateCommand)` | `?RateUpdateResultEnum` | Takes a new value by [the rules of the current rate](#the-current-rate-and-its-history). `null` when the rate is deleted; throws `ExchangeRatesNotFoundException` when it does not exist and `rateValueUnchanged` for the current value without a moment, unless the command says `confirmsUnchanged` |
| `updateStatus(int $id, bool $isActive)` | `bool` | `true` when the row has this status afterwards, `false` when it is missing or deleted |
| `updateDisplayOrder(int $id, int $displayOrder)` | `bool` | `true` when the place changed. A place below 1 means the start, one after the last means the end. Throws `ExchangeRatesNotFoundException` when the row is missing or deleted |
| `softDelete(int $id)` | `bool` | `false` when the row is missing or already deleted |
| `restore(int $id)` | `bool` | Undoes a soft delete; see [Restore](#restore). `false` when the row is missing; throws `rateOfDeletedProvider` when its provider is deleted |

#### `RateQueryRepositoryInterface`
| Method | Returns | Notes |
|---|---|---|
| `findById(int $id)` | `?RateDTO` | JOINs provider name/code. **Includes soft-deleted rows** |
| `list(int $page, int $perPage, ?string $globalSearch, array $columnFilters)` | `array` | See [Pages](#pages). Throws `ExchangeRatesInvalidArgumentException` for a filter it cannot use |

### DTOs

#### `RateDTO`
```php
$dto->id                  // int
$dto->providerId          // int
$dto->providerName        // string
$dto->providerCode        // string
$dto->baseCurrencyCode    // string
$dto->targetCurrencyCode  // string
$dto->rate                // string
$dto->isActive            // bool
$dto->displayOrder        // int
$dto->createdAt           // string 'Y-m-d H:i:s'
$dto->updatedAt           // ?string
$dto->deletedAt           // ?string — null means not deleted
```

#### `RateListItemDTO`
```php
$dto->id                  // int
$dto->providerId          // int
$dto->providerName        // string
$dto->baseCurrencyCode    // string
$dto->targetCurrencyCode  // string
$dto->rate                // string
$dto->isActive            // bool
$dto->displayOrder        // int
```

`ProviderCollectionDTO`, `RateCollectionDTO` and `RateHistoryCollectionDTO` hold a list of items, iterate it and serialize as it. No method of the package returns them.

### Services

#### `RateCommandService`
| Method | Throws | Notes |
|---|---|---|
| `create(CreateRateCommand): int` | `ExchangeRatesInvalidArgumentException` `ExchangeRatesNotFoundException` `ExchangeRatesConflictException` `ExchangeRatesCodeAlreadyExistsException` | The provider must exist, be active and not be deleted. `recordedAt` may not be after the time of the clock |
| `updateRate(UpdateRateCommand): RateUpdateResultEnum` | `ExchangeRatesInvalidArgumentException` `ExchangeRatesNotFoundException` `ExchangeRatesConflictException` | See [the rules of the current rate](#the-current-rate-and-its-history). A deleted rate is not found, whatever value is sent |
| `updateStatus(int $id, bool $isActive): void` | `ExchangeRatesNotFoundException` | Setting the current status again succeeds |
| `updateDisplayOrder(int $id, int $displayOrder): void` | `ExchangeRatesNotFoundException` `ExchangeRatesStorageException` | |
| `softDelete(int $id): void` | `ExchangeRatesNotFoundException` | |
| `restore(int $id): void` | `ExchangeRatesNotFoundException` `ExchangeRatesConflictException` | See [Restore](#restore) |

#### `RateQueryService`
| Method | Throws | Notes |
|---|---|---|
| `getById(int $id): RateDTO` | `ExchangeRatesNotFoundException` | Includes soft-deleted rows, with the name and code of the provider |
| `list(int $page, int $perPage, ?string $globalSearch = null, array $columnFilters = []): array` | `ExchangeRatesInvalidArgumentException` | `RateListItemDTO` rows; see [Pages](#pages) and the filters below |

### Column filters for `list()`

| Key | Type | Behaviour |
|---|---|---|
| `provider_id` | Id | Filter by provider |
| `is_active` | Flag | Filter by status |
| `base_currency_code` | Text | The whole code; trimmed and made uppercase |
| `deleted` | Flag | Soft-delete filter (default: exclude deleted) |

The search covers `base_currency_code` and `target_currency_code`. See [Filters and search](#filters-and-search).

---

## 7. Management — RateHistory

Read-only. Written automatically by `PdoRateCommandRepository`.

### `RateHistoryQueryService`

| Method | Throws | Notes |
|---|---|---|
| `listByRateId(int $rateId, int $page = 1, int $perPage = 20): array` | — | Ordered by `recorded_at DESC`, then `id DESC`. See [Pages](#pages) |
| `list(int $page, int $perPage, ?string $globalSearch, array $columnFilters): array` | `ExchangeRatesInvalidArgumentException` | The whole history, at most 100 rows a page. Same order. Throws for a filter that cannot be used |
| `listByPair(string, string, int, int, ?int): array` | `ExchangeRatesInvalidArgumentException` | All providers unless scoped. Same order. Throws when a code is not a currency code |
| `findRateAt(string, string, string, ?int): ?string` | `ExchangeRatesInvalidArgumentException` | Validates the codes and the moment; see [Accepted input](#accepted-input). Of two values of one second, the one written last |

### Column filters for `list()`

| Key | Type | Behaviour |
|---|---|---|
| `id` | Id | One history row |
| `rate_id` | Id | The history of one rate |
| `provider_id` | Id | The history of one provider |
| `base_currency_code`, `target_currency_code` | Text | The whole code; trimmed and made uppercase |
| `recorded_from`, `recorded_to` | Moment | `recorded_at` from, and up to, this moment; both included |

The search covers `base_currency_code` and `target_currency_code`. See [Filters and search](#filters-and-search).

### `RateHistoryQueryRepositoryInterface`

`PdoRateHistoryQueryRepository` implements it. The service checks only the moment of `findRateAt()`, so an implementation of your own checks what else it takes.

| Method | Returns |
|---|---|
| `listByRateId(int $rateId, int $page, int $perPage)` | `array`; see [Pages](#pages) |
| `list(int $page, int $perPage, ?string $globalSearch, array $columnFilters)` | `array`; see [Pages](#pages) |
| `listByPair(string $base, string $target, int $page, int $perPage, ?int $providerId)` | `array`; see [Pages](#pages) |
| `findRateAt(string $base, string $target, string $atDatetime, ?int $providerId)` | The value at or before the moment, or `null` |

### `RateHistoryWriter`
`Maatify\ExchangeRates\RateHistory\Management\Repository\Pdo\RateHistoryWriter`

Writes the history rows. **Not a public service** — called only by `PdoRateCommandRepository`. Give it the connection of that repository, so the history row is saved in the same transaction as the rate.

| Method | Signature | Notes |
|---|---|---|
| `write` | `(int $rateId, int $providerId, string $baseCode, string $targetCode, string $rate, ?string $recordedAt): int` | `recordedAt` defaults to the time of the injected `ClockInterface` |

### `RateHistoryListItemDTO`
```php
$dto->id                   // int
$dto->rateId               // int
$dto->providerId           // int
$dto->providerName         // string
$dto->baseCurrencyCode     // string
$dto->targetCurrencyCode   // string
$dto->rate                 // string
$dto->recordedAt           // string
$dto->createdAt            // string
```

---

## 8. Consumer — Rate

Exposes **only active, non-deleted rates** from **active, non-deleted providers**.

### `ConsumerRateQueryService` — primary public API

#### `currentRate()`
```php
$rate = $service->currentRate(
    baseCurrencyCode:   'USD',
    targetCurrencyCode: 'EGP',
    providerId:         null,  // null = first active provider by p.display_order ASC
);
// Returns: '48.7500000000' or null
// Throws: ExchangeRatesInvalidArgumentException — if a code is not a currency code
```

#### `convert()`
```php
$egp = $service->convert(
    amount:             '100.00',
    baseCurrencyCode:   'USD',
    targetCurrencyCode: 'EGP',
    providerId:         null,
    scale:              2,
);
// Returns: '4875.00' or null
// Throws: ExchangeRatesInvalidArgumentException — if the amount, the scale or a currency code is invalid
```

Uses `bcmul($amount, $rate, $scale)` — never float multiplication. The product is cut at the scale; `ExchangeRates::convert()` rounds instead.

#### `ConsumerRateQueryRepositoryInterface`

| Method | Returns |
|---|---|
| `findCurrentRate(string $base, string $target, ?int $providerId)` | The rate as a numeric string, or `null` |
| `listActiveForBase(string $base, ?int $providerId)` | `ConsumerRateCollectionDTO` |

The service hands the currency codes on. An implementation takes them by the rule of [Accepted input](#accepted-input) and refuses another text with `ExchangeRatesInvalidArgumentException`.

#### `PdoConsumerRateQueryRepository`

Beside its interface it has two reads that `ExchangeRates` uses:

| Method | Returns |
|---|---|
| `findRateAt(string $base, string $target, string $moment, ?int $providerId)` | The value at a moment (`Y-m-d H:i:s`) of the first usable rate that had one, or `null` |
| `findPairRate(string $base, string $target, ?int $providerId)` | `['rate' => …, 'isUsable' => bool]` in one read: the first usable rate, or one that is disabled when there is no usable one, or `null` when the pair has none |

#### `activeRatesForBase()`

Returns a `ConsumerRateCollectionDTO`, which iterates `ConsumerRateDTO` items and serializes as their list. Throws `ExchangeRatesInvalidArgumentException` when the code is not a currency code.

```php
$collection = $service->activeRatesForBase('USD', null);

foreach ($collection as $dto) {
    echo $dto->targetCurrencyCode;  // 'EGP', 'EUR' ...
    echo $dto->rate;                // '48.7500000000'
    echo $dto->providerId;          // internal use — not in JSON output
}
```

### `ConsumerRateDTO`
```php
// Properties
$dto->baseCurrencyCode    // string
$dto->targetCurrencyCode  // string
$dto->rate                // string
$dto->providerId          // int — internal only

// jsonSerialize() output (providerId intentionally excluded)
{
  "base_currency_code":   "USD",
  "target_currency_code": "EGP",
  "rate":                 "48.7500000000"
}
```

---

## 9. Construction

The package ships no container configuration. Use a [facade](#facades), build the services directly, or wire the same classes in the application's own container.

The connection must use `PDO::ERRMODE_EXCEPTION`, the default of PHP. In another mode a write would not notice a silent failure. Autocommit stays on, the default of MySQL and MariaDB: with it off, a read opens a transaction by itself, later reads keep seeing its data until a commit, and a write that owns its transaction is refused.

The repositories read their rows by column name and take a `NULL` for "not deleted", so `PDO::ATTR_CASE`, `PDO::ATTR_ORACLE_NULLS` and `PDO::ATTR_FETCH_TABLE_NAMES` stay at their defaults. Every PDO repository, and so every facade, refuses a connection that keeps errors silent or only warns of them, or has `CASE_UPPER`, `NULL_TO_STRING` or table names, when it is built. The check runs then, so do not change these settings afterwards.

```php
use Maatify\ExchangeRates\Provider\Management\Repository\Pdo\{PdoProviderCommandRepository, PdoProviderQueryRepository};
use Maatify\ExchangeRates\Provider\Management\Service\{ProviderCommandService, ProviderQueryService};
use Maatify\ExchangeRates\Rate\Consumer\Repository\Pdo\PdoConsumerRateQueryRepository;
use Maatify\ExchangeRates\Rate\Consumer\Service\ConsumerRateQueryService;
use Maatify\ExchangeRates\Rate\Management\Repository\Pdo\{PdoRateCommandRepository, PdoRateQueryRepository};
use Maatify\ExchangeRates\Rate\Management\Service\{RateCommandService, RateQueryService};
use Maatify\ExchangeRates\RateHistory\Management\Repository\Pdo\{PdoRateHistoryQueryRepository, RateHistoryWriter};
use Maatify\ExchangeRates\RateHistory\Management\Service\RateHistoryQueryService;
use Maatify\SharedCommon\Infrastructure\SystemClock;

$clock = new SystemClock(new DateTimeZone('UTC')); // or the application's own ClockInterface

$providerCommandService = new ProviderCommandService(new PdoProviderCommandRepository($pdo, $clock));
$providerQueryService   = new ProviderQueryService(new PdoProviderQueryRepository($pdo));

$rateCommandService = new RateCommandService(new PdoRateCommandRepository($pdo, new RateHistoryWriter($pdo, $clock), $clock), $clock);
$rateQueryService   = new RateQueryService(new PdoRateQueryRepository($pdo));

$consumerRateQueryService = new ConsumerRateQueryService(new PdoConsumerRateQueryRepository($pdo));
$rateHistoryQueryService  = new RateHistoryQueryService(new PdoRateHistoryQueryRepository($pdo));
```

### Wiring summary

The two PDO command repositories also take an optional last argument of an internal type, which the facades pass so that a write joins their transaction. An application leaves it out.

| Contract or service | Implementation | Dependencies |
|---|---|---|
| `ProviderCommandRepositoryInterface` | `PdoProviderCommandRepository` | `PDO`, `ClockInterface` |
| `ProviderQueryRepositoryInterface` | `PdoProviderQueryRepository` | `PDO` |
| `ProviderCommandService` | — | `ProviderCommandRepositoryInterface` |
| `ProviderQueryService` | — | `ProviderQueryRepositoryInterface` |
| `RateCommandRepositoryInterface` | `PdoRateCommandRepository` | `PDO`, `RateHistoryWriter`, `ClockInterface` |
| `RateQueryRepositoryInterface` | `PdoRateQueryRepository` | `PDO` |
| `RateCommandService` | — | `RateCommandRepositoryInterface`, `ClockInterface` |
| `RateQueryService` | — | `RateQueryRepositoryInterface` |
| `RateHistoryQueryRepositoryInterface` | `PdoRateHistoryQueryRepository` | `PDO` |
| `RateHistoryQueryService` | — | `RateHistoryQueryRepositoryInterface` |
| `ConsumerRateQueryRepositoryInterface` | `PdoConsumerRateQueryRepository` | `PDO` |
| `ConsumerRateQueryService` | — | `ConsumerRateQueryRepositoryInterface` |

---

## 10. Financial Rules

| Rule | Detail |
|---|---|
| Storage type | `DECIMAL(24,10)` in MySQL |
| PHP type | `string` — always |
| Arithmetic | `bcmath` — always |
| Scale for `convert()` | Caller-specified, `0` to `1000`, default `2` |
| Scale for `bccomp` | `10` (full rate precision) |
| Validation | [Accepted input](#accepted-input) — checked before any bcmath call |
| Float | **Never** |

---

## 11. Extension Guide

### Backfill historical rates from a provider feed

A pair is created once; every other value of it is an update. The rows may come in any order: the current rate ends as the value of the latest moment.

```php
// $rows: the values of one pair, each with the moment the provider published it
$first  = array_shift($rows);
$rateId = $rateCommandService->create(
    new CreateRateCommand(
        providerId:         $providerId,
        baseCurrencyCode:   'USD',
        targetCurrencyCode: 'EGP',
        rate:               $first['rate'],
        recordedAt:         $first['published_at'],  // exact provider timestamp
    )
);

foreach ($rows as $row) {
    $rateCommandService->updateRate(new UpdateRateCommand($rateId, $row['rate'], $row['published_at']));
}
```

### Update rate from a live feed (cron)

```php
$result = $rateCommandService->updateRate(
    new UpdateRateCommand(
        id:         $rateId,
        rate:       $latestRate,
        recordedAt: $publishedAt,  // 'Y-m-d H:i:s' from the feed; leave it out to use the clock
    )
);

if ($result === RateUpdateResultEnum::HistoryOnly) {
    // The feed sent an older value than the one stored. The current rate did not change.
}
```

### Swap the rate repository (e.g. add Redis cache layer)

```php
// MyCachedRateRepository implements ConsumerRateQueryRepositoryInterface
$consumerRateQueryService = new ConsumerRateQueryService(new MyCachedRateRepository($redis, $pdo));
```

`findCurrentRate()` must return the rate as a numeric string, such as `'48.7500000000'`, or `null` when there is none. A value read back from a cache is only a `string` until it is checked.

---

## 12. Consumer workflow

```text
Host input → facade or service → transaction and locks of a write → tables of the package → result
```

1. **Input.** The application gives a provider code, two currency codes, a rate as a string and, for a value from a feed, the moment the provider published it. It checks its own permissions first, and that the currency codes are its own.
2. **Write.** `ExchangeRatesManager::setRate()`, or `RateCommandService`, validates the input, then runs one transaction: it locks the provider, decides from the stored rows, and writes the rate and its history.
3. **Result.** `setRate()` and `updateRate()` return a `RateUpdateResultEnum`, which says what the call did with the value. A refused write throws; [Exceptions](#3-exceptions) lists what and when.
4. **Read.** `ExchangeRates` reads and converts with the enabled rates. The `Management/` query services list, filter and count for the application's own screens.

Runnable versions are in [`examples/`](examples/), and the [Usage Guide](docs/guides/USAGE_GUIDE.md) walks through them.

---

*The error codes `EXCHANGE_RATES_STORAGE_FAILURE` and `EXCHANGE_RATES_TRANSACTION_ALREADY_OPEN` are the cases `StorageFailure` and `TransactionAlreadyOpen` of `Enum\ExchangeRatesErrorCodeEnum`, and `EXCHANGE_RATES_TRANSACTION_NOT_OPEN` is its case `TransactionNotOpen`. `getValue()` gives the code of a case. This reference covers the complete public API of `maatify/php-exchange-rates`.*
*For changes between versions, see `CHANGELOG.md`.*
