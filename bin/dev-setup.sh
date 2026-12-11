#!/bin/sh
# Installs the development store: WordPress, WooCommerce, the plugin, and test products (simple, variable, invalid GTIN,
# no GTIN). Run once after `docker compose up -d`.
set -eu
cd "$(dirname "$0")/.."
# The store is at boutique.test (QRavate accepts it as a product page, not localhost); the admin stays at localhost
# (OAuth only allows an HTTP return address on the machine itself).
SITE_URL="${SITE_URL:-http://boutique.test:8720}"
ADMIN_URL="${ADMIN_URL:-http://localhost:8720}"
wp() { docker compose run --rm -T cli php -d memory_limit=512M /usr/local/bin/wp "$@" < /dev/null; }

until docker compose exec -T db mariadb -uwordpress -pwordpress -e 'select 1' wordpress >/dev/null 2>&1; do sleep 2; done
until docker compose exec -T wordpress test -f /var/www/html/wp-config.php; do sleep 2; done

if ! wp core is-installed 2>/dev/null; then
	wp core install --url="$ADMIN_URL" --title="Domaine de test" --admin_user=admin --admin_password=admin --admin_email=admin@example.com --skip-email
fi
wp language core install fr_FR --activate >/dev/null 2>&1 || true
wp option update home "$SITE_URL"
wp option update siteurl "$ADMIN_URL"
wp rewrite structure '/%postname%/' --hard
# Versions and theme of the CI matrix: WP_VERSION (e.g. 6.5), WC_VERSION (e.g. 9.2.0), THEME (e.g. storefront).
if [ -n "${WP_VERSION:-}" ]; then
	wp core update --version="$WP_VERSION" --force
fi
if [ -n "${WC_VERSION:-}" ]; then
	wp plugin install woocommerce --version="$WC_VERSION" --force --activate
else
	wp plugin install woocommerce --activate
fi
if [ -n "${THEME:-}" ]; then
	# Without loading the plugins: lighter (WooCommerce is not needed to unpack a theme).
	wp theme is-installed "$THEME" --skip-plugins || wp theme install "$THEME" --skip-plugins
	wp theme is-installed "$THEME" --skip-plugins
fi
wp plugin activate qravate
wp option update woocommerce_coming_soon no
wp option update woocommerce_onboarding_profile '{"skipped":true}' --format=json

# Test catalogue: GTINs with a valid check digit, one invalid, one product without GTIN, a variable wine with vintages.
if [ "$(wp post list --post_type=product --format=count)" = "0" ]; then
	wp eval-file /var/www/html/wp-content/plugins/qravate/bin/dev-products.php
fi
# WooCommerce finishes its installation in a request of the site, and may save the active plugins and the theme as they
# were before: check them at the end, and set them again if needed.
sleep 5
wp plugin is-active qravate || wp plugin activate qravate
if [ -n "${THEME:-}" ]; then
	[ "$(wp option get stylesheet)" = "$THEME" ] || wp theme activate "$THEME"
	[ "$(wp option get stylesheet)" = "$THEME" ]
fi
wp plugin is-active qravate
echo "Store ready: $SITE_URL, admin $ADMIN_URL/wp-admin (admin / admin)"
