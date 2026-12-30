=== QRavate – Wine E-labels & QR Codes for GS1 Digital Link ===
Contributors: qravatehq
Tags: woocommerce, gs1, qr code, e-label, wine
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A GS1 Digital Link QR code for every WooCommerce product with a GTIN, and the wine e-label on your product pages.

== Description ==

Your catalogue is already in WooCommerce, with its barcodes. QRavate uses them: every product and variation with a GTIN gets its **[GS1 Digital Link](https://www.qravate.com/en/gs1-digital-link) QR code**, with no spreadsheet and no typing, and your product pages show the link to the product's **[wine e-label](https://www.qravate.com/en/wine-e-label)** (ingredients and nutrition).

* **The GTIN you already have**: the “GTIN, UPC, EAN, or ISBN” field of WooCommerce (9.2 and later), on products and variations. Nothing more to type.
* **Synced when you save**: a new or updated product is sent to QRavate in the background.
* **Links you change without reprinting**: in QRavate, choose where each QR code leads (product page, e-label, instructions, by language). The printed code never changes.
* **Download the QR code** of each product (SVG) for your labels and packaging, from the product page in your admin.
* **The e-label on your store**: a link on the product page, or the “QRavate product information” block in block themes.
* **Open to every QRavate plan, Free included**: the plan only sets the number of products with a GS1 QR code.

QRavate is the reference: deleting a product in WooCommerce changes nothing in QRavate, and printed QR codes keep working. Uninstalling the plugin stops the sync, nothing else.

GS1 and GS1 Digital Link are trademarks of GS1 AISBL. QRavate is not affiliated with or endorsed by GS1: the plugin creates QR codes that follow the public GS1 Digital Link standard.

= Learn more =

* [QRavate for WooCommerce](https://www.qravate.com/en/integrations/woocommerce): what the plugin does, step by step.
* [Choosing where a GS1 QR code leads](https://www.qravate.com/en/help/gs1-links).
* [Creating a wine e-label](https://www.qravate.com/en/help/e-label-create).

= Copies of your site =

If the site's address changes (staging copy, migration), sync pauses and the plugin asks whether this is the same store or a copy. A copy is disconnected locally, without affecting the real store.

== External services ==

This plugin connects your store to **[QRavate](https://www.qravate.com/en)**, the service that creates and hosts the QR codes and e-labels. It is required: without it the plugin does nothing.

* **When**: when you connect the store (once), when you sync the catalogue from the settings, when you create or update a product that has a GTIN, once a day to read back the statuses of your QR codes, and when a QR code image is needed in the admin.
* **What is sent**: for each product or variation with a GTIN, its GTIN, its name, the address of its main image and the address of its product page. When connecting: the address of your site and of its admin page (to come back after signing in). With every call: the language of your admin, and the versions of the plugin, WordPress and WooCommerce.
* **What is never sent**: no customer, order, visitor or payment data.
* **Where**: to www.qravate.com, hosted on Cloudflare's network.

QRavate's [terms of service](https://www.qravate.com/en/legal/terms) and [privacy policy](https://www.qravate.com/en/legal/privacy).

== Installation ==

1. Install and activate the plugin, with WooCommerce 9.2 or later.
2. Open **WooCommerce › Settings › Integration › QRavate** and click **Connect to QRavate**.
3. Sign in to QRavate (or create a free account) and choose the workspace: the first sync starts by itself.

== Frequently Asked Questions ==

= Is the plugin free? =

Yes. It connects to every QRavate plan, Free included. The [plan](https://www.qravate.com/en/pricing) sets the number of products with a GS1 QR code; beyond it, products wait in your QRavate catalogue and the plugin tells you.

= Which products are synced? =

Published products and variations that have a valid GTIN. Variable products are synced variation by variation: each variation with its own GTIN is a separate product for GS1.

= If I change a product's address, does the QR code change? =

No. The product page address is the default link when the QR code is created; after that, you choose in QRavate where each link leads.

= Does it work without WooCommerce? =

Not yet: this version syncs a WooCommerce catalogue. A block for WordPress sites without a store is planned.

== Screenshots ==

1. The product page of the store, with the QR code and the link to the wine e-label.
2. The products list: the status of each GS1 QR code, next to the GTIN.
3. A product in the admin: its QR code, ready to download for the label.
4. The store connected to QRavate, and what the product pages show.
5. Before connecting: what is sent to QRavate, and what never is.

== Changelog ==

= 0.1.4 =
* The description links to the QRavate guides, terms and privacy policy. No change in the plugin itself.

= 0.1.3 =
* The e-label link is aligned with the QR code on the product page of the store.
* The links of the QRavate box are spaced out on the product screen of the admin.
* A saved product is sent to QRavate right away, even on a store with few visits.
* Fix: the daily update of the QR code statuses did not start again after the plugin was deactivated and reactivated.
* Fix: the plan's name and the plan-limit message could show in the site's language instead of the user's.
* Tested with WooCommerce 11.4.

= 0.1.2 =
* The plugin is renamed “QRavate – Wine E-labels & QR Codes for GS1 Digital Link”, and the readme states that QRavate is not affiliated with GS1.
* The settings page now lists exactly what is sent to QRavate when you connect the store.
* QRavate notices (WooCommerce missing, connection stopped, site address changed) only show on the Plugins, WooCommerce settings and Products screens.
* Translations are no longer bundled: WordPress.org delivers them.

= 0.1.1 =
* Fix: the GS1 QR column of the products list was too narrow to read.
* Fix: a product saved while the store is disconnected no longer leaves a failed background task.
* The settings now explain that, with a block theme, the product information shows on its own.
* Fix: in French, the e-label link and the block placeholder showed in English.

= 0.1.0 =
* First version: connection, catalogue sync, product statuses and QR download, e-label on the product page.
