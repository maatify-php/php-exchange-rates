# ER-DEC-007 — Three Public Facades, Reading Apart From Writing

- **Decision ID:** `ER-DEC-007`
- **Title:** Three Public Facades, Reading Apart From Writing
- **Status:** `ACTIVE`
- **Date:** `2026-12-31`
- **Decision Authority / Deciders:** Owner
- **Scope / Concern:** The public entry points of the package and who owns the transaction of a write made through them
- **Canonical Contract / Current Owner:** [Package Reference: Facades](../../EXCHANGE_RATES_PACKAGE_REFERENCE.md#facades)
- **Supersedes:** None
- **Superseded By:** None

## Context

A first script needed a dozen classes and worked with numeric ids. [ER-DEC-004](ER-DEC-004-the-package-owns-its-transactions.md) left a caller who wants to own the transaction without a way to do it.

## Decision

1. `ExchangeRates` reads and converts, and writes nothing.
2. `ExchangeRatesManager` writes by the code of a provider and the currencies of a pair. Every call is complete by itself. Inside a transaction that is already open it is refused before anything is written.
3. `ExchangeRatesInTransaction` offers the same writes inside a transaction the caller begins and ends. It commits nothing and refuses to run without one. When the package refuses a write with one of its own exceptions, that write alone is undone. After a `PDOException` or an exception of `maatify/php-persistence` the caller rolls the whole transaction back.
4. No facade works both ways.
5. The facades do not repeat the rules of the services: every write goes through a command service, and `currentRate()` through the consumer service. The rounded conversion and the rate at a moment are the reading facade's own; the conversion reads the rate and its state in one statement, which the consumer service's current rate also uses.

### Owner Wording

On 2026-12-29 the Owner said:

> طب شوف الصح مع المعايير بتوفير واجهه للمستهلك اللي معندوش خبره اساساً ولو عايز تزود واجهة للمحترف انا معنديش مانع

Translation: "Then see what is right by the standards, offering an interface for the consumer who has no experience at all, and if you want to add an interface for the professional I have no objection."

The three facades and the cases of a beginner were part of the extraction plan of the package, which the Owner approved the same day.

## Rationale

This section and Consequences explain the decision. They are not the Owner's words.

A transaction of the caller can have read data before the write starts. At the default isolation level a plain read then shows that older data, and a rule that decides from it would let a value that arrived late pass a newer one. So inside a transaction of the caller, the rows and the history a write decides from are read with a lock.

## Consequences

- A write in a transaction of the caller holds its locks until that transaction ends. At `REPEATABLE READ` writes of other rates and providers can wait for them too.
- A rate that exists but is disabled is a conflict, not "not found", as [ER-DEC-003](ER-DEC-003-exceptions-that-leave-the-package.md) reserves that answer for a missing or deleted record.
- With `innodb_snapshot_isolation` on, MariaDB can refuse such a locking read with error 1020 instead of showing the newer row. It is a `PDOException`, and the caller rolls back and tries again.
- `RateUpdateResultEnum::CurrentConfirmed` also answers a value equal to the current one without a moment, through `setRate()`. `updateRate()` of the service keeps its conflict.
