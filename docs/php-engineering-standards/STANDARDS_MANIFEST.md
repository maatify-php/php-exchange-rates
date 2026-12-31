# Maatify Engineering Standards Adoption Manifest

## Adoption Record

- **Overall Resolution Status:** `VALID`
- **Adoption Model:** Selective pinned adoption
- **Upstream Repository:** `https://github.com/Maatify-ltd/php-engineering-standards.git`
- **Adoption Commit:** `00b71f00231aaaca820703f40e429093cfebee2c`
- **Adoption Date:** `2026-12-28`
- **Explicit Additional Standards:** None
- **Explicit Exceptions/Overrides:** None

The governed root is this package directory, the Artifact Root that holds `composer.json`. Scope `/` and every path below are relative to it.

## Pinned Adoption Control Set

All files below are copied verbatim from the exact Adoption Commit recorded above.

- [Standards Adoption Standard](standards/STANDARDS_ADOPTION_STANDARD_AR.md) — `std-standards-adoption` `5.1.0`
- [Base Module Profile](standards/profiles/BASE_MODULE_PROFILE.md) — `base-module` `1.0.1`
- [Composer Package Profile](standards/profiles/COMPOSER_PACKAGE_PROFILE.md) — `composer-package` `7.0.0` (inherited by `base-module`)
- [Repository Governance Profile](standards/profiles/REPOSITORY_GOVERNANCE_PROFILE.md) — `repository-governance` `4.0.0`

No Operational Assets are adopted, which is a valid state under Standards Adoption Standard §3.

## Active Profiles

### Activation 1: `base-module`

- **Profile Version:** `1.0.1`
- **Scope:** `/`
- **Resolution Status:** `VALID`
- **Exception State:** `NONE`

### Activation 2: `repository-governance`

- **Profile Version:** `4.0.0`
- **Scope:** `/`
- **Resolution Status:** `VALID`
- **Exception State:** `NONE`

## Resolved Applicable Standards Set

These are the final Stage 2 applicable standards for the two activations at `/`. The candidate excluded by its canonical applicability is not listed here.

| Standard ID | Version | Local path | Resolution provenance |
|---|---:|---|---|
| `std-module-building` | `2.0.0` | [MODULE_BUILDING_STANDARD.md](standards/modules/MODULE_BUILDING_STANDARD.md) | Direct requirement of `base-module`; the package is an Embedded Base inside a Host repository (§1) |
| `std-package-building` | `7.3.0` | [PACKAGE_BUILDING_STANDARD.md](standards/packages/PACKAGE_BUILDING_STANDARD.md) | Inherited from `composer-package`; extractable Base Module Artifact Root (§1) |
| `std-composer-package` | `11.1.0` | [COMPOSER_PACKAGE_STANDARD.md](standards/packages/COMPOSER_PACKAGE_STANDARD.md) | Inherited from `composer-package`; the Artifact Root owns its `composer.json` (§3) |
| `std-ci-workflow` | `10.3.0` | [CI_WORKFLOW_STANDARD.md](standards/packages/CI_WORKFLOW_STANDARD.md) | Inherited from `composer-package`; the artifact is verified as a reusable package (§2) |
| `std-library-presentation` | `7.1.0` | [LIBRARY_PRESENTATION_STANDARD.md](standards/packages/LIBRARY_PRESENTATION_STANDARD.md) | Inherited from `composer-package`; the Artifact Root owns its consumer documentation (§3) |
| `std-testing` | `5.2.0` | [TESTING_STANDARD.md](standards/testing/TESTING_STANDARD.md) | Inherited from `composer-package`; the package owns executable runtime behavior |
| `std-php-source-documentation` | `1.0.0` | [PHP_SOURCE_DOCUMENTATION_STANDARD.md](standards/php/PHP_SOURCE_DOCUMENTATION_STANDARD.md) | Inherited from `composer-package`; the package owns manually maintained PHP source (§3) |
| `std-php-coding-style` | `1.1.0` | [PHP_CODING_STYLE_STANDARD.md](standards/php/PHP_CODING_STYLE_STANDARD.md) | Inherited from `composer-package`; the package owns manually maintained PHP code (§3) |
| `std-documentation-lifecycle` | `3.1.1` | [DOCUMENTATION_LIFECYCLE_STANDARD_AR.md](standards/governance/DOCUMENTATION_LIFECYCLE_STANDARD_AR.md) | Required by both activations; the package owns durable documentation and governance records (§1) |
| `std-public-contract-evolution` | `1.2.0` | [PUBLIC_CONTRACT_EVOLUTION_STANDARD_AR.md](standards/contracts/PUBLIC_CONTRACT_EVOLUTION_STANDARD_AR.md) | Required by both activations; the documented PHP API is used by code outside the artifact (§1) |
| `std-decision-governance` | `1.1.0` | [DECISION_GOVERNANCE_STANDARD_AR.md](standards/governance/DECISION_GOVERNANCE_STANDARD_AR.md) | Direct requirement of `repository-governance` |
| `std-ai-collaboration-workflow` | `14.0.0` | [AI_COLLABORATION_WORKFLOW_AR.md](standards/ai/AI_COLLABORATION_WORKFLOW_AR.md) | Direct requirement of `repository-governance` |
| `std-github-phase-stack-workflow` | `5.1.0` | [GITHUB_PHASE_STACK_WORKFLOW_AR.md](standards/GITHUB_PHASE_STACK_WORKFLOW_AR.md) | Direct requirement of `repository-governance` |

## Resolution Summary

Stage 1 resolves `base-module` → `composer-package` and `repository-governance`, with no cycle. The first chain contributes 11 candidates and the second contributes 5. Documentation Lifecycle and Public Contract Evolution are shared, which gives 14 unique candidates. Stage 2 finds 13 applicable.

- **Excluded:** `std-external-provider-verification`. The package stores rates supplied by its caller. It implements no provider endpoint, authentication, request mapping or webhook, so it is not a Provider Contract Owner under §1 of that standard.
- **Persistence:** the package owns three SQL tables through direct PDO (`schema/`), so the persistence-conditioned clauses of the applicable standards are active.
- **Public contract:** `README.md` and `EXCHANGE_RATES_PACKAGE_REFERENCE.md` document the PHP API for use outside the artifact, and code outside it uses that API. No versioned release exists.
- **Reference closure:** every required relative link in the pinned files resolves inside the pinned set. The exceptions are the profile link to the excluded standard above, and template or example links in `LIBRARY_PRESENTATION_STANDARD.md` and `PUBLIC_CONTRACT_EVOLUTION_STANDARD_AR.md` that describe files of a consuming package.
- **Frozen versions:** each pinned file is byte-identical to the file of the same version in an earlier completed `VALID` adoption.

This status records the adoption of the standards. It does not claim that the current implementation conforms to them.

When the package moves to its own repository, the profile activations are resolved again for that topology under Standards Adoption Standard §12.

## Related Records

- [Decision Index](../decisions/DECISIONS_INDEX.md)
