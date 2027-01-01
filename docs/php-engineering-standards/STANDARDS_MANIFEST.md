# Maatify Engineering Standards Adoption Manifest

## Adoption Record

- **Overall Resolution Status:** `VALID`
- **Adoption Model:** Selective pinned adoption
- **Upstream Repository:** `https://github.com/Maatify-ltd/php-engineering-standards.git`
- **Adoption Commit:** `00b71f00231aaaca820703f40e429093cfebee2c`
- **Adoption Date:** `2027-01-01`
- **Explicit Additional Standards:** None
- **Explicit Exceptions/Overrides:** None

The governed root is the repository root, which holds `composer.json`. Scope `/` and every path below are relative to it.

## Pinned Adoption Control Set

All files below are copied verbatim from the exact Adoption Commit recorded above.

- [Standards Adoption Standard](standards/STANDARDS_ADOPTION_STANDARD_AR.md) — `std-standards-adoption` `5.1.0`
- [Composer Package Profile](standards/profiles/COMPOSER_PACKAGE_PROFILE.md) — `composer-package` `7.0.0`
- [Repository Governance Profile](standards/profiles/REPOSITORY_GOVERNANCE_PROFILE.md) — `repository-governance` `4.0.0`

## Active Profiles

### Activation 1: `composer-package`

- **Profile Version:** `7.0.0`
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
| `std-package-building` | `7.3.0` | [PACKAGE_BUILDING_STANDARD.md](standards/packages/PACKAGE_BUILDING_STANDARD.md) | Direct requirement of `composer-package` at `/`; standalone Composer library |
| `std-composer-package` | `11.1.0` | [COMPOSER_PACKAGE_STANDARD.md](standards/packages/COMPOSER_PACKAGE_STANDARD.md) | Direct requirement of `composer-package` at `/`; the governed root is the Composer package root |
| `std-ci-workflow` | `10.3.0` | [CI_WORKFLOW_STANDARD.md](standards/packages/CI_WORKFLOW_STANDARD.md) | Direct requirement of `composer-package` at `/`; package CI scope |
| `std-library-presentation` | `7.1.0` | [LIBRARY_PRESENTATION_STANDARD.md](standards/packages/LIBRARY_PRESENTATION_STANDARD.md) | Direct requirement of `composer-package` at `/`; standalone reusable library presentation scope |
| `std-testing` | `5.2.0` | [TESTING_STANDARD.md](standards/testing/TESTING_STANDARD.md) | Direct requirement of `composer-package` at `/`; the package owns executable runtime behavior |
| `std-php-source-documentation` | `1.0.0` | [PHP_SOURCE_DOCUMENTATION_STANDARD.md](standards/php/PHP_SOURCE_DOCUMENTATION_STANDARD.md) | Direct requirement of `composer-package` at `/`; the package owns manually maintained PHP source |
| `std-php-coding-style` | `1.1.0` | [PHP_CODING_STYLE_STANDARD.md](standards/php/PHP_CODING_STYLE_STANDARD.md) | Direct requirement of `composer-package` at `/`; the package owns manually maintained PHP code |
| `std-documentation-lifecycle` | `3.1.1` | [DOCUMENTATION_LIFECYCLE_STANDARD_AR.md](standards/governance/DOCUMENTATION_LIFECYCLE_STANDARD_AR.md) | Direct requirement of both activations; the package owns durable documentation and governance records |
| `std-public-contract-evolution` | `1.2.0` | [PUBLIC_CONTRACT_EVOLUTION_STANDARD_AR.md](standards/contracts/PUBLIC_CONTRACT_EVOLUTION_STANDARD_AR.md) | Direct requirement of both activations; the documented PHP API is consumed by code outside the repository |
| `std-decision-governance` | `1.1.0` | [DECISION_GOVERNANCE_STANDARD_AR.md](standards/governance/DECISION_GOVERNANCE_STANDARD_AR.md) | Direct requirement of `repository-governance` at `/` |
| `std-ai-collaboration-workflow` | `14.0.0` | [AI_COLLABORATION_WORKFLOW_AR.md](standards/ai/AI_COLLABORATION_WORKFLOW_AR.md) | Direct requirement of `repository-governance` at `/` |
| `std-github-phase-stack-workflow` | `5.1.0` | [GITHUB_PHASE_STACK_WORKFLOW_AR.md](standards/GITHUB_PHASE_STACK_WORKFLOW_AR.md) | Direct requirement of `repository-governance` at `/` |

## Pinned Operational Assets Set

| Kind | Upstream Path | Local Path | SHA-256 |
|---|---|---|---|
| `skill` | `.agents/skills/maatify-standards-context-lifecycle/SKILL.md` | `.agents/skills/maatify-standards-context-lifecycle/SKILL.md` | `3d6d2fa486bd1a568e219472d66a3cdfa527d38c23731a51cf5177be115a582c` |
| `skill` | `.agents/skills/maatify-standards-adoption-upgrade/SKILL.md` | `.agents/skills/maatify-standards-adoption-upgrade/SKILL.md` | `f37db0afb3f5bfd6ccdb404084eb7c3042b0607a2e3ba05f642b697ebe85c299` |
| `skill` | `.agents/skills/maatify-engineering-execution/SKILL.md` | `.agents/skills/maatify-engineering-execution/SKILL.md` | `138ca28005a1a768b3d6389cf58ed1ee3079f43ff2adb4236eb6db30c2fe88e0` |
| `skill` | `.agents/skills/maatify-lead-engineering-review/SKILL.md` | `.agents/skills/maatify-lead-engineering-review/SKILL.md` | `b9656a02d8bb5ab50a08fade597ac87d65fca4c1d1e56ede6a8690dc9aa0d8e1` |
| `skill` | `.agents/skills/maatify-impact-analysis/SKILL.md` | `.agents/skills/maatify-impact-analysis/SKILL.md` | `082d32d14b258857070061ec14ac4a38c7d19b94da917c63ee390a9b8e4e322b` |
| `skill` | `.agents/skills/maatify-contract-verification/SKILL.md` | `.agents/skills/maatify-contract-verification/SKILL.md` | `6f7b90059b85dbe17f8c69971e55bfa407b4107725aed2a4b45f8a186c14749f` |
| `skill` | `.agents/skills/maatify-testing-verification/SKILL.md` | `.agents/skills/maatify-testing-verification/SKILL.md` | `0ea05e3527bce426baf31835c792425ae5ff0d72048e3abec4160be333ecbd5d` |
| `skill` | `.agents/skills/maatify-documentation-verification/SKILL.md` | `.agents/skills/maatify-documentation-verification/SKILL.md` | `ce45de90a2fa4080d572c4ac4bcc684d3d72040f0c071e71d62473e1d67948e8` |
| `skill` | `.agents/skills/maatify-package-development/SKILL.md` | `.agents/skills/maatify-package-development/SKILL.md` | `80b808197e3c7f95dfaa137f5d3240b11a1b129f54c96a6b89f8e0fc6b90edbf` |
| `skill` | `.agents/skills/maatify-release-publication/SKILL.md` | `.agents/skills/maatify-release-publication/SKILL.md` | `ea7f1d20fb0ad0879ed387398618cc811abd7e97382fa48718d7ad285c485c01` |
| `skill` | `.agents/skills/maatify-strict-release-acceptance/SKILL.md` | `.agents/skills/maatify-strict-release-acceptance/SKILL.md` | `5c14a650bf7babb708faee1206c0f1a57e60f10cefb1b62a370183a0ec6708e7` |
| `provider-adapter` | `.claude/skills/maatify-standards-context-lifecycle/SKILL.md` | `.claude/skills/maatify-standards-context-lifecycle/SKILL.md` | `88cd008ffb0ec0d44e4498edd4a1b00b4f2e728c6247e6a3aae44839f051d2cf` |
| `provider-adapter` | `.claude/skills/maatify-standards-adoption-upgrade/SKILL.md` | `.claude/skills/maatify-standards-adoption-upgrade/SKILL.md` | `7bac4536e1f99433df86fb3112134e91bea408229a5537d754f7aaa316910cdf` |
| `provider-adapter` | `.claude/skills/maatify-engineering-execution/SKILL.md` | `.claude/skills/maatify-engineering-execution/SKILL.md` | `5124f1cd18c7f4d7effc51905552ea160e735d222cdea8c8ffc6bbf41e3925d9` |
| `provider-adapter` | `.claude/skills/maatify-lead-engineering-review/SKILL.md` | `.claude/skills/maatify-lead-engineering-review/SKILL.md` | `e1eec4ebc40f96d54ff5ca9f4c3580111c3e8e92d166b4fe03939ad440ff1a96` |
| `provider-adapter` | `.claude/skills/maatify-impact-analysis/SKILL.md` | `.claude/skills/maatify-impact-analysis/SKILL.md` | `421d0852b5c24edc2e0d0d708a6e3eed789e34812ec53e5e1f241f58b9053801` |
| `provider-adapter` | `.claude/skills/maatify-contract-verification/SKILL.md` | `.claude/skills/maatify-contract-verification/SKILL.md` | `bdb2354340537f972a6b7350adafcea702b3c02135abf1a9c060b454e65f79e5` |
| `provider-adapter` | `.claude/skills/maatify-testing-verification/SKILL.md` | `.claude/skills/maatify-testing-verification/SKILL.md` | `738e172f1e28d7a98a4c24b1c1ddada202a453e26af14f2b8d5822f6262ce87a` |
| `provider-adapter` | `.claude/skills/maatify-documentation-verification/SKILL.md` | `.claude/skills/maatify-documentation-verification/SKILL.md` | `cb2a300b75ee1c3b3a4db2bd89de6f8280794d1c2fe5909c8e717ea0beae6217` |
| `provider-adapter` | `.claude/skills/maatify-package-development/SKILL.md` | `.claude/skills/maatify-package-development/SKILL.md` | `b7faf76cf0ca329804ad57827e7bc1618a81d6139e86bd02c900c5b20dc8951b` |
| `provider-adapter` | `.claude/skills/maatify-release-publication/SKILL.md` | `.claude/skills/maatify-release-publication/SKILL.md` | `00171c6e755ac4ae47987858dafc7c155a4a0574676230c3db7c17de8c1815f5` |
| `provider-adapter` | `.claude/skills/maatify-strict-release-acceptance/SKILL.md` | `.claude/skills/maatify-strict-release-acceptance/SKILL.md` | `2b305b1215ed21aba83149d199e4f13c0d4859d958f9d9ad4d5b8c6a321d6597` |
| `deterministic-helper` | `.agents/helpers/maatify-governance-context.php` | `.agents/helpers/maatify-governance-context.php` | `128884b90d195a1e593d1bea92e78f5686e99af55fea0bd4b89dce5731187697` |

## Resolution Summary

Stage 1 resolves the two active Profiles at the pinned Adoption Commit. Neither extends another. `composer-package` contributes 11 candidates and `repository-governance` contributes 5. Documentation Lifecycle and Public Contract Evolution are shared, which gives 14 unique candidates. Stage 2 finds 13 applicable.

- **Excluded:** `std-external-provider-verification`. The package stores rates supplied by its caller. It implements no provider endpoint, authentication, request mapping or webhook, so it is not a Provider Contract Owner under §1 of that standard.
- **Artifact role:** the package is a library offered for reuse. It is not a Base Module under [Package Building §3](standards/packages/PACKAGE_BUILDING_STANDARD.md), so no `base-module` Profile is activated.
- **Persistence:** the package owns three SQL tables through direct PDO (`schema/`), so the persistence-conditioned clauses of the applicable standards are active.
- **Public contract:** `README.md` and `EXCHANGE_RATES_PACKAGE_REFERENCE.md` document the PHP API for use outside the repository, and code outside it uses that API. No versioned release exists.
- **Operational assets:** 11 canonical Skills, their 11 link-only Claude adapters and 1 deterministic helper, each copied from the Adoption Commit. The three Skills for Provider verification, Independent Base development and Host Module integration are not adopted, because the facts that trigger them do not exist here. Every required Skill dependency of the adopted Skills is inside the set.
- **Reference closure:** every required relative link in the pinned files resolves inside the pinned set. The exceptions are the profile link to the excluded standard above, and template or example links in `LIBRARY_PRESENTATION_STANDARD.md` and `PUBLIC_CONTRACT_EVOLUTION_STANDARD_AR.md` that describe files of a consuming package.
- **Frozen versions:** the two Profile files are byte-identical to the files of the same versions in the earlier completed `VALID` adoption of this package at the same Adoption Commit.

This status records the adoption of the standards. It does not claim that the current implementation conforms to them.

## Related Records

- [Decision Index](../decisions/DECISIONS_INDEX.md)
