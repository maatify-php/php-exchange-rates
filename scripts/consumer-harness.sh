#!/usr/bin/env bash
# The Consumer Verification Harness: installs the package with Composer in a fresh
# project, the way a consumer does, and runs tests/ConsumerHarness/consume.php there
# on a real database. Twice, each time from nothing.
#
#   scripts/with-integration-db.sh scripts/consumer-harness.sh
#
# The database server comes from EXCHANGE_RATES_INTEGRATION_DB_*.
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
work=""
trap '[ -z "$work" ] || rm -rf "$work"' EXIT

for round in 1 2; do
    echo "Consumer round ${round}"
    work="$(mktemp -d)"
    mkdir "$work/package" "$work/app"
    tar -C "$root" -cf - --exclude=./vendor --exclude=./composer.lock --exclude=./.phpunit.cache --exclude=./.php-cs-fixer.cache . | tar -C "$work/package" -xf -
    cp "$root/tests/ConsumerHarness/composer.json" "$root/tests/ConsumerHarness/consume.php" "$work/app/"
    (
        cd "$work/app"
        composer install --no-interaction --no-progress --prefer-dist
        php consume.php
    )
    rm -rf "$work"
    work=""
done
