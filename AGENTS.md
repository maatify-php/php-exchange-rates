# Repository Instructions

This package is an independent library in its own repository. Its governing authority is this file, [STANDARDS_MANIFEST.md](docs/php-engineering-standards/STANDARDS_MANIFEST.md) and the [Decision Index](docs/decisions/DECISIONS_INDEX.md).

- **Normal tasks:** follow [Standards Adoption Standard §10.1](docs/php-engineering-standards/standards/STANDARDS_ADOPTION_STANDARD_AR.md). Read the clauses that apply to the task from the locally pinned standards, including the role and authority clauses of the [AI Collaboration Workflow](docs/php-engineering-standards/standards/ai/AI_COLLABORATION_WORKFLOW_AR.md). No upstream access is needed.
- **Adoption, upgrade or manifest validation:** follow §10.2 and §16.6 of the same standard. Do not edit the pinned files by hand.
- **Decisions:** read the `ACTIVE` decisions that apply before changing a concern they cover. Record new package decisions here under `ER-DEC-NNN` identifiers.

The package must not depend on Host code, configuration or data. Host-specific seeds, wiring and migrations belong to the consuming Host.

The current implementation predates this adoption and does not yet conform to every applicable standard. New code follows the source topology declared in the [Package Reference](EXCHANGE_RATES_PACKAGE_REFERENCE.md).

The [Decision Index](docs/decisions/DECISIONS_INDEX.md) lists every recorded project-specific rule. No approved exceptions or path-scoped `AGENTS.md` files are recorded.
