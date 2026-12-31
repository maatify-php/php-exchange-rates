# ER-DEC-003 — Exceptions That Leave the Package

- **Decision ID:** `ER-DEC-003`
- **Title:** Exceptions That Leave the Package
- **Status:** `ACTIVE`
- **Date:** `2026-12-29`
- **Decision Authority / Deciders:** Owner
- **Scope / Concern:** Public failure contract
- **Canonical Contract / Current Owner:** [Package Reference §3](../../EXCHANGE_RATES_PACKAGE_REFERENCE.md#3-exceptions)
- **Supersedes:** None
- **Superseded By:** None

## Context

The exceptions of the package extended PHP's `\RuntimeException`, so an application could not tell a wrong input from a missing record without naming each class. Some known conditions left the package as a raw database error or as an error of PHP's number library, and some were reported as another condition. The [Package Building Standard](../php-engineering-standards/standards/packages/PACKAGE_BUILDING_STANDARD.md) §§2 and 7 requires the `maatify/exceptions` hierarchy, asks each package to document what it wraps and what it lets through, and forbids blind wrapping.

## Decision

Only three kinds of exception leave the package:

1. **Its own.** Every condition the package knows is an `ExchangeRatesExceptionInterface` built on the matching type of `maatify/exceptions`. The type decides the answer: invalid input is 400, a missing or deleted record is 404, a conflict with stored data is 409, and an unusable answer of the storage is 500 without details.
2. **Those of `maatify/php-persistence`**, unchanged, from the operations that use it.
3. **`PDOException`**, unchanged, for a database failure the package does not expect. It is the only general exception that is allowed.

No other general exception leaves the package, and input that the database would refuse is refused before it gets there.

### Owner Wording

On 2026-12-29 the Owner asked whether this is the rule:

> الاكسبشنات لازم بتاعتنا مينفعش اي اكسبشن عام الا لو جاي من البرسستنس او اللي مسموح بيه فقط ؟

Translation: "The exceptions must be ours; no general exception is acceptable unless it comes from the persistence package or is explicitly allowed?"

The list above was then put into the plan the Owner approved the same day, with `PDOException` named as the one allowed general exception. Asked about the answers of an application, the Owner added:

> المفروض اننا شغالين بنوع معين في الاكسبشن ومقيدين بماتيفاي اكسبشن
> واكيد ٥٠٠ غلط بس لازم كل حاجه يكون ردها صح

Translation: "We are supposed to work with a specific kind of exception and are bound to Maatify exceptions. A 500 is certainly wrong, but everything must have the right answer."

## Rationale

This section and Consequences explain the decision. They are not the Owner's words.

One hierarchy lets an application answer every refusal from its type, without a list of classes. `PDOException` stays as it is because the package cannot classify a failure it does not expect, and a wrapper would only hide the cause.

## Consequences

- Of the driver codes, only `1062` is reported as a duplicate and only `1452` as a missing provider. Any other constraint failure stays a `PDOException`. A provider id larger than the column can hold is a missing provider too, and is reported without asking the database.
- "Not found" is reported only when the row is missing or deleted. Saving the name, the description or the status that is already stored succeeds. Sending the value a rate already has stays a conflict.
- A unit test of the source refuses the usual ways to create a general exception in `src/`, or to read the time outside `ClockInterface`.
- Two caller mistakes still end in a `PDOException` when this decision is recorded: a page number or size below its lowest value, and a write that opens its own transaction inside one of the caller. The Package Reference names them until they are closed.
- Later note, 2026-12-29: both mistakes are closed, and a missing provider is found in another way. The Consequences of [ER-DEC-004](ER-DEC-004-the-package-owns-its-transactions.md) say how.
