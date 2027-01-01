# QRavate for WordPress and WooCommerce

A GS1 Digital Link QR code for every WooCommerce product with a GTIN, created from your catalogue, and the wine e-label on your product pages. The plugin connects the store to [QRavate](https://www.qravate.com) with OAuth (scope `products:sync`): no key to copy. It sends the products with a GTIN, the site and admin addresses when connecting, and the admin language and software versions with each call; never customer, order or payment data.

- Reads WooCommerce's native “GTIN, UPC, EAN, or ISBN” field (WooCommerce 9.2+), on products and variations.
- First sync from the settings page, in batches of 50 (does not depend on WP-Cron); then each saved product is sent in the background (Action Scheduler); statuses are read back daily.
- QRavate is the reference: deleting a product in WooCommerce changes nothing in QRavate; printed QR codes keep working.
- A change of site address (staging copy, migration) pauses the sync until the admin says “same store” or “copy”; a copy is disconnected locally, without revoking the real store's connection.
- Settings: WooCommerce › Settings › Integration › QRavate. Block “QRavate product information” for block themes.

Integrations API used by the plugin: [OpenAPI specification](https://github.com/QRavate/openapi), section “Integrations”.

## Development

Requirements: Docker.

```sh
docker compose run --rm tools composer install
docker compose run --rm tools vendor/bin/phpcs     # coding standards
docker compose run --rm tools vendor/bin/phpunit   # unit tests
./bin/build-zip.sh                                 # dist/qravate: the plugin as published on wordpress.org
```

## Translations

Source strings are in English. Translations are delivered by translate.wordpress.org and are not bundled in the distributed plugin; `languages/` keeps the template and the French translation to import there. After changing strings: `wp i18n make-pot . languages/qravate.pot --exclude=dist,tests,bin,vendor`, then update `languages/qravate-fr_FR.po`.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
