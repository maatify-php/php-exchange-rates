# ER-DEC-001 — Independent-Package Governance While Inside the Host Repository

- **Decision ID:** `ER-DEC-001`
- **Title:** Independent-Package Governance While Inside the Host Repository
- **Status:** `ACTIVE`
- **Date:** `2026-12-28`
- **Decision Authority / Deciders:** Owner
- **Scope / Concern:** Package governance authority / Decision Index location / Host decisions that bind the package
- **Canonical Contract / Current Owner:** [`AGENTS.md`](../../AGENTS.md); [`STANDARDS_MANIFEST.md`](../php-engineering-standards/STANDARDS_MANIFEST.md)
- **Supersedes:** None
- **Superseded By:** None

## Context

The package is being prepared to become a standalone library while its source still lives inside a Host repository. The Host has its own Standards Manifest, Decision Index and active decisions, so two points had to be settled.

- **Where the package records its decisions.** The [Decision Governance Standard](../php-engineering-standards/standards/governance/DECISION_GOVERNANCE_STANDARD_AR.md) makes all governed scopes of one repository share the index at the repository root. The [Standards Adoption Standard](../php-engineering-standards/standards/STANDARDS_ADOPTION_STANDARD_AR.md) §16.7 allows several independent adoption roots in one repository and identifies each by its own Manifest and governance surfaces, but does not make a root a separate repository.
- **Whether Host decisions still bind the package.** Some active Host decisions declare a scope that includes the package.

## Decision

1. The package is governed as an independent library. Its governed root is the package directory, with its own standards, `AGENTS.md` and Decision Index.
2. Package decisions are recorded only in the package and listed in its own Decision Index under `ER-DEC-NNN` identifiers, which keeps them distinct from the Host's identifiers. While the package is inside a Host repository, the Host's root Decision Index is the shared discovery index and also lists each package decision, with a direct link to the same record.
3. While the package is inside a Host repository, the Host's `ACTIVE` decisions whose declared scope includes the package remain binding on it.

The root listing keeps the shared index that the Decision Governance Standard requires, so there is no exception to record in the Manifest.

### Owner Wording

The Owner's instruction of 2026-12-28 that set the direction, quoted in part:

> والمفروض نسحب المعايير جواه لازم تتعامل معاه الاول كمكتبه منفصله بالكامل وتدرس الوضع

Translation: "The standards should be pulled inside it; you must first treat it as a completely separate library and study the situation."

On the same day the Owner was asked where to record this decision. The choices were the package index, the Host index, or no record. The Owner chose the package index, using the text of the offered choice:

> جوه الموديول
> أكتب ER-DEC-001 في فهرس الموديول، وقرارات المشروع تفضل سارية عليه

Translation: "Inside the module. Write ER-DEC-001 in the module's index, and the project's decisions stay in force on it."

The limit in point 3 to the time the package is inside the Host comes from the proposal shown to the Owner before that answer. The reference to declared scope is not a limit added to the Owner's wording: an `ACTIVE` decision binds only the scope it declares.

The listing in the Host's root index is not part of the Owner's answer. The Lead review of this adoption required it so that a reader who starts from the root index finds the decision.

## Rationale

This section and Consequences explain the decision. They are not the Owner's words.

Keeping the authority and its records inside the package lets them move with it unchanged. Keeping Host decisions in force avoids a gap in which code running in the Host stops following a rule that still applies to every other module.

## Consequences

- Each package decision has one record, inside the package. Both indexes link to it, and its identifier, title, status and scope stay the same in both. The record is not copied to the Host.
- Before changing the package, read its own `ACTIVE` decisions and the `ACTIVE` Host decisions whose declared scope includes it.
- If a package decision or a pinned standard conflicts with a binding Host decision, stop the affected work and ask the Owner.
- When the package moves to its own repository, its own Decision Index becomes the root index there and the Host listing ends. Point 3 no longer has a Host to apply to, and this record is reviewed together with the profile activations.

## Review

**2027-01-01.** The package is in its own repository, and its profile activations were resolved again for that topology. The review that the last consequence above asks for found:

- Point 1 stands unchanged. The governed root is now the repository root.
- Point 2 stands: package decisions are recorded here under `ER-DEC-NNN` identifiers. Its listing in a Host index has ended, as the point itself provides.
- Point 3 has no further effect, because no Host repository contains the package.

Nothing of the decision is changed or replaced, so the record stays `ACTIVE`. Its title and scope keep the wording under which it was decided.
