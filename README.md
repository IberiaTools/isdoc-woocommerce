# ISDOC WooCommerce

[![License: GPL v2+](https://img.shields.io/badge/License-GPLv2%2B-blue.svg)](LICENSE)
[![WordPress Tested](https://img.shields.io/badge/WordPress-7.2-21759b.svg)](#)
[![PHP 8.0+](https://img.shields.io/badge/PHP-8.0%2B-777bb4.svg)](#)

**Czech ISDOC 6.0.2 XML e-invoicing for WooCommerce — Free Core ($0) + Optional Pro ($19/mo via Polar.sh MoR).**

👉 **[Try the Live Interactive ISDOC 6.0.2 XML Generator & Validator (100% Client-Side) →](https://iberiatools-hub.iberiatools.workers.dev/isdoc-woocommerce-czech-einvoicing)**

![Czech ISDOC 6.0.2 XML Generator and Validator Preview](assets/preview-isdoc-generator.png)

---

## English Overview

**ISDOC WooCommerce** exports standards-compliant **ISDOC 6.0.2** XML invoices (`xmlns="http://isdoc.cz/namespace/2013"`, `version="6.0.2"`) directly from WooCommerce orders for accounting import into **Pohoda, Money S3, ABRA Flexi, iDoklad, and Fakturoid**.

- **100% Local Free Core:** Zero external calls, zero telemetry, zero global admin upsell nags.
- **WooCommerce HPOS Ready:** Declares `custom_order_tables` compatibility and supports both HPOS and legacy `shop_order`.
- **1-Click Export:** Adds **Download ISDOC XML** to order actions, order list rows, and the order sidebar (`invoice-<id>.isdoc` with `X-Content-Type-Options: nosniff`).
- **Complete ISDOC 6.0.2 Structure:** `DocumentType=1`, `UUID`, `ID`, `IssueDate`, `TaxPointDate`, `LocalCurrencyCode="CZK"`, `AccountingSupplierParty` (IČO / DIČ), `AccountingCustomerParty`, `InvoiceLines` with VAT math, `TaxTotal`, `LegalMonetaryTotal`, and `PaymentMeans` (IBAN / Variable Symbol).
- **Optional Pro ($19/mo via Polar.sh):** Opt-in server-side license check (24h transient cache) gating batch accountant ZIP exports, Credit Notes (`dobropis`, `DocumentType=2`), and ARES IČO lookup — [Subscribe via Polar.sh](https://buy.polar.sh/polar_cl_DMuBd0hJovhxPgvdiZMBr8VhoJXw7IFzs0yVG20OPXK?ref=gh) (`ISDOC-PRO-*`, 1 store).

---

## Český přehled (CS)

Plugin **ISDOC WooCommerce** generuje validní elektronické daňové doklady ve formátu **ISDOC 6.0.2** přímo z objednávek ve WooCommerce (plně kompatibilní s HPOS).

- **Základní verze zdarma ($0):** Funguje 100% lokálně na vašem serveru bez odesílání dat třetím stranám.
- **Okamžitý export XML:** Tlačítko **Download ISDOC XML** v detailu i přehledu objednávek stáhne soubor `invoice-<id>.isdoc` připravený pro import do **Pohoda, Money S3, ABRA Flexi, iDoklad** a dalších účetních programů.
- **Podpora české legislativy:** IČO, DIČ (nebo neplátce DPH), DUZP (`TaxPointDate`), rozpis sazeb DPH (`TaxTotal`), IBAN a variabilní symbol z čísla objednávky.
- **Volitelná verze Pro ($19/měs. přes Polar.sh):** Hromadný ZIP export pro účetní, opravné daňové doklady / dobropisy (`DocumentType=2`) a ARES vyhledávání podle IČO — [Objednat Pro přes Polar.sh](https://buy.polar.sh/polar_cl_DMuBd0hJovhxPgvdiZMBr8VhoJXw7IFzs0yVG20OPXK?ref=gh) (`ISDOC-PRO-*`, 1 e-shop).

---

## Build & Verify

```bash
node tools/build_zip.mjs
node --test tests/isdoc.test.mjs
```

- [Privacy Policy](PRIVACY.md) · [Terms of Service](TERMS.md) · [License (GPL-2.0-or-later)](LICENSE)
