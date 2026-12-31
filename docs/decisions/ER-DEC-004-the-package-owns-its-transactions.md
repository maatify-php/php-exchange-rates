# ER-DEC-004 — The Package Owns Its Transactions

- **Decision ID:** `ER-DEC-004`
- **Title:** The Package Owns Its Transactions
- **Status:** `ACTIVE`
- **Date:** `2026-12-29`
- **Decision Authority / Deciders:** Owner
- **Scope / Concern:** Transaction owner of the public writes
- **Canonical Contract / Current Owner:** [Package Reference §4](../../EXCHANGE_RATES_PACKAGE_REFERENCE.md#4-writes-transactions-and-locks)
- **Supersedes:** None
- **Superseded By:** None

## Context

Some writes of the package opened a transaction of their own and failed with a raw `PDOException` inside one of the caller. Others silently joined the caller's transaction, so they reported success for a change its owner could still roll back. The caller had to know which was which. The [Package Building Standard](../php-engineering-standards/standards/packages/PACKAGE_BUILDING_STANDARD.md) §25 asks each package to state who owns the transaction.

## Decision

1. Every write of the current services is complete by itself. The package begins the transaction, commits it, and rolls it back when anything fails.
2. Such a write refuses to run inside a transaction the caller opened. It throws one of the package's own exceptions before it writes anything.
3. A caller who wants to own the transaction gets a separate public interface for it. No interface works both ways.

### Owner Wording

On 2026-12-29 the Owner said:

> المفروض الرول باك بتاع الترانسكشن بيكون المكتبه داخلياً بتتعامل معاه ولو عايزين نوفر نوع ترانسكشن الهوست يمسكله بتتوفر في public مختلف عن المكتمل الداخلي
> لازم المكتبه تكون محترمه عقودها وسهولتها اي اداره داخليه هي داخليه مش اجبر المستخدم انه يبقى محترف علشان يتعامل معايا

Translation: "The rollback of the transaction should be handled by the library internally. If we want to offer a kind of transaction that the Host holds, it is offered in a public interface separate from the complete internal one. The library must be respectable in its contracts and its ease of use. Any internal management is internal; I do not force the user to be a professional to deal with me."

The Owner approved the refusal inside an open transaction, for all of the current services, with the plan the same day.

## Rationale

This section and Consequences explain the decision. They are not the Owner's words.

A beginner needs no knowledge of transactions to save a rate correctly. A write that joins an open transaction cannot say truthfully that its change is saved, and cannot start again after a deadlock, because the database has already undone the caller's work too.

## Consequences

- The separate interface of point 3 does not exist yet. Until it does, a caller cannot put a write of the package and a write of its own in one transaction.
- Every write method of the services has a test that calls it inside an open transaction.
- The queries are not writes, so they run inside any transaction.
- Two consequences recorded in [ER-DEC-003](ER-DEC-003-exceptions-that-leave-the-package.md) have changed with this decision, and its rule has not. A new rate locks and checks its provider first, so a missing one is found by that read, and the driver code `1452` is no longer translated. The two caller mistakes that ended in a `PDOException` are closed: a page number or size below 1 is read as 1, and a write inside a transaction of the caller is refused.
