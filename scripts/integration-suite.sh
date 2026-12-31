#!/usr/bin/env bash
# Runs the Integration suite twice on one server. Each round must start and
# finish with no test database left behind. A failed round is checked too, then
# the script stops with the exit code of PHPUnit.
#
#   scripts/integration-suite.sh [phpunit options]
#
# A repository that embeds the package installs its dependencies elsewhere and
# names that Composer directory in EXCHANGE_RATES_VENDOR_DIR.
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
vendor="$(cd "${EXCHANGE_RATES_VENDOR_DIR:-$root/vendor}" && pwd)"
cd "$root"

assert_no_residue() {
    php -r '
require $argv[1] . "/autoload.php";
$left = Maatify\ExchangeRates\Tests\Integration\Support\IntegrationDatabase::leftovers();
if ($left !== []) {
    fwrite(STDERR, "Test databases left behind: " . implode(", ", $left) . PHP_EOL);
    exit(1);
}
' "$vendor"
}

assert_no_residue
for _ in 1 2; do
    tests=0
    "$vendor/bin/phpunit" --bootstrap "$vendor/autoload.php" --testsuite Integration "$@" || tests=$?
    residue=0
    assert_no_residue || residue=$?

    [ "$tests" -eq 0 ] || exit "$tests"
    [ "$residue" -eq 0 ] || exit "$residue"
done
