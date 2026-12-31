#!/usr/bin/env bash
# Lints the package's workflow files with actionlint, at a pinned version whose
# download is checked before it runs.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."

shopt -s nullglob
workflows=(.github/workflows/*.yml .github/workflows/*.yaml)
if [ "${#workflows[@]}" -eq 0 ]; then
    echo "No workflow files in .github/workflows" >&2
    exit 1
fi

version="1.7.12"
case "$(uname -s)-$(uname -m)" in
    Linux-x86_64)  build="linux_amd64";  sha256="8aca8db96f1b94770f1b0d72b6dddcb1ebb8123cb3712530b08cc387b349a3d8" ;;
    Linux-aarch64) build="linux_arm64";  sha256="325e971b6ba9bfa504672e29be93c24981eeb1c07576d730e9f7c8805afff0c6" ;;
    Darwin-arm64)  build="darwin_arm64"; sha256="aba9ced2dee8d27fecca3dc7feb1a7f9a52caefa1eb46f3271ea66b6e0e6953f" ;;
    *) echo "No pinned actionlint build for $(uname -s)-$(uname -m)" >&2; exit 69 ;;
esac

work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

archive="$work/actionlint.tar.gz"
curl -fsSL --retry 3 -o "$archive" "https://github.com/rhysd/actionlint/releases/download/v${version}/actionlint_${version}_${build}.tar.gz"
actual="$(php -r 'echo hash_file("sha256", $argv[1]);' "$archive")"
if [ "$actual" != "$sha256" ]; then
    echo "actionlint ${version} (${build}) does not match its checksum" >&2
    exit 1
fi

tar -xzf "$archive" -C "$work" actionlint
"$work/actionlint" -color "${workflows[@]}"
echo "actionlint ${version}: ${#workflows[@]} workflow file(s) are valid"
