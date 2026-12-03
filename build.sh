#!/usr/bin/env bash
# Build an install-ready WordPress plugin zip.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")" && pwd)"
cd "$ROOT"

echo "PHP syntax"
while IFS= read -r -d '' file; do
  php -l "$file" >/dev/null
done < <(find . -name '*.php' -not -path './dist/*' -print0)

echo "Catalog tests"
php -d memory_limit=512M tests/run.php

STAGE="dist/smp-ai-models-directory"
rm -rf dist
mkdir -p "$STAGE"
cp -a includes assets data smp-ai-models-directory.php uninstall.php readme.txt "$STAGE/"

(
  cd dist
  rm -f smp-ai-models-directory.zip
  zip -r -X -q smp-ai-models-directory.zip smp-ai-models-directory -x '*.DS_Store'
)

echo "Wrote dist/smp-ai-models-directory.zip"
