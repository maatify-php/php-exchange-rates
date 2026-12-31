# ER-DEC-005 — Which Rate Is the Current One

- **Decision ID:** `ER-DEC-005`
- **Title:** Which Rate Is the Current One
- **Status:** `ACTIVE`
- **Date:** `2026-12-29`
- **Decision Authority / Deciders:** Owner
- **Scope / Concern:** The relation between the current rate and the moments of its history
- **Canonical Contract / Current Owner:** [Package Reference §1](../../EXCHANGE_RATES_PACKAGE_REFERENCE.md#the-current-rate-and-its-history)
- **Supersedes:** None
- **Superseded By:** None

## Context

Every write of a value replaced the current rate, whatever moment it carried. A value that a feed sent late replaced a newer one, while the history, ordered by the moment, said that the newer one was in force. A moment that was still to come was accepted. Two values of one second had no order.

## Decision

1. The history of a rate is ordered by `recorded_at`, and of two values of one second the one written last comes after.
2. The current rate is the value of the latest moment.
3. A value without a moment becomes current. It is recorded at the later of the time of the clock and the latest moment.
4. A value with a moment older than the latest one is recorded and does not change the current rate.
5. The current value with a moment that is not older is recorded as a confirmation, so a value that arrives late cannot pass it. Without a moment it is a conflict, as before.
6. A value that changes nothing and is already recorded at its moment is not recorded again.
7. A moment after the time of the clock is refused. The service refuses it, so a command stays a value that needs no clock.
8. A rate without any history takes the first value it is given.
9. The package repairs no data from before these rules on its own.

### Owner Wording

The rules were part of the extraction plan of the package. On 2026-12-29 the Owner said about that plan:

> دخل مراجع خارجي من عندك يراجع ولو قال تمام اعتمد

Translation: "Bring in an external reviewer of yours, and if they say it is fine, approve it."

The review ended with approval, so the plan, with these rules and their application to `create` and `updateRate`, was approved.

## Rationale

This section and Consequences explain the decision. They are not the Owner's words.

A value belongs to the moment its source published it, not to the moment it arrived. Sources send again, out of order and from clocks that differ, and a beginner's script must give the same current rate in every case. A value without a moment means "now", so it wins also when another server's clock ran ahead.

## Consequences

- `updateRate()` answers with a `RateUpdateResultEnum`, so a caller knows whether the current rate changed.
- `RateCommandService` needs a clock.
- A caller of the repository interface is not held back from a moment to come. The service is the public way in.
- Data from before these rules can differ from its history until a newer value arrives, and a moment that was already to come freezes dated updates until it has passed. An application should look for both before it takes these rules into use, while the version it replaces can write no value: that version would bring either back after the look.
- `findRateAt()` breaks a tie by the order of writing.
