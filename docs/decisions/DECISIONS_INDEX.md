# Decision Index

Index of the durable engineering decisions of this package. Package decisions use `ER-DEC-NNN` identifiers.

This file is the root Decision Index of the repository.

| Decision ID | Title | Status | Scope / Concern | Decision Record | Canonical Contract / Current Owner | Supersedes | Superseded By |
|---|---|---|---|---|---|---|---|
| ER-DEC-001 | Independent-Package Governance While Inside the Host Repository | ACTIVE | Package governance authority / Decision Index location / Host decisions that bind the package | [ER-DEC-001-independent-package-governance.md](ER-DEC-001-independent-package-governance.md) | [`AGENTS.md`](../../AGENTS.md); [`STANDARDS_MANIFEST.md`](../php-engineering-standards/STANDARDS_MANIFEST.md) | None | None |
| ER-DEC-002 | Proprietary License | ACTIVE | Package license | [ER-DEC-002-proprietary-license.md](ER-DEC-002-proprietary-license.md) | [`LICENSE`](../../LICENSE); the `license` field of `composer.json` | None | None |
| ER-DEC-003 | Exceptions That Leave the Package | ACTIVE | Public failure contract | [ER-DEC-003-exceptions-that-leave-the-package.md](ER-DEC-003-exceptions-that-leave-the-package.md) | [Package Reference §3](../../EXCHANGE_RATES_PACKAGE_REFERENCE.md#3-exceptions) | None | None |
| ER-DEC-004 | The Package Owns Its Transactions | ACTIVE | Transaction owner of the public writes | [ER-DEC-004-the-package-owns-its-transactions.md](ER-DEC-004-the-package-owns-its-transactions.md) | [Package Reference §4](../../EXCHANGE_RATES_PACKAGE_REFERENCE.md#4-writes-transactions-and-locks) | None | None |
| ER-DEC-005 | Which Rate Is the Current One | ACTIVE | The relation between the current rate and the moments of its history | [ER-DEC-005-which-rate-is-the-current-one.md](ER-DEC-005-which-rate-is-the-current-one.md) | [Package Reference §1](../../EXCHANGE_RATES_PACKAGE_REFERENCE.md#the-current-rate-and-its-history) | None | None |
| ER-DEC-006 | Restore | ACTIVE | How a soft-deleted provider or rate comes back | [ER-DEC-006-restore.md](ER-DEC-006-restore.md) | [Package Reference §1](../../EXCHANGE_RATES_PACKAGE_REFERENCE.md#restore) | None | None |
| ER-DEC-007 | Three Public Facades, Reading Apart From Writing | ACTIVE | Public entry points / Transaction owner of a write made through them | [ER-DEC-007-public-facades.md](ER-DEC-007-public-facades.md) | [Package Reference: Facades](../../EXCHANGE_RATES_PACKAGE_REFERENCE.md#facades) | None | None |
| ER-DEC-008 | Rounding of a Conversion | ACTIVE | The decimal places of a converted amount | [ER-DEC-008-rounding.md](ER-DEC-008-rounding.md) | [Package Reference: Facades](../../EXCHANGE_RATES_PACKAGE_REFERENCE.md#facades) | None | None |

The parts of ER-DEC-001 that concern a Host repository ended when the package moved to this repository; see the [review in the record](ER-DEC-001-independent-package-governance.md#review).
