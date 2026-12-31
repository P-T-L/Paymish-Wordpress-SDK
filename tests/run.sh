#!/usr/bin/env bash
# Starts a throwaway shop in Docker and tests the plugin in it. KEEP=1 leaves it running on http://localhost:8077.
set -euo pipefail
cd "$(dirname "$0")"
dc() { docker compose "$@"; }
wp() { dc run --rm -T cli wp "$@"; }
trap '[ -n "${KEEP:-}" ] || dc down -v >/dev/null 2>&1' EXIT

dc up -d --quiet-pull
until curl -so /dev/null http://localhost:8077/wp-login.php; do sleep 1; done
wp core is-installed 2>/dev/null || wp core install --url=http://localhost:8077 --title=Shop --admin_user=admin --admin_password=admin --admin_email=admin@example.com --skip-email
wp plugin is-installed woocommerce || wp plugin install woocommerce
wp plugin activate woocommerce paymish-for-woocommerce
wp rewrite structure '/%postname%/' >/dev/null
wp eval-file wp-content/plugins/paymish-for-woocommerce/tests/setup.php
wp eval-file wp-content/plugins/paymish-for-woocommerce/tests/test.php
