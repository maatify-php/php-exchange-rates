# ER-DEC-006 — Restore

- **Decision ID:** `ER-DEC-006`
- **Title:** Restore
- **Status:** `ACTIVE`
- **Date:** `2026-12-29`
- **Decision Authority / Deciders:** Owner
- **Scope / Concern:** How a soft-deleted provider or rate comes back
- **Canonical Contract / Current Owner:** [Package Reference §1](../../EXCHANGE_RATES_PACKAGE_REFERENCE.md#restore)
- **Supersedes:** None
- **Superseded By:** None

## Context

A soft-deleted provider keeps its code and a soft-deleted rate keeps its pair, so neither can be created again. The package offered no way back: the pair was unusable for good, and the documentation told the reader to change the row by hand or to update a row that the update refuses.

## Decision

1. `restore()` brings back a soft-deleted provider or rate.
2. It comes back inactive and in the place after the last one, with its value and its history.
3. A rate of a deleted provider is refused with a conflict, whether or not the rate itself is deleted. The provider is restored first.
4. Otherwise a row that is not deleted stays as it is, and the call succeeds. A missing row is not found.
5. There is still no hard delete.

### Owner Wording

The restore was part of the extraction plan of the package. On 2026-12-29 the Owner said about that plan:

> دخل مراجع خارجي من عندك يراجع ولو قال تمام اعتمد

Translation: "Bring in an external reviewer of yours, and if they say it is fine, approve it."

The review ended with approval, so the plan, with this restore, was approved.

## Rationale

This section and Consequences explain the decision. They are not the Owner's words.

A value kept from before a deletion may be old, so it is not served again until someone enables it. A repeated call succeeds, so a script can be run again.

## Consequences

- The provider and rate command repositories require `restore()`.
- A restore of a provider changes the order of the providers, so it takes the same lock as a new provider.
- Restoring a provider does not restore or change its rates. The rates that were not deleted are served again once the provider is enabled.
