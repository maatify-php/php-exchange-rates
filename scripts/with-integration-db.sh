#!/usr/bin/env bash
# Runs a command against a disposable MariaDB server, or a MySQL one when
# EXCHANGE_RATES_INTEGRATION_DB_IMAGE names it:
#
#   scripts/with-integration-db.sh <command> [args...]
#
# check prerequisites -> start the server -> wait until it is healthy ->
# run the command -> remove the server and its data, on success and on failure.
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

if [ "$#" -eq 0 ]; then
    echo "usage: $0 <command> [args...]" >&2
    exit 64
fi

for tool in docker openssl; do
    if ! command -v "$tool" >/dev/null 2>&1; then
        echo "Missing prerequisite: $tool" >&2
        exit 69
    fi
done
if ! docker compose version >/dev/null 2>&1; then
    echo "Missing prerequisite: the Docker Compose plugin (docker compose)" >&2
    exit 69
fi
if ! docker info >/dev/null 2>&1; then
    echo "Missing prerequisite: a reachable Docker daemon" >&2
    exit 69
fi

project="maatify-exchange-rates-it-$$-$(date +%s)"
compose=(docker compose --project-name "$project" --file "$root/compose.integration.yaml")

EXCHANGE_RATES_INTEGRATION_DB_PASSWORD="$(openssl rand -hex 16)"
export EXCHANGE_RATES_INTEGRATION_DB_PASSWORD

teardown() {
    local status=$?
    trap - EXIT
    if [ "$status" -ne 0 ]; then
        "${compose[@]}" logs --no-color --tail 40 database >&2 || true
    fi
    if ! "${compose[@]}" down --volumes --remove-orphans >/dev/null 2>&1; then
        echo "Teardown failed: Compose project '$project' may still hold resources" >&2
        [ "$status" -ne 0 ] || status=70
    fi
    exit "$status"
}
trap teardown EXIT

if ! startup="$("${compose[@]}" up --detach --wait 2>&1)"; then
    printf 'The database server did not start:\n%s\n' "$startup" >&2
    exit 70
fi

endpoint="$("${compose[@]}" port database 3306)"
export EXCHANGE_RATES_INTEGRATION_DB_HOST="${endpoint%:*}"
export EXCHANGE_RATES_INTEGRATION_DB_PORT="${endpoint##*:}"
export EXCHANGE_RATES_INTEGRATION_DB_USER="root"

cd "$root"
"$@"
