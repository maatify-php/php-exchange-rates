<div align="center">

# Exchange Rates

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://www.maatify.dev/company-profile/maatify_logo_white.svg">
  <source media="(prefers-color-scheme: light)" srcset="https://www.maatify.dev/company-profile/maatify_logo_dark.svg">
  <img alt="Maatify.dev" src="https://www.maatify.dev/company-profile/maatify_logo_dark.svg">
</picture>

[![Status](https://img.shields.io/badge/Status-Development-blue)](CHANGELOG.md) [![PHP](https://img.shields.io/badge/PHP-%5E8.4-8892BF)](composer.json) [![License](https://img.shields.io/badge/License-Proprietary-green)](LICENSE) [![PHPStan Level Max](https://img.shields.io/badge/PHPStan-Level%20Max-brightgreen)](phpstan.neon)

[![Maatify Ecosystem](https://img.shields.io/badge/Maatify-Ecosystem-blueviolet)](https://github.com/Maatify-ltd)

[![Usage Guide](https://img.shields.io/badge/Docs-Usage%20Guide-informational)](docs/guides/USAGE_GUIDE.md) [![Examples](https://img.shields.io/badge/Docs-Examples-informational)](examples/) [![Package Reference](https://img.shields.io/badge/Docs-Package%20Reference-informational)](EXCHANGE_RATES_PACKAGE_REFERENCE.md) [![Changelog](https://img.shields.io/badge/Docs-Changelog-informational)](CHANGELOG.md) [![Security Policy](https://img.shields.io/badge/Docs-Security%20Policy-informational)](SECURITY.md) [![Contributing Guide](https://img.shields.io/badge/Docs-Contributing%20Guide-informational)](CONTRIBUTING.md)

PHP library for exchange rates: rate providers, current rates, exact decimal conversion and a history of every value, stored in a MySQL-protocol database.

</div>

---

## Key Features

- Manages **rate providers** (ECB, Fixer.io, Manual, custom APIs) with a priority order
- Stores the **current rate** per currency pair and provider, ordered within its provider
- Keeps the history of every rate in an **append-only** table, with backfill through `recorded_at`: a value that arrives late is recorded and does not replace a newer one
- Exposes a **consumer API** for rate lookup and `bcmath` conversion, which reads only enabled providers and rates
- Offers three **facades** that need no id and no wiring: read and convert, complete writes, and writes inside your own transaction
- Lists, searches, filters and counts for your own screens
- Uses plain PDO: no ORM, no query builder, no container, and no `float` arithmetic

It does not read or join any table of your application. Currency codes are ISO 4217 `CHAR(3)` strings; whether a code is one your application knows is yours to check.

## Requirements

- PHP 8.4 or later within PHP 8, with `ext-bcmath`, `ext-mbstring`, `ext-pdo` and `ext-pdo_mysql`. The suites pass on 8.4, 8.5 and 8.6.
- A MySQL-protocol database through PDO, with `PDO::ERRMODE_EXCEPTION`, autocommit on and the default column names and `NULL`s of PDO. The suites pass on MariaDB 11.4 and 11.8 and on MySQL 8.4; other servers are not verified.
- [`maatify/exceptions`](https://github.com/Maatify/exceptions) `^1.0`, the base of every exception of the package.
- [`maatify/php-persistence`](https://github.com/Maatify-ltd/php-persistence) `^1.1` for transactions, display order and pages.
- [`maatify/shared-common`](https://github.com/Maatify/SharedCommon) `^1.0` for the clock.

## Installation

No version is published yet. After the first release:

```bash
composer require maatify/php-exchange-rates
```

Run the schema files in order:

```sql
SOURCE schema/01_providers.sql;
SOURCE schema/02_rates.sql;
SOURCE schema/03_rate_history.sql;
```

## Quick Usage

```php
use Maatify\ExchangeRates\Facade\{ExchangeRates, ExchangeRatesManager};

$manager = ExchangeRatesManager::fromPdo($pdo);
$manager->addProvider('ECB', 'European Central Bank');   // once
$manager->setRate('ECB', 'USD', 'EGP', '48.756');

$rates = ExchangeRates::fromPdo($pdo);
echo $rates->convert('10.10', 'USD', 'EGP');             // 492.44
```

The [Usage Guide](docs/guides/USAGE_GUIDE.md) goes through the other ways, and [`examples/`](examples) has scripts that run. Inside a transaction of your own, use `ExchangeRatesInTransaction`.

### Rate convention

```
rate = how many target units equal 1 base unit
```

| base | target | rate | meaning |
|---|---|---|---|
| USD | EGP | 48.7500000000 | 1 USD = 48.75 EGP |
| EUR | USD | 1.0820000000  | 1 EUR = 1.082 USD |

## Public Runtime API

| Use | Classes |
|---|---|
| Read and convert | `Facade\ExchangeRates` |
| Write, each call complete | `Facade\ExchangeRatesManager` |
| Write inside your own transaction | `Facade\ExchangeRatesInTransaction` |
| Lists, ids, history and your own wiring | The query and command services of `Provider`, `Rate` and `RateHistory` |
| Failures | `Exception\ExchangeRatesExceptionInterface` and the classes that implement it |

The [Package Reference](EXCHANGE_RATES_PACKAGE_REFERENCE.md) is the complete contract.

### The services

The facades cover rates by code and pair. For lists, ids, history pages and your own wiring, build the services on your own connection. The package needs no container, and an application that has one wires the same classes in it:

```php
use Maatify\ExchangeRates\Provider\Management\Repository\Pdo\{PdoProviderCommandRepository, PdoProviderQueryRepository};
use Maatify\ExchangeRates\Provider\Management\Service\{ProviderCommandService, ProviderQueryService};
use Maatify\ExchangeRates\Rate\Consumer\Repository\Pdo\PdoConsumerRateQueryRepository;
use Maatify\ExchangeRates\Rate\Consumer\Service\ConsumerRateQueryService;
use Maatify\ExchangeRates\Rate\Management\Repository\Pdo\{PdoRateCommandRepository, PdoRateQueryRepository};
use Maatify\ExchangeRates\Rate\Management\Service\{RateCommandService, RateQueryService};
use Maatify\ExchangeRates\RateHistory\Management\Repository\Pdo\{PdoRateHistoryQueryRepository, RateHistoryWriter};
use Maatify\ExchangeRates\RateHistory\Management\Service\RateHistoryQueryService;
use Maatify\SharedCommon\Infrastructure\SystemClock;

$clock = new SystemClock(new DateTimeZone('UTC')); // or the application's own ClockInterface

$providerCommandService = new ProviderCommandService(new PdoProviderCommandRepository($pdo, $clock));
$providerQueryService   = new ProviderQueryService(new PdoProviderQueryRepository($pdo));

$rateCommandService = new RateCommandService(new PdoRateCommandRepository($pdo, new RateHistoryWriter($pdo, $clock), $clock), $clock);
$rateQueryService   = new RateQueryService(new PdoRateQueryRepository($pdo));

$consumerRateQueryService = new ConsumerRateQueryService(new PdoConsumerRateQueryRepository($pdo));
$rateHistoryQueryService  = new RateHistoryQueryService(new PdoRateHistoryQueryRepository($pdo));
```

### Quick examples

#### Consumer API

```php
// Current rate — null = first active provider by display_order
$rate = $consumerRateQueryService->currentRate('USD', 'EGP');
// '48.7500000000' or null

// Convert — bcmath, 2 decimal places
$egp = $consumerRateQueryService->convert('100.00', 'USD', 'EGP', null, 2);
// '4875.00' or null

// All active rates for a base currency
$rates = $consumerRateQueryService->activeRatesForBase('USD');
```

#### Management — Provider

```php
use Maatify\ExchangeRates\Provider\Management\Command\CreateProviderCommand;

$id = $providerCommandService->create(
    new CreateProviderCommand(
        name:        'European Central Bank',
        code:        'ECB',
        description: 'Daily XML feed at ecb.europa.eu',
    )
);

$providerCommandService->updateDisplayOrder($id, 1);
$providerCommandService->updateStatus($id, isActive: false);
$providerCommandService->softDelete($id);
$providerCommandService->restore($id); // comes back inactive and last
$providerCommandService->updateStatus($id, isActive: true);
```

#### Management — Rate

```php
use Maatify\ExchangeRates\Rate\Management\Command\CreateRateCommand;
use Maatify\ExchangeRates\Rate\Management\Command\UpdateRateCommand;

$rateId = $rateCommandService->create(
    new CreateRateCommand(
        providerId:         $id,
        baseCurrencyCode:   'USD',
        targetCurrencyCode: 'EGP',
        rate:               '48.7500000000',
    )
);

// Update rate — new value appended to history with recorded_at
$rateCommandService->updateRate(
    new UpdateRateCommand(id: $rateId, rate: '49.2000000000')
);

// A value with a date older than the latest one is only recorded: the result is HistoryOnly
$rateCommandService->updateRate(
    new UpdateRateCommand(id: $rateId, rate: '47.9000000000', recordedAt: '2024-06-01 00:00:00')
);

$rateCommandService->updateDisplayOrder($rateId, 2);
$rateCommandService->updateStatus($rateId, isActive: false);
$rateCommandService->softDelete($rateId);
$rateCommandService->restore($rateId); // comes back inactive and last, with its history
```

#### Management — Rate History

```php
// Last 30 entries for a pair
$history = $rateHistoryQueryService->listByPair('USD', 'EGP', page: 1, perPage: 30);

// Point-in-time lookup
$rate = $rateHistoryQueryService->findRateAt('USD', 'EGP', '2024-06-01 00:00:00');
```

## Critical Runtime Behavior

### Every write is complete

Each write method saves all of its changes, or none of them. It starts its own transaction, commits it, and rolls it back when something fails, so there is nothing to begin or commit around it:

```php
$rateCommandService->updateRate(new UpdateRateCommand(id: $rateId, rate: '49.3000000000'));
// the new rate and its history row are both saved
```

Several processes can write at the same time. A write that meets a deadlock starts again by itself, up to three times.

A write inside a transaction you opened is refused with `ExchangeRatesTransactionException` before it changes anything. Commit or roll back your own transaction first, or write through [`ExchangeRatesInTransaction`](docs/guides/USAGE_GUIDE.md#your-own-transaction).

### Reads, history and deletion

**Provider `display_order`** — determines which provider wins when the consumer API is called with `providerId = null`. The provider with the lowest `display_order` that has an active, non-deleted rate for the requested pair is used.

**Soft delete + unique pair** — soft-deleted rates cannot be recreated with the same `(base, target, provider_id)` triple because the UNIQUE KEY is not released. Bring the existing row back with `restore()`. This preserves history integrity.

**Consumer provider guard** — the consumer query JOINs `maa_er_providers` and filters `p.is_active = 1 AND p.deleted_at IS NULL`, so deactivating or soft-deleting a provider immediately hides its rates from the consumer API.

**Append-only history** — `recorded_at` is set by the application, not `DEFAULT CURRENT_TIMESTAMP`, to support backfill imports from provider feeds with exact publish timestamps. The current rate is the value of the latest `recorded_at`, which may not be after the time of the clock.

## Exception and Error Propagation

What the package refuses is an exception built on `maatify/exceptions`, so its type carries the answer:

```php
use Maatify\Exceptions\Exception\MaatifyException;

try {
    $rateCommandService->updateRate(new UpdateRateCommand(id: $rateId, rate: '49,2'));
} catch (MaatifyException $e) {
    $e->getHttpStatus(); // 400: the comma is not a decimal point
    $e->getMessage();    // says what is wrong and which format is expected
}
```

Invalid input is 400, and so is a connection the package refuses. A missing or deleted record is 404, and a conflict with stored data is 409. A mistake in the application's own code, such as a write inside an open transaction, is 500. A database failure the package does not expect stays a `PDOException`. The [Package Reference](EXCHANGE_RATES_PACKAGE_REFERENCE.md#3-exceptions) lists every exception and the accepted input.

## Security and Trust Boundaries

- The package checks **no permission**. Check the rights of your own users before you call a write or show a list.
- Values reach the database as bound parameters. A value to be stored that a column cannot hold is refused before that.
- Names and descriptions are stored as given, and an error message can repeat part of a refused value. Escape both where you show them.
- The connection is the application's: its credentials, encryption and database rights are not managed by the package.
- A `PDOException` can carry details of your database. Do not show it to a user.

Report a vulnerability privately, as the [Security Policy](SECURITY.md) says.

## Examples

The scripts in [`examples/`](examples/) run against a real database: a first rate, managing rates, writing inside your own transaction, and the services behind an admin screen. The [Usage Guide](docs/guides/USAGE_GUIDE.md) walks through them.

## Documentation

- [Usage Guide](docs/guides/USAGE_GUIDE.md): the ways through the package, with their boundaries
- [Package Reference](EXCHANGE_RATES_PACKAGE_REFERENCE.md): the public contract of every class, the schema and the exceptions
- [Examples](examples/): runnable scripts
- [Changelog](CHANGELOG.md): what each version changes
- [Security Policy](SECURITY.md) and [Contributing Guide](CONTRIBUTING.md)

## Quality Status

No version is released yet. On every pull request to `main` the [CI workflow](.github/workflows/ci.yml) runs:

- PHPStan at level max with no suppressions, and the code style check
- the Unit suite, and the Integration suite on a real server: PHP 8.4, 8.5 and 8.6 on MariaDB 11.8, and PHP 8.4 also on MariaDB 11.4 and MySQL 8.4
- the latest supported dependencies, and in one job the lowest supported ones
- the Consumer Verification Harness: the package installed with Composer in a fresh project
- a Composer security audit

## Development and Testing

Run these from the package root after `composer install`, with a current Composer; CI uses 2.11.4. The commands that start a database server also need `openssl`:

| Command | What it runs | Needs |
|---|---|---|
| `composer test:unit` | Input rules, serialized output, exceptions, the integration script, what a distribution archive holds, the two release verification commands, and rules of the source: no other clock, no general exception and the naming of the types | PHP, Bash, Git, Composer with zip support and tar |
| `composer test:integration` | The services, the facades and the examples on a real MariaDB or MySQL server built from `schema/`, twice | Docker with Compose |
| `composer test` | Both | Docker with Compose |
| `composer test:consumer` | The Consumer Verification Harness: the package installed with Composer in a fresh project, a consumer workflow with processes that write at once, twice from nothing | Docker with Compose and network |
| `composer analyse` | PHPStan level max on `src`, `tests`, `scripts` and `examples` | PHP only |
| `composer format` | Applies the code style; `composer format:check` only reports | PHP only |
| `composer check:static` | The manifest, the accepted PHP versions, syntax, whitespace, `analyse` and `format:check` | PHP and Bash |
| `composer check:package` | `check:static` and `test:unit` | PHP, Bash, Git, Composer with zip support and tar |
| `composer check:behavior` | `analyse`, `test` and `test:consumer` | Docker with Compose and network |
| `composer lint:workflows` | Every workflow file, with a pinned actionlint | PHP, Bash and network |
| `composer verify:release-artifact` | [Release Artifact Verification](#release-verification) of a commit for an exact version | Git, Composer and tar |
| `composer verify:published-artifact` | [Published Artifact Verification](#release-verification) of a published version | Git, Composer with zip support and network |

`scripts/in-clean-copy.sh <latest|lowest> <command>` runs a command on a temporary copy of the package that resolves its own dependencies, at their latest or lowest supported versions. Before the command it runs, in this order: `composer validate --strict`, the dependency resolution, `composer check-platform-reqs`, `scripts/verify-extensions.php` and `composer audit --abandoned=fail`. The extension check is separate because Composer also accepts a polyfill for `mbstring`.

The jobs of the [CI workflow](.github/workflows/ci.yml) run these commands, so each can be repeated locally:

| Job | Command |
|---|---|
| Quality | `scripts/in-clean-copy.sh latest composer check:package` |
| Workflow files | `scripts/lint-workflows.sh` |
| PHP 8.4, lowest dependencies | `scripts/in-clean-copy.sh lowest composer check:behavior` |
| PHP 8.4, 8.5 and 8.6, latest dependencies | `scripts/in-clean-copy.sh latest composer check:behavior` |

The PHP jobs run on MariaDB 11.8, and PHP 8.4 also on MariaDB 11.4 and MySQL 8.4; `EXCHANGE_RATES_INTEGRATION_DB_IMAGE` picks the server.

The Quality job and the PHP jobs first run `scripts/verify-php-runtime.sh <minor>`, which records the installed PHP and refuses any other minor version or a pre-release.

`test:integration` starts its own temporary server, waits until it is healthy, and removes it at the end, also when a test fails. Set `EXCHANGE_RATES_INTEGRATION_DB_IMAGE` to try another MariaDB or MySQL image.

To run the suite on a server you already have, and that nothing else uses meanwhile, set `EXCHANGE_RATES_INTEGRATION_DB_HOST`, `_PORT`, `_USER` and `_PASSWORD`, then run `vendor/bin/phpunit --testsuite Integration`. The user needs permission to create databases and triggers. The tests work only in databases they create themselves (`exchange_rates_it_…`) and remove them afterwards. A missing setting is an error, never a skipped test.

### Release verification

Two checks surround a release ([CI Workflow Standard](https://github.com/maatify-php/php-exchange-rates/blob/main/docs/php-engineering-standards/standards/packages/CI_WORKFLOW_STANDARD.md) §2.5 and §2.6). Neither of them tags, releases or publishes anything.

#### Before the release: the artifact

Check out the commit of `main` to be released, without local changes, and set `VERSION` to the exact version. Fetch, confirm with `git merge-base --is-ancestor HEAD origin/main` that the commit is on `main`, then run:

```bash
composer verify:release-artifact -- "$VERSION" "$(git rev-parse HEAD)" --output="../release-$VERSION"
```

It builds the git archive and the Composer archive of that commit and writes both, with `evidence.json`, to `--output`, which has to be new or empty. The [Release Artifact Verification workflow](.github/workflows/release-verification.yml), started by hand with a version and a commit of `main`, runs the same command and keeps the evidence as an artifact of the run for 90 days.

Every obligation of a release has a proof mode. A mechanical one is checked by the command, a review one is judged by the Lead:

| Obligation | Proof | What the command checks |
|---|---|---|
| `RP-MANIFEST` | mechanical | name, type and `support.source` in `composer.json`, no `version`, no unreleased requirement, `composer validate --strict` |
| `RP-FILES` | mechanical | in both archives: every required file, every file of `src/`, `schema/` and `examples/`, the target of every local link of a shipped document, and a link to `DEPRECATIONS.md` from the README or the Package Reference when the repository has one |
| `RP-DIST` | mechanical | both archives hold only files of the commit, byte for byte, and no governance, agent instructions, lock file, file of a machine or an editor, or private key |
| `RP-ID-TARGET` | mechanical and review | `README.md` names the version outside fenced code blocks |
| `RP-INSTALL` | mechanical and review | `README.md` has a `composer require` of exactly that version |
| `RP-CL-STRUCT` | mechanical | one section `## [version]`, without a date, first below `[Unreleased]` |
| `RP-SEC-LIFECYCLE` | mechanical and review | `SECURITY.md` names the version outside fenced code blocks; for a stable version its line, such as `1.x`, also counts |
| `RP-NO-FALSE-PUB`, `RP-TIME-SCOPE`, `RP-CL-SEMANTIC` | review | reported as pending. The command lists the sections and links of the changelog for `RP-CL-SEMANTIC` |

Exit code 0 means that the mechanical checks pass, not that the commit is release-qualified. The Lead reads the release documents, judges the review obligations, and checks the publication state and the supported release lines. The work record of the acceptance names the package, the version, the commit, the SHA-256 of `evidence.json` that the command prints, and the verdict on each review obligation. Exit code 1 is a failed check, 2 a verification that could not run.

Keep `evidence.json` and both archives with that record. The published verification needs the exact file, and the workflow keeps its copy for 90 days only.

#### After the publication: what Composer installs

```bash
composer verify:published-artifact -- --evidence="../release-$VERSION/evidence.json" --evidence-sha256="$EVIDENCE_SHA256" --acceptance="$ACCEPTANCE" --output="../published-$VERSION"
```

`EVIDENCE_SHA256` is the hash the acceptance records, and `ACCEPTANCE` says where that record is.

In a new project with its own Composer home and cache, and without the `COMPOSER_*` settings of the caller (`COMPOSER_AUTH` aside), it installs exactly that version with `dist` preferred and no fallback to source. The extensions of the machine are ignored (`--ignore-platform-req=ext-*`), as nothing of the package runs. It passes only when the package was installed from `dist`, every `dist` and `source` reference the channel exposes is the qualified commit, the tag `v<version>` of the source repository points to it, and the installed files are exactly the files of the qualified git archive. It writes `pav.json`, which records the repository and commit of the tag it read, with the project's `composer.json`, `composer.lock`, `installed.json` and the Composer log.

A `NOT PASS` names a cause: `content` when the tag does not hold the qualified commit, `channel` when the tag does but the installed package differs from the qualified one, and `undetermined` otherwise. When Composer does not install the version, the publication state has to be verified again. A version without `dist` does not pass, as the package declares no source-only delivery.

Options: `--channel=<url>` installs from one Composer repository instead of Packagist, which then has to serve the dependencies too; `--source=<url>` reads the tag from another address of the repository, such as a local clone (the channel still has to name the repository of `support.source`); `--distribution=composer-archive` compares with the Composer archive; `--composer=<phar>` runs another Composer.

### Source layout

```text
src/
├── Facade/        ExchangeRates · ExchangeRatesManager · ExchangeRatesInTransaction
├── Provider/      Management/ (Command · DTO · Repository · Service)
├── Rate/          Management/ (Command · DTO · Repository · Service) · Consumer/ (DTO · Repository · Service)
├── RateHistory/   Management/ (DTO · Repository · Service)
├── Exception/     every exception of the package
├── Enum/          error codes · the result of a rate update
├── Common/        internal input rules
├── Service/       internal: the writes by code and pair
└── Repository/    internal: transactions, the lock on the order, pages
```

## License

This package is proprietary. Obtain written authorization before use by requesting a free license from [support@maatify.dev](mailto:support@maatify.dev). Include your organization name, if applicable, and an email address for the person who should receive security advisories and critical update notices. Maatify Ltd. uses those details to administer licenses and send those notices. See [LICENSE](LICENSE) for the terms.

## Author

Engineered by **Mohamed Abdulalim** ([@megyptm](https://github.com/megyptm))<br>
Backend Lead & Technical Architect<br>
[https://www.maatify.dev](https://www.maatify.dev)

---

<div align="center">

[Built with ❤️ by Maatify.dev — Unified Ecosystem for Modern PHP Libraries](https://www.maatify.dev)

</div>
