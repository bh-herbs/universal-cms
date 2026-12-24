#!/usr/bin/env bash
# Packs every module into build/modules/<name>-<version>.zip, ready for System -> Modules -> Install from zip.
# Usage: scripts/build-modules.sh [module ...]
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="$ROOT/build/modules"
mkdir -p "$OUT"
cd "$ROOT/modules"

for name in "${@:-*}"; do
    for manifest in $name/module.json; do
        module="$(dirname "$manifest")"
        version="$(grep -oP '"version":\s*"\K[^"]+' "$manifest")"
        rm -f "$OUT/$module"-*.zip
        zip -qr "$OUT/$module-$version.zip" "$module"
        echo "build/modules/$module-$version.zip"
    done
done
