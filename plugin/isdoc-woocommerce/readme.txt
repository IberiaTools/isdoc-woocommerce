=== ISDOC WooCommerce ===
Contributors: iberiatools
Tags: woocommerce, isdoc, invoice, czech, xml
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.0
Requires Plugins: woocommerce
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Generate valid Czech ISDOC 6.0.2 XML e-invoices directly from WooCommerce orders (HPOS compatible, zero external tracking).

== Description ==

**ISDOC WooCommerce** exports valid Czech **ISDOC 6.0.2** XML electronic invoices (`http://isdoc.cz/namespace/2013`) directly from your WooCommerce orders for seamless import into **Pohoda, Money S3, ABRA Flexi, iDoklad, Fakturoid**, and Czech accounting systems.

**Key Features (Free Core — 100% Local):**
* Generates standards-compliant **ISDOC 6.0.2** XML (`DocumentType=1`, `UUID`, `ID`, `IssueDate`, `TaxPointDate`, `LocalCurrencyCode="CZK"`, `AccountingSupplierParty` with IČO/DIČ, `AccountingCustomerParty`, `InvoiceLines` with VAT rates, `TaxTotal`, `LegalMonetaryTotal`, and `PaymentMeans` with Variable Symbol).
* **WooCommerce HPOS Compatible** (`custom_order_tables`) and legacy `shop_order` compatible.
* One-click **Download ISDOC XML** order action button, order row action, and order metabox (`invoice-<id>.isdoc` with `X-Content-Type-Options: nosniff`).
* Zero global admin upsell notices or telemetry.

**Český souhrn (Czech Summary):**
Plugin **ISDOC WooCommerce** generuje platné elektronické faktury ve formátu **ISDOC 6.0.2** přímo z objednávek ve WooCommerce (plná podpora HPOS). Zdarma nabízí lokální export jednotlivých faktur (`Faktura` / `DocumentType=1`, IČO, DIČ, rozpisy DPH, variabilní symbol a IBAN) bez jakéhokoliv odesílání dat třetím stranám. Volitelný tarif Pro ($19/měs.) přidává hromadný ZIP export pro účetní, dobropisy (`DocumentType=2`) a napojení na ARES podle IČO.

== External Services ==

The Free version of **ISDOC WooCommerce** operates 100% locally inside WordPress and makes **zero external network requests**.

If an administrator **explicitly opts in** by entering and saving a paid Pro license key on the **WooCommerce -> ISDOC Invoices** settings screen, the plugin connects to:

* **Polar.sh License Validation API** (`https://api.polar.sh/v1/customer-portal/license-keys/validate`) — used solely to verify Pro ($19/mo) license status.
* **What data is sent:** Only the administrator-entered license key and the plugin organization identifier. No customer, order, invoice, or store PII is ever transmitted.
* **When data is sent:** Upon saving a non-empty license key and at most once every 24 hours thereafter (cached via WordPress transients).
* **Service Homepage:** https://polar.sh/
* **Terms of Service:** https://github.com/IberiaTools/isdoc-woocommerce/blob/main/TERMS.md (and https://polar.sh/legal/terms)
* **Privacy Policy:** https://github.com/IberiaTools/isdoc-woocommerce/blob/main/PRIVACY.md (and https://polar.sh/legal/privacy)

== Installation ==

1. Upload the `isdoc-woocommerce` folder to `/wp-content/plugins/` (or upload `isdoc-woocommerce-0.1.0.zip` via **Plugins -> Add New -> Upload Plugin**).
2. Activate **ISDOC WooCommerce** in WordPress (requires WooCommerce 8.0+).
3. Go to **WooCommerce -> ISDOC Invoices**, enter your Company Name, IČO, DIČ (if VAT payer), address, and bank details, and click **Save ISDOC Settings**.
4. Open any WooCommerce order and click **Download ISDOC XML**.

== Frequently Asked Questions ==

= Does the Free plugin send invoice data to external servers? =
No. All ISDOC 6.0.2 XML generation runs locally in PHP on your WordPress server.

= Is WooCommerce HPOS (High-Performance Order Storage) supported? =
Yes. The plugin declares full `custom_order_tables` compatibility and supports both HPOS orders and legacy `shop_order` posts.

= What happens if I leave the Polar.sh Pro license field empty? =
No external HTTP requests are made, and the Free single-order ISDOC XML exporter remains active forever.

== Changelog ==

= 0.1.0 =
* Initial release: Czech ISDOC 6.0.2 XML invoice generator (`DocumentType=1`), HPOS compatibility, secure nonce-checked `Download ISDOC XML` order action, supplier IČO/DIČ/IBAN settings, and opt-in Polar.sh Pro license check.
