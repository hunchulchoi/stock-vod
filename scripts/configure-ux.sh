#!/usr/bin/env bash
# Existing installs and bootstrap both use this repeatable Korean display setup.
set -euo pipefail
cd "$(dirname "$0")/.."
wp() { docker compose -f docker-compose.yml exec -T wpcli wp "$@"; }
wp language core install ko_KR --activate
wp language plugin install woocommerce ko_KR
wp language plugin install tutor ko_KR
wp language theme install astra ko_KR
# eval-file is streamed to avoid an extra mounted scripts volume.
docker compose -f docker-compose.yml exec -T wpcli wp eval-file - < scripts/configure-ux.php
