# Repository Instructions

Resolve governing authority from this file, [STANDARDS_MANIFEST.md](docs/php-engineering-standards/STANDARDS_MANIFEST.md) and the [Decision Index](docs/decisions/DECISIONS_INDEX.md), and read the role and authority clauses and the task-applicable clauses of the [AI Collaboration Workflow](docs/php-engineering-standards/standards/ai/AI_COLLABORATION_WORKFLOW_AR.md), following its context lifecycle (§7.1) and [Standards Adoption Standard §10.1](docs/php-engineering-standards/standards/STANDARDS_ADOPTION_STANDARD_AR.md).

- **Normal tasks:** reconcile locally from the Manifest and the pinned standards and assets (§10.1). No upstream access is needed.
- **Adoption, upgrade or manifest validation:** follow §10.2 and §16.6 of the same standard. Do not edit the pinned files by hand.
- **Operational Skills:** use only the locally pinned paths recorded in the `Pinned Operational Assets Set` of the Manifest, starting with [maatify-standards-context-lifecycle](.agents/skills/maatify-standards-context-lifecycle/SKILL.md). Link-only Claude adapters are under `.claude/skills/`, and the deterministic helper is `.agents/helpers/maatify-governance-context.php`.
- **Decisions:** read the `ACTIVE` decisions that apply before changing a concern they cover. Record new package decisions under `ER-DEC-NNN` identifiers.

This repository is an independent Composer library. It builds and verifies on its own: `composer install`, then `composer check:static`, `composer test` and `composer test:consumer` (see [README — Development and Testing](README.md#development-and-testing)). It must not depend on the code, configuration or data of an application that uses it; seeds, wiring and migrations belong to that application.

New code follows the source topology declared in the [Package Reference](EXCHANGE_RATES_PACKAGE_REFERENCE.md).

Known differences from the pinned standards: the Package Building Standard §13 places orchestration in Services, and validation in Commands and filters. Here the rules of a write run inside the two command repositories, under the locks they hold, and the PDO query repositories check the currency codes, moments and list filters of a read. Changing either changes what the repository interfaces promise, so raise it with the Owner first. A row's hydration also keeps a default for a value that the schema declares `NOT NULL`, where §10 asks for a failure.

Project-specific rules and approved exceptions are recorded in the [Decision Index](docs/decisions/DECISIONS_INDEX.md) or in this file. This file records no approved exception. No path-scoped `AGENTS.md` files apply.
