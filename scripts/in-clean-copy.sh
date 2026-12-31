#!/usr/bin/env bash
# Runs a command on the package alone: in a temporary copy, with dependencies the
# copy resolves itself. The package directory is not changed.
#
#   scripts/in-clean-copy.sh <latest|lowest> <command> [args...]
#
# latest resolves for the PHP that runs it, lowest for the lowest PHP version the
# package supports. Both check the real platform and the advisories first.
set -euo pipefail

if [ "$#" -lt 2 ] || { [ "$1" != latest ] && [ "$1" != lowest ]; }; then
    echo "usage: $0 <latest|lowest> <command> [args...]" >&2
    exit 64
fi
dependencies="$1"
shift

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
copy="$(mktemp -d)"
trap 'rm -rf "$copy"' EXIT

tar -C "$root" -cf - --exclude=./vendor --exclude=./composer.lock --exclude=./.phpunit.cache --exclude=./.php-cs-fixer.cache . | tar -C "$copy" -xf -
cd "$copy"

# A Git checkout names the version of the package. A plain copy has no Git data.
export COMPOSER_ROOT_VERSION="${COMPOSER_ROOT_VERSION:-1.0.0}"

composer validate --strict
echo "PHP $(php -r 'echo PHP_VERSION;'), ${dependencies} dependencies"
if [ "$dependencies" = lowest ]; then
    composer update --prefer-lowest --prefer-stable --no-interaction --prefer-dist --no-progress
else
    composer config --unset platform.php
    composer update --no-interaction --prefer-dist --no-progress
fi
composer check-platform-reqs
php scripts/verify-extensions.php
composer audit --no-interaction --abandoned=fail

"$@"
