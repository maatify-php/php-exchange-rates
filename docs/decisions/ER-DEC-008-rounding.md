# ER-DEC-008 — Rounding of a Conversion

- **Decision ID:** `ER-DEC-008`
- **Title:** Rounding of a Conversion
- **Status:** `ACTIVE`
- **Date:** `2026-12-31`
- **Decision Authority / Deciders:** Owner
- **Scope / Concern:** The decimal places of a converted amount
- **Canonical Contract / Current Owner:** [Package Reference: Facades](../../EXCHANGE_RATES_PACKAGE_REFERENCE.md#facades)
- **Supersedes:** None
- **Superseded By:** None

## Context

`ConsumerRateQueryService::convert()` cuts the product at the scale: `10.10 × 48.756` gives `492.43`. A person expects `492.44`.

## Decision

1. `ExchangeRates::convert()` computes the exact product and rounds it, half away from zero unless the caller chooses another `RoundingMode`.
2. `ConsumerRateQueryService::convert()` keeps cutting, so the amounts an application already computes with it do not change.

### Owner Wording

The extraction plan of the package, which the Owner approved on 2026-12-29, listed among what the approval covers:

> التقريب المعتاد في `convert` الجديدة فقط. الحالية تبقى تقصّ، فلا تتغير أسعار الشحن.

Translation: "The usual rounding in the new `convert` only. The present one keeps cutting, so shipping prices do not change."

## Rationale

This section and Consequences explain the decision. They are not the Owner's words.

Rounding is what a person expects of a price. A service that has always cut is used for amounts that are already charged.

## Consequences

- The two ways to convert can differ in the last decimal place.
