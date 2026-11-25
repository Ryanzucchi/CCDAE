#!/usr/bin/env bash

set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$root"

failures=0

if find resources/js/maps -type f -print -quit 2>/dev/null | grep -q .; then
    echo "Local map JavaScript files must be implemented by GeoVeil." >&2
    failures=1
fi

if grep -R -n -E 'resources/js/maps|@vite\([^)]*maps|map-districts-injector' \
    app resources/views routes vite.config.js config --exclude='welcome.blade.php' >/dev/null 2>&1; then
    echo "The application still references a local map runtime or injector." >&2
    failures=1
fi

if ! grep -q "@geoveil/core/entry" resources/js/geoveil.js; then
    echo "The Vite GeoVeil entrypoint is not provided by the package." >&2
    failures=1
fi

if grep -R -n -E 'heroicon|<x-filament::icon' app resources/views config >/dev/null 2>&1; then
    echo "Application icons must come from Iconsax." >&2
    failures=1
fi

if ! grep -q '"iconsax"' package.json || ! grep -q 'saade/blade-iconsax' composer.json; then
    echo "Iconsax dependencies are not declared in both frontend and PHP manifests." >&2
    failures=1
fi

if (( failures )); then
    exit 1
fi

echo "GeoVeil boundary checks passed."
