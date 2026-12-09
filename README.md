# QRavate for WordPress and WooCommerce

A GS1 Digital Link QR code for every WooCommerce product with a GTIN, created from your catalogue, and the wine e-label on your product pages. The plugin connects the store to [QRavate](https://www.qravate.com) with OAuth (scope `products:sync`): no key to copy, and nothing but the products leaves the store.

- Reads WooCommerce's native “GTIN, UPC, EAN, or ISBN” field (WooCommerce 9.2+), on products and variations.
- First sync from the settings page, in batches of 50 (does not depend on WP-Cron); then each saved product is sent in the background (Action Scheduler); statuses are read back daily.
- QRavate is the reference: deleting a product in WooCommerce changes nothing in QRavate; printed QR codes keep working.
- A change of site address (staging copy, migration) pauses the sync until the admin says “same store” or “copy”; a copy is disconnected locally, without revoking the real store's connection.
- Settings: WooCommerce › Settings › Integration › QRavate. Block “QRavate product information” for block themes.

Integrations API used by the plugin: [OpenAPI specification](https://github.com/QRavate/openapi), section “Integrations”.

## Development

Requirements: Docker. The store runs next to a local QRavate (port 8710).

```sh
docker compose up -d
./bin/dev-setup.sh                         # WordPress, WooCommerce, the plugin and test products
docker compose run --rm tools composer install
docker compose run --rm tools vendor/bin/phpcs
docker compose run --rm tools vendor/bin/phpunit
./bin/build-zip.sh                          # dist/qravate: the plugin as published on wordpress.org
docker compose down
```

- The store is at `http://boutique.test:8720` (QRavate accepts it as a product page; add `127.0.0.1 boutique.test` to your hosts file), the admin at `http://localhost:8720/wp-admin` (admin / admin): OAuth only allows an HTTP return address on the machine itself.
- Inside the WordPress container, a relay forwards `localhost:8710` to QRavate on the host, so that the server and the browser use the same address.
- `QRAVATE_BASE_URL` (wp-config.php) points the plugin to another QRavate than production. It is a development constant, never a setting.

End-to-end tests (browser, against a local QRavate) live with QRavate's own test suite.

## Translations

Source strings are in English. The French translation is shipped in `languages/` until it is available on translate.wordpress.org. After changing strings: `wp i18n make-pot . languages/qravate.pot --exclude=dist,tests,bin,vendor`, update `languages/qravate-fr_FR.po`, then `wp i18n make-mo languages/` and `wp i18n make-json languages/qravate-fr_FR.po languages/`.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
