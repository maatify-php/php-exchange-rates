# Security Policy

[![Maatify PHP Exchange Rates](https://img.shields.io/badge/Maatify-PHP_Exchange_Rates-blue?style=for-the-badge)](https://github.com/maatify-php/php-exchange-rates)
[![Maatify Ecosystem](https://img.shields.io/badge/Maatify-Ecosystem-9C27B0?style=for-the-badge)](https://github.com/Maatify-ltd)

## Supported versions

No version of `maatify/php-exchange-rates` is published yet, so there is no supported release line.

## Reporting a vulnerability

Report suspected vulnerabilities privately to [support@maatify.dev](mailto:support@maatify.dev). Keep vulnerability details out of public issues and pull requests. Include the affected commit, the affected capability and enough information to reproduce the behaviour with synthetic data. Remove credentials and private data before you send a report. Coordinate disclosure with the maintainers.

## Scope

This policy covers the code and the schema in this repository. Report an issue of a dependency through that dependency's security policy.

The application that uses the package decides who may call it: the package checks no permission and records whatever a caller is allowed to send. [Security and trust boundaries](README.md#security-and-trust-boundaries) says what the package does and what it leaves to the application.
