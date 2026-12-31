# ER-DEC-002 — Proprietary License

- **Decision ID:** `ER-DEC-002`
- **Title:** Proprietary License
- **Status:** `ACTIVE`
- **Date:** `2026-12-29`
- **Decision Authority / Deciders:** Owner
- **Scope / Concern:** Package license
- **Canonical Contract / Current Owner:** [`LICENSE`](../../LICENSE); the `license` field of `composer.json`
- **Supersedes:** None
- **Superseded By:** None

## Context

The package declared the MIT license in `composer.json`, `LICENSE` and the README, from before it adopted its standards. No version of it was ever released. The [Library Presentation Standard](../php-engineering-standards/standards/packages/LIBRARY_PRESENTATION_STANDARD.md) §25 makes the Maatify Proprietary License the default for new Maatify libraries, and keeps an existing license until an explicit decision changes it. The [Composer Package Standard](../php-engineering-standards/standards/packages/COMPOSER_PACKAGE_STANDARD.md) §10.4 requires an explicit decision for a license change.

## Decision

The package is licensed under the Maatify Proprietary License. Maatify Ltd. issues the written authorization to use it at no charge.

### Owner Wording

The Owner was asked whether the license stays MIT or becomes Proprietary like the other Maatify packages, and answered on 2026-12-29:

> Proprietary زي باقي مكتباتك

Translation: "Proprietary, like the rest of your libraries."

## Rationale

This section and Consequences explain the decision. They are not the Owner's words.

One license for all Maatify packages gives their users one set of terms, and lets Maatify keep the register it uses for security notices.

## Consequences

- `LICENSE` carries the approved text, `composer.json` says `proprietary`, and the README tells users how to get the authorization.
- Later releases keep this license until another recorded decision changes it.
