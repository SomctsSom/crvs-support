#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
exec php -S 0.0.0.0:${PORT:-8092} -t public bin/dev-router.php
