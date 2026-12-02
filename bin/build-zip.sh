#!/usr/bin/env bash
# Build an installable plugin zip at build/alad-woocommerce.zip from the
# committed tree (dev files are excluded via export-ignore in .gitattributes).
set -euo pipefail
cd "$(dirname "$0")/.."
mkdir -p build
git archive --format=zip --prefix=alad-woocommerce/ -o build/alad-woocommerce.zip HEAD
echo "build/alad-woocommerce.zip"
