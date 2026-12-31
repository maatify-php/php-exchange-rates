# MODULE_BUILDING_STANDARD

## Standard Metadata

- **Standard ID:** `std-module-building`
- **Standard Version:** `2.0.0`
- **Standard Version Format:** `MAJOR.MINOR.PATCH`

This document governs every applicable Base Module Artifact Scope in the Maatify ecosystem under its adopted Standards snapshot, whether the Base Module is newly created or pre-existing. It owns Base-specific extraction readiness; it does not automatically apply to a Host-specific Project-Aware Scope in the same Repository.

---

## 1. Module Standard Relationships & Applicability

To ensure clarity in modular architecture, the following Standard relationships and applicability boundaries are strictly enforced:

- **Base Module:** Exclusively designed as a reusable/extractable Composer Package.
- A Base Module is a reusable Package artifact. It may be developed in one of two supported topologies:

| Topology | Artifact Root | Governing obligations |
|---|---|---|
| **Embedded Base inside a Host repository** | Defined path inside the Host (e.g., `Modules/Foo`) | Extraction-Complete contract (§3.1); extraction MUST NOT require a Composer-contract, Runtime, namespace, or architecture rewrite |
| **Independent Base in its own standalone repository** | Repository root (`/`) | Same architecture, quality, PHPStan, security, testing, CVH, and compatibility requirements as a standalone Package; a narrow deferral of general distribution-facing presentation tooling MAY apply if the Base meets the canonical eligibility condition in `PACKAGE_BUILDING_STANDARD.md` §3 — topology or development status alone does not establish eligibility (see §2.1 and `DEC-073`) |

Both topologies require an independent Composer package identity, production PSR-4 autoloading from `src/`, an independent namespace, and all applicable Package architecture rules. The topology is a development and distribution arrangement; the Base Module artifact obligations are the same.

**Approved preferred topology.** For a new genuinely independent project-led Base — one that is not tightly coupled to a specific Host — the **Independent Base** (standalone repository) topology is the approved preferred approach even when eventual separate distribution is not a current design goal. An existing Embedded Base inside a Host SHOULD remain Embedded if its coupling to that Host makes extraction unwarranted; this Standard does not mandate extraction or migration solely to adopt the Independent topology.
- **Slim Module Standard:** An optional, highly specialized wrapper around **a single Base Module**. `MODULE_SLIM_BUILDING_STANDARD.md` owns its Admin HTTP/UI behavior; it must not duplicate core business logic.
- **Project-Aware Standard:** Host-specific and non-extractable. `MODULE_PROJECT_AWARE_STANDARD.md` owns its Host-specific behavior; it does not make this Base Module Standard applicable to a Project-Aware artifact.
- Non-extractable modules DO NOT implicitly expand Base. They must use the Project-Aware Standard with its applicable Profile activation, or establish a separate documented Profile decision.
- Base-only rules, including conditional Persistence and PDO rules, apply only to the Base Module Artifact Scope when that Base artifact possesses the relevant behavior. A Project-Aware artifact in the same Host is not made subject to them by Profile inheritance.

The files `MODULE_SLIM_BUILDING_STANDARD.md` and `MODULE_PROJECT_AWARE_STANDARD.md` are Standards, not Profiles. Official Profiles are versioned composition manifests under `standards/profiles/`; their structural inheritance produces candidate Standard references only. It does not make this Standard applicable to a Project-Aware Scope, and it does not transfer Base extraction, business, persistence, or Package obligations across artifact boundaries. A real Base Module inside a Host remains independently governed by this Standard on its own Scope.

An existing Base Module receives no implicit grandfathering when an adopted Standards snapshot includes this Standard in that Base Artifact Scope's Final Resolved Applicable Standards Set. A breaking Upgrade can require engineering remediation for the existing implementation to comply with the newly applicable contract. Standards Adoption/Upgrade resolution remains governed by `STANDARDS_ADOPTION_STANDARD_AR.md`; a structurally `VALID` resolution does not, by itself, prove that the current implementation satisfies every applicable engineering obligation.

---

## 2. Standards Cross-References

This standard owns Base Module development topologies (Embedded and Independent, see §1), the in-project Embedded Base artifact boundary, Host integration/isolation, Standard relationships and applicability boundaries, and Embedded Base extraction readiness. Generic package architecture and runtime mechanics are owned by `PACKAGE_BUILDING_STANDARD.md`; this Module Standard MUST NOT restate those mechanics.

The module MUST also adhere to:

- **Testing Architecture, Regression Protection & Evidence:** [TESTING_STANDARD.md](../testing/TESTING_STANDARD.md) owns the canonical testing strategy, behavior evidence, regression-protection rules, E2E/system test enforcement, and Consumer Verification Harness contract; this Standard defines Base Module applicability, while [PACKAGE_BUILDING_STANDARD.md](../packages/PACKAGE_BUILDING_STANDARD.md) defines Package-specific applicability.
- **Package Architecture & Runtime Mechanics:** [PACKAGE_BUILDING_STANDARD.md](../packages/PACKAGE_BUILDING_STANDARD.md) owns reusable Package structure, public contracts, persistence mechanics, validation, exceptions, query behavior, construction patterns, and domain architecture.
- **Other Module Standards:** `MODULE_SLIM_BUILDING_STANDARD.md` and `MODULE_PROJECT_AWARE_STANDARD.md` own their respective artifact-specific behavior; neither expands Base Module applicability.
- **Composer Metadata:** [COMPOSER_PACKAGE_STANDARD.md](../packages/COMPOSER_PACKAGE_STANDARD.md) owns dependency rules.
- **CI Checks:** [CI_WORKFLOW_STANDARD.md](../packages/CI_WORKFLOW_STANDARD.md) owns GitHub Actions workflow execution for standalone reusable Composer packages and for an extractable Base Module Artifact Root when checks/services verify that artifact as a reusable Package. A Host root is not automatically the Base Artifact Root, and a Host-only Project-Aware scope does not acquire Composer-package CI obligations through structural Profile inheritance alone; canonical applicability resolution governs.
- **Library Presentation:** [LIBRARY_PRESENTATION_STANDARD.md](../packages/LIBRARY_PRESENTATION_STANDARD.md) owns artifact-owned README, Usage Guide, `examples/`, badges, and consumer-facing documentation requirements. These rules apply to the Base Module Artifact Root when it owns the relevant files and contracts; Host-level GitHub/repository surfaces remain Host-owned. The module must use the canonical root Package Reference; do not create a competing Module Reference.
- **Documentation Lifecycle:** [DOCUMENTATION_LIFECYCLE_STANDARD_AR.md](../governance/DOCUMENTATION_LIFECYCLE_STANDARD_AR.md) owns current-versus-historical semantics, documentation authority, freshness, retention, and documentation-reference hygiene.

---

### 2.1 Presentation Applicability at the Artifact Boundary

Presentation rules that belong to the Base Module artifact apply at its Artifact Root when that root owns the files and public contracts. This includes the required consumer-facing `docs/guides/USAGE_GUIDE.md`, root `examples/`, Quick Usage links, Package Reference navigation, and artifact-local README presentation.

Repository-level GitHub Description, Topics, Releases, Deployments, Packages, and other Host surfaces remain owned by the repository or artifact they actually represent. A Host repository MUST NOT present itself as the embedded Base Package, and Distribution/Registry/Version/Downloads/Install badges MUST NOT appear on a Base Artifact unless that artifact itself is published and externally resolvable through the relevant channel.

**Independent Base in development.** For an Independent Base (see §1 topology table), the eligibility condition for the narrow development-phase deferral and the precise set of what may be deferred are defined in `PACKAGE_BUILDING_STANDARD.md` §3 (the canonical readiness condition). `LIBRARY_PRESENTATION_STANDARD.md` §§3 and 6 define the specific presentation obligations and their timing. This Standard does not redefine those conditions; references here are for topology context only.

## 3. Directory Structure, Boundaries, and The Module Contract

- The Base Module's source structure, Commands, Criteria, DTOs, Services, Repositories, and framework-neutral runtime contracts follow the canonical Package topology in `PACKAGE_BUILDING_STANDARD.md`: `Domain → Capability → Responsibility`. This Module Standard does not define a second source taxonomy or repeat the Package responsibility vocabulary.
- The Artifact Root MUST use the Package Reference's declared `Source Topology` and MUST NOT add redundant Domain or Capability folders merely because the module is embedded in a Host.
- Admin/UI wrappers belong to the Slim Standard; Host-specific cross-module behavior belongs to the Project-Aware Standard. A Base Module MUST NOT absorb either Standard's scope to avoid extraction boundaries.
- The Base Module MUST remain a reusable Package artifact with a Host-independent public namespace and runtime boundary.
- The Module's Artifact Root MUST contain its own real, standalone-valid `composer.json` from the start. It MUST define an independent Composer package identity, production PSR-4 autoloading from `src/`, an independent namespace, and its direct runtime dependencies; it MUST NOT rely on the Host namespace or Host root `composer.json` as a substitute. The Host root Composer file MAY provide in-project autoloading while the Module is inside the Host, but does not replace the Artifact Root contract. [`COMPOSER_PACKAGE_STANDARD.md`](../packages/COMPOSER_PACKAGE_STANDARD.md) owns the detailed Composer rules.

### 3.1 Artifact Ownership and Extraction-Complete Boundary

**Verification asset ownership (both topologies).** Verification ownership follows the behavior being proved, not a test's filename or directory name. Tests and supporting assets that prove the Base Package's own contract are Base-owned regardless of topology. Host routes/controllers, permissions, UI/BFF behavior, Host-specific wiring or deployment, cross-module orchestration, Host-owned joins/read models, and Host system/E2E workflows remain Host-owned when they prove Host/project-specific behavior. The Host MAY orchestrate or aggregate Base verification, but MUST NOT be the sole owner of the logic, configuration, fixtures, infrastructure, commands, or other engineering assets required to prove the Base Package's own contract.

**Extraction-Complete mechanics (Embedded Base only).** A Base Module developed inside a Host repository (see §1 topology table) MUST be an **Extraction-Complete Base Module Artifact**, not merely source-extractable. Every asset owned by the Base Package and needed to execute, test, analyze, or verify its applicable contracts MUST reside inside its Artifact Root and travel with it on extraction. Depending on the Package's actual behavior, these assets can include source, tests, test bootstrap and runner configuration, static-analysis and quality configuration, schema/migrations, fixtures, Integration infrastructure and service definitions, verification commands/scripts, the Consumer Verification Harness implementation, examples, and Package documentation. This is an ownership rule, not a universal required-file list; inapplicable concerns impose no corresponding assets.

An Independent Base in its own standalone repository is already the repository root and does not carry extraction-travel obligations; it is governed by the same architecture, quality, PHPStan, security, testing, and contract requirements as a standalone Package, enforced through its own CI workflow from the start.

The Base Artifact Root MUST contain a standalone CI workflow definition that travels with it, such as `Modules/Foo/.github/workflows/ci.yml`, so it is already at the repository-root workflow path after extraction. The traveling workflow MUST be repository-root portable: its paths, working directories, commands, and verification dependencies MUST work with the Artifact Root as the standalone repository root. It MUST NOT rely on an embedded-location prefix such as `Modules/Foo/`, or on Host-root Composer scripts, verification scripts, configuration, fixtures, services, Harness implementation, or reusable workflows. A workflow that requires path or command rewrites after extraction is not extraction-complete.

The nested workflow need not execute independently as a hosted GitHub Actions workflow while embedded, but it MUST remain subject to applicable workflow validation/lint/static checks under `CI_WORKFLOW_STANDARD.md`; non-execution does not excuse a broken workflow. During embedding, Host CI MUST execute the Base Artifact verification required for the current change or integration boundary under `CI_WORKFLOW_STANDARD.md`, against the Base Artifact Root using Artifact-owned verification entry points. Host CI and standalone CI MUST orchestrate that same Artifact-owned contract, without independent, diverging verification logic. `CI_WORKFLOW_STANDARD.md` alone owns when affected checks suffice and when the full applicable set is required; this Module Standard does not independently select the execution set. After extraction, the traveling workflow becomes the standalone repository CI without reauthoring and MUST satisfy the applicable CI Workflow Standard before the standalone Package is complete or release-ready. The detailed testing, local-gate, CI execution, Composer, Package, and presentation contracts remain with the canonical Standards linked in Section 2.

Extraction readiness is proved when the Artifact Root can become the root of a clean standalone repository without copying Host-owned source, tests, configuration, fixtures, or services; its Composer contract and public namespace remain valid; its applicable local quality and Integration gates and Consumer Verification Harness remain discoverable and runnable; and its standalone CI definition is already present. Extraction MAY require repository activation, such as Git/remote setup, branch protection, secrets, or publication settings. It MUST NOT require reconstruction of Package-owned assets or its Runtime, namespace, architecture, or verification contract. This proof does not require executing a nested GitHub workflow inside the Host and does not replace the gates owned by the Testing or CI Standards.

---

## 4. Host Integration & Isolation Boundaries

- A Base Module MUST NOT depend at runtime on Host-owned tables, repositories, modules, or namespaces. Detailed external-identity, foreign-key, and join rules are owned by `PACKAGE_BUILDING_STANDARD.md`.
- Joins among the Base Module's own domain tables remain within its artifact boundary.

---

## 5. Dependency Injection

- Container wiring and project-specific bootstrap are the Host's responsibility. A Base Module MUST NOT ship Host-specific `Bootstrap/Bindings` or framework container configuration.
- Framework-neutral Factory, Builder, or Facade patterns are governed by the conditional rules in `PACKAGE_BUILDING_STANDARD.md`.

---

## 6. Conditional Database & Persistence Rules

Persistence, PDO, SQL, schema, migrations, transactions, query construction, hydration, ordering, pagination, and database testing are conditional on the Base Module's actual behavior and are governed by `PACKAGE_BUILDING_STANDARD.md` and the canonical Testing Standard. This document does not duplicate those mechanics.

The Host-isolation boundary in Section 4 remains in force. Project-Aware Host persistence responsibilities remain governed by the Project-Aware Standard and do not expand Base Module scope.

---

## 7. Exception Rules

Exception hierarchy, markers, classifications, and propagation are owned by `PACKAGE_BUILDING_STANDARD.md` and apply to Base Modules when relevant.

---

## 8. Input Validation Rules

Public Command and query input validation is owned by `PACKAGE_BUILDING_STANDARD.md`. Base Modules MUST follow its canonical ID and date-input contracts rather than defining a competing validation policy here.

---

## 9. PHPStan Rules

PHPStan configuration, hydration/casting, and generic-annotation rules are owned by `PACKAGE_BUILDING_STANDARD.md`.

---

## 10. Decimal / Financial Rules

Decimal and financial-value rules are owned by `PACKAGE_BUILDING_STANDARD.md`.

---

## 11. Presentation vs Persistence Separation

The Package-level rule that persistence and query layers return unformatted values is owned by `PACKAGE_BUILDING_STANDARD.md` and applies to Base Modules when relevant.

---

## 12. Conditional Patterns (Translation & Analytics)

Translation is governed by the conditional pattern in `PACKAGE_BUILDING_STANDARD.md`. **Operational Read / Reporting** means reading or summarizing existing Package-owned persisted state through public PHP contracts; when a Base Module owns persisted domain or operational state, the mandatory applicability and meaningful read/reporting contract in `PACKAGE_BUILDING_STANDARD.md` §15 still applies.

**Pre-Aggregated Analytics** means creating or storing analytics materialization, aggregate tables, or additional analytics state. It remains conditional: when a Base Module owns such behavior, its Package Reference documents the applicable consistency, currency, idempotency, and transaction requirements. No Base Module is required to add analytics; this means there is no obligation to create Pre-Aggregated Analytics storage. This does not exempt a Base Module that owns persisted domain or operational state from the Operational Read / Reporting contract required by `PACKAGE_BUILDING_STANDARD.md` §15; this section does not define additional API shapes.

---

## 13. Base Module Completion Checklist

Items marked **[Embedded]** apply only to a Base Module developed inside a Host repository. Items marked **[Independent]** apply only to a Base Module developed in its own standalone repository. All other items apply to both topologies.

- [ ] The Base Module remains a Host-independent, reusable Package artifact with an independent public namespace.
- [ ] Its Standard boundary is preserved: Admin/UI behavior is in Slim, and Host-specific cross-module behavior is in Project-Aware.
- [ ] It contains no Host-specific bootstrap/container configuration or runtime dependencies on Host tables, repositories, modules, or namespaces.
- [ ] The Artifact Root's standalone-valid `composer.json` satisfies Section 3; it defines an independent Composer package identity, production PSR-4 autoloading from `src/`, an independent namespace, and its direct runtime dependencies.
- [ ] **[Embedded]** Extraction to a separate repository/distribution does not require a new Composer contract or a Runtime, namespace, or architecture rewrite.
- [ ] All applicable Base-owned verification assets, including their configuration, fixtures, infrastructure, commands, and Harness implementation, reside in the Artifact Root; verification of Host/project-specific behavior remains Host-owned.
- [ ] **[Embedded]** Host CI executes the Base verification required under `CI_WORKFLOW_STANDARD.md` for the current change or integration boundary against its Artifact Root without hiding the logic; the traveling standalone CI definition is repository-root portable and validated while embedded, and both CI surfaces orchestrate the same Artifact-owned entry points.
- [ ] **[Embedded]** The Artifact Root can become a clean standalone repository root with its applicable local gates and Harness runnable, requiring repository activation only and no Package or verification-contract reconstruction.
- [ ] **[Independent]** The repository root is used as the Artifact Root; layout, namespace, and Composer identity follow the same rules as a standalone Package. If any presentation artifacts are deferred, eligibility has been proven against the canonical condition in `PACKAGE_BUILDING_STANDARD.md` §3 (topology or development status alone is insufficient); deferred items are explicitly noted with a reference to that condition.
- [ ] Artifact-owned presentation requirements are satisfied at the Artifact Root per `LIBRARY_PRESENTATION_STANDARD.md`. For an **[Independent]** Base, any deferred items (general distribution Usage Guide, general distribution root `examples/`) are explicitly noted and are deferred only if the canonical eligibility condition in `PACKAGE_BUILDING_STANDARD.md` §3 is met; all mandatory items (README, Package Reference, consumer-needed integration docs, CVH) are present.
- [ ] Distribution/Registry/Version/Downloads/Install presentation is shown only when the Base Artifact itself is published and externally resolvable; Host surfaces do not impersonate the Base Artifact.
- [ ] Generic Package readiness, workflow, and practical consumer-example requirements in `PACKAGE_BUILDING_STANDARD.md` are satisfied.
- [ ] Its reproducible Consumer Verification Harness, as required by `TESTING_STANDARD.md`, consumes the Base Module's Artifact Root itself as an independent Composer dependency; the Host root is not a substitute.
- [ ] All cross-references to canonical Package, Composer, Testing, CI, Presentation, Slim, and Project-Aware standards are current.
