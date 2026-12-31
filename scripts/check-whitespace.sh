#!/usr/bin/env bash
# No trailing whitespace in the text files of the package. It reads the files
# themselves, so it works in a Git checkout and in a plain copy alike.
#
# grep answers 0 for a match, 1 for none and more when it could not read. Only 1
# is a pass.
set -uo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.." || exit 1

grep -rnIE '[[:blank:]]+$' . \
    --exclude-dir=vendor --exclude-dir=.git --exclude-dir=.phpunit.cache \
    --exclude=composer.lock --exclude=.php-cs-fixer.cache
status=$?

if [ "$status" -eq 0 ]; then
    echo "Trailing whitespace in the lines above." >&2
    exit 1
fi
[ "$status" -eq 1 ]
