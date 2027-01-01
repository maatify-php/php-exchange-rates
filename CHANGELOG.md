# Changelog — maatify/php-exchange-rates

All notable changes to this package will be documented here.

---

## [1.0.0] — Unreleased

### Added
- `maa_er_providers` table — rate data sources (ECB, Fixer, Manual, custom)
- `maa_er_rates` table — current rate per (pair, provider) with display_order
- `maa_er_rate_history` table — append-only archive, supports backfill via `recorded_at`
- `Provider\Management` — full CRUD with soft delete and status toggle
- `Rate\Management` — full CRUD with history archiving on every rate change
- `RateHistory\Management` — paginated history by rate_id or pair, point-in-time lookup
- `Rate\Consumer` — `currentRate()`, `convert()` (bcmath), `activeRatesForBase()`
- display_order auto-assign and shift, for the providers and within each provider's rates
- `RateHistoryWriter` — writes the history rows
- PHPStan level max, zero suppressions
- Package-owned unit tests, and integration tests on a temporary MariaDB server (`composer test`)
- The package's own CI workflow, code style, and checks at the latest and lowest supported dependencies
- `restore()` for providers and rates: a soft-deleted row comes back inactive and last, with its value and history
- `RateUpdateResultEnum`: what `updateRate()` did with the value
- Three facades ([ER-DEC-007](https://github.com/maatify-php/php-exchange-rates/blob/main/docs/decisions/ER-DEC-007-public-facades.md)): `ExchangeRates` reads and converts, `ExchangeRatesManager` writes by codes and pairs, `ExchangeRatesInTransaction` writes inside a transaction of the caller
- `ExchangeRates::convert()` rounds its result ([ER-DEC-008](https://github.com/maatify-php/php-exchange-rates/blob/main/docs/decisions/ER-DEC-008-rounding.md)); `ConsumerRateQueryService::convert()` keeps cutting
- `UpdateRateCommand` takes `confirmsUnchanged`, `PdoConsumerRateQueryRepository` has `findRateAt()` and `findPairRate()`, and `ExchangeRatesNoTransactionException` with the code `EXCHANGE_RATES_TRANSACTION_NOT_OPEN`. The two PDO command repositories take an optional last argument of an internal type
- A Usage Guide, runnable examples, `llms.txt` and the Consumer Verification Harness
- The release verification commands `composer verify:release-artifact` and `composer verify:published-artifact`, and a workflow that runs the first on a commit of `main`

### Changed
- **The current rate is the value of the latest `recorded_at`.** A value with an older moment is added to the history and no longer replaces the current rate. A value without a moment becomes current, recorded no earlier than the latest one.
- `updateRate()` returns a `RateUpdateResultEnum` instead of nothing (`RateCommandRepositoryInterface::updateRate()`: `?RateUpdateResultEnum` instead of `bool`). The current value with a moment is recorded as a confirmation instead of being refused. Without a moment it stays a conflict.
- A `recordedAt` after the time of the clock is refused by `create()` and `updateRate()`, so `RateCommandService` takes a `ClockInterface` beside the command repository.
- `RateCommandRepositoryInterface` and `ProviderCommandRepositoryInterface` require `restore()`.
- The message of a write refused inside an open transaction also names `ExchangeRatesInTransaction`, and `ExchangeRatesTransactionException` is no longer `final`.
- The history index by rate is `(rate_id, recorded_at)`.
- Every write owns its transaction. Calling one inside an open transaction throws `ExchangeRatesTransactionException` before anything is written. Some writes joined that transaction before, and others ended in a `PDOException`.
- Transactions, display order and pages run on `maatify/php-persistence` `^1.1`, a new requirement.
- `PdoProviderCommandRepository` and `PdoRateCommandRepository` no longer take a `ScopedOrderingManager`, and `RateCommandService` no longer takes one either.
- `RateCommandRepositoryInterface::create()` checks itself that the provider exists, is active and is not deleted. The service did it before.
- A `list()` filter that cannot be used is refused with `ExchangeRatesInvalidArgumentException` instead of being ignored or read as another value. A blank filter is not applied, in every list. A moment filter takes `Y-m-d H:i:s` only, so a date without a time is refused. The provider `code` filter and the rate `base_currency_code` filter are trimmed. `ExchangeRatesInvalidArgumentException::invalidFlag()` is new.
- The reads of `ConsumerRateQueryService`, `RateHistoryQueryService::listByPair()` and `findRateAt()`, and their PDO repositories, take a currency code by the rule of the writes: three letters, trimmed and made uppercase. Another text is refused with `ExchangeRatesInvalidArgumentException` instead of being compared as it is.
- A page number or a page size below 1 is read as 1. It was a database error, or a page without rows.
- A count that cannot be read is a `PaginationExecutionException` of `maatify/php-persistence`. `ExchangeRatesStorageException::countFailed()` is gone, and `orderIsBusy()` is new.
- The package is `maatify/php-exchange-rates`, licensed under the Maatify Proprietary License instead of MIT.
- Exceptions are built on `maatify/exceptions`, and their type carries the HTTP status.
- Saving the name, the description or the status that is already stored succeeds. Sending the value a rate already has stays a conflict. "Not found" is reported only for a missing or deleted row.
- `RateCommandRepositoryInterface`: `updateRate()` throws the conflict for an equal value itself, and `create()` reports a missing provider as "not found".
- A moment in year 0 is refused.
- `convert()` accepts a scale up to 1000 (`ConsumerRateQueryService::MAX_SCALE`). A larger one was accepted before.
- PHP 8.4 is the lowest supported version, and `ext-pdo_mysql` is a declared requirement.
- `ConsumerRateQueryRepositoryInterface::findCurrentRate()` documents its result as a numeric string. This matches the `DECIMAL` column it reads.
- Final names before the first release: `Admin\{Provider,Rate,RateHistory}` are `{Provider,Rate,RateHistory}\Management`, `Customer\Rate` is `Rate\Consumer`, and the `CustomerRate*` types are `ConsumerRate*`. Repository contracts are in `Repository`, and their PDO classes in `Repository\Pdo`.
- `EXCHANGE_RATES_MODULE_REFERENCE.md` is `EXCHANGE_RATES_PACKAGE_REFERENCE.md`.

### Removed
- `ExchangeRatesBindings` and the PHP-DI suggestion. The application wires the package in its own container.
- `Shared\Infrastructure\Persistence\Support\ScopedOrderingManager`, replaced by the one of `maatify/php-persistence`.
- `RateQueryRepositoryInterface::findRawById()`, which only the package used.

### Fixed
- Providers or rates created or moved at the same moment no longer share a place.
- A rate is no longer added to a provider that another connection deleted or disabled at the same moment.
- A value or a move sent at the same moment as another works from the stored row, so it is compared with what the other write saved and a deleted row does not move.
- A write that meets a deadlock starts again, up to three times, instead of failing at once.
- A history list no longer repeats rows on the next page when many rows have the same moment.
- Updating a deleted rate with its own value reports "not found", not a conflict.
- A rate for a provider that does not exist reports "not found", not a taken pair. Only a duplicate key is reported as a duplicate.
- A rate too large for its column, a description too long for it, text that is not UTF-8, a moment before year 0, a line break after a number, and a scale the number library cannot use are refused as invalid input instead of ending in a database error or a `ValueError`.
- A publish time inside the hour that PHP's time zone skips once a year is accepted.
- A value that arrives late no longer replaces a newer current rate.
- A soft-deleted rate or provider can be brought back. Its pair or code stayed taken with no way to use it again.
- `findRateAt()` answers the last written of two values of one second.
- `recorded_from` and `recorded_to` of the history list are checked, and so is the moment `findRateAt()` of both repositories takes. An invalid date gave wrong rows on MariaDB and a `PDOException` on MySQL.
- A list filter such as the id `1.9` or the flag `'true'` no longer turns into another id or the opposite flag.
- The search of the lists takes `%` and `_` as text. It matched them as wildcards.
- A connection with `PDO::CASE_UPPER` or table names in its column names wrote history rows with empty currency codes and passed over deleted rows, and with `PDO::NULL_TO_STRING` every row read as deleted. Each PDO repository now refuses such a connection (`ExchangeRatesInvalidArgumentException::connectionRewritesRows()`).
- A write through a command repository built on a connection that does not throw could save a rate without its history row. Each PDO repository now refuses that connection, as the facades did.
- A consumer read, `listByPair()` or `findRateAt()` for a text such as `ÚSD` no longer answers with the rate of `USD`, and one for a code with a space before it finds its rate.
