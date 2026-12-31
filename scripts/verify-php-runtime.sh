#!/usr/bin/env bash
# Records the PHP version that is really installed and fails unless it is a stable
# release of the expected minor version.
#
#   scripts/verify-php-runtime.sh <minor, such as 8.4>
set -euo pipefail

expected="${1:?usage: $0 <minor>}"
actual="$(php -r 'echo PHP_VERSION;')"
echo "Installed PHP: ${actual}"

if ! [[ "$actual" =~ ^${expected//./\\.}\.[0-9]+$ ]]; then
    echo "Expected a stable PHP ${expected} release." >&2
    exit 1
fi
