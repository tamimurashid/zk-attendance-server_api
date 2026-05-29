#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")"

PHP_BIN="/Applications/MAMP/bin/php/php8.3.14/bin/php"
if [ ! -x "$PHP_BIN" ]; then
  PHP_BIN="$(command -v php)"
fi

exec "$PHP_BIN" -S 0.0.0.0:8086 index.php
