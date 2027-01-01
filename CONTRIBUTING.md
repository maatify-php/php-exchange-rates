# Contributing to maatify/php-exchange-rates

`maatify/php-exchange-rates` stores the exchange rates of providers with the history of every value in MariaDB or MySQL, and converts amounts exactly with BCMath. It owns its three tables, their writes and their reads. Permissions, the currencies an application knows, the screens and the transport belong to the application. The [Package Reference](EXCHANGE_RATES_PACKAGE_REFERENCE.md) is the complete contract.

## Ways to contribute

Reproducible bug reports, documentation corrections, tests, and changes within the scope of the package are welcome. Discuss a change of the architecture, of a public contract, of the schema or of the boundaries of the package before you write it. Such changes are recorded in the [decisions](https://github.com/maatify-php/php-exchange-rates/blob/main/docs/decisions/DECISIONS_INDEX.md), and [AGENTS.md](https://github.com/maatify-php/php-exchange-rates/blob/main/AGENTS.md) says how the repository is governed.

## Local verification

Work in a Git checkout: a distribution archive leaves out the governance files of the repository. Install the dependencies, then run:

```bash
composer install
composer check:static
composer test
composer test:consumer
```

`composer test` runs the Unit suite and the Integration suite. The Integration suite and the Consumer Verification Harness use a temporary database server through Docker Compose, which `scripts/with-integration-db.sh` starts and removes. Set `EXCHANGE_RATES_INTEGRATION_DB_IMAGE` to another image to verify MariaDB 11.4 or MySQL 8.4. The [Development section of the README](README.md#development-and-testing) lists every command.

Cover a change of behaviour through the public entry point it changes, and use the real database for SQL, constraints, collation and transactions. For a defect, write a test that fails before the fix and passes after it.

Do not commit `composer.lock`. The CI verifies the latest and the lowest supported dependencies.

## Pull requests

Say what the change does, its scope and what you ran. Update the tests, the Package Reference, the Usage Guide, the examples and the Changelog that the change touches. Wait for the checks and the review before you ask for a merge.

Send a vulnerability through the private route in [SECURITY.md](SECURITY.md). Follow the [Code of Conduct](CODE_OF_CONDUCT.md) in every discussion.
