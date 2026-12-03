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

# Ship a minified stylesheet. The source file stays readable.
php -r '
$path = $argv[1];
$css = file_get_contents($path);
if (!is_string($css) || $css === "") {
    fwrite(STDERR, "Could not read CSS for minification\n");
    exit(1);
}
$css = preg_replace("#/\\*.*?\\*/#s", "", $css);
$css = preg_replace("/\\s+/", " ", $css);
$css = preg_replace("/\\s*([{}:;,])\\s*/", "$1", $css);
$css = str_replace(";}", "}", $css);
$css = trim($css);
if ((!str_contains($css, "max-width:1280px") && !str_contains($css, "max-width:var(--smp-max-width,1280px)")) || !str_contains($css, "margin-inline:auto") || str_contains($css, ".smp-hero")) {
    fwrite(STDERR, "Minified CSS is missing the v1.0.3 layout rules\n");
    exit(1);
}
$open = substr_count($css, "{");
$close = substr_count($css, "}");
if ($open === 0 || $open !== $close) {
    fwrite(STDERR, "Minified CSS has unbalanced braces\n");
    exit(1);
}
file_put_contents($path, $css . "\n");
' "$STAGE/assets/css/app.css"

(
  cd dist
  rm -f smp-ai-models-directory.zip
  zip -r -X -q smp-ai-models-directory.zip smp-ai-models-directory -x '*.DS_Store'
)

echo "Wrote dist/smp-ai-models-directory.zip"
