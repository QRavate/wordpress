#!/bin/sh
# Builds the plugin as distributed on wordpress.org: dist/qravate/ and dist/qravate.zip, without the files listed in
# .distignore (development tools, tests, CI).
set -eu
cd "$(dirname "$0")/.."
rm -rf dist
mkdir -p dist/qravate
EXCLUDES=$(mktemp)
sed -e 's#^/##' -e '/^$/d' .distignore > "$EXCLUDES"
echo "dist" >> "$EXCLUDES"
tar --exclude-from="$EXCLUDES" -cf - . | tar -xf - -C dist/qravate
rm -f "$EXCLUDES"
(cd dist && zip -qr qravate.zip qravate 2>/dev/null || tar -czf qravate.tar.gz qravate)
find dist/qravate -type f | sed 's#^dist/qravate/##' | sort
