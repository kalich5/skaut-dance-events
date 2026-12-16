#!/usr/bin/env bash
# Builds the installable plugin ZIP: dist/skaut-dance-events.zip (ADR-0042).
# The package is the committed tree without export-ignored files (.gitattributes)
# plus the compiled scripts in build/, which git ignores.
# Usage: bin/package.sh [--skip-build]
set -euo pipefail

cd "$(dirname "$0")/.."
slug="skaut-dance-events"

if [ "${1:-}" != "--skip-build" ]; then
	npm ci
	npm run build
fi

for entry in hall-editor hall-map-editor hall-map-view order-editor checkin-scan; do
	if [ ! -f "build/${entry}.js" ] || [ ! -f "build/${entry}.asset.php" ]; then
		echo "Missing build/${entry}.js or its asset file; run npm run build." >&2
		exit 1
	fi
done

rm -rf "dist/${slug}" "dist/${slug}.zip"
mkdir -p "dist/${slug}"
git archive HEAD | tar -x -C "dist/${slug}"
cp -R build "dist/${slug}/build"

(cd dist && zip -qr "${slug}.zip" "${slug}")
echo "dist/${slug}.zip"
