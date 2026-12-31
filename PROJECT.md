# ISDOC WooCommerce — Project Record

**Status:** STAGED — READY FOR WP.ORG SUBMISSION  
**Scout Score:** 80/100  
**Business Model:** WordPress.org Freemium SaaS Plugin (`$0 Free Core` / `$19/mo Pro` via Polar.sh MoR)  
**Target Market:** Czech Republic (`CZ`) WooCommerce merchants & accountants (`Pohoda`, `Money S3`, `ABRA Flexi`, `iDoklad`, `Fakturoid`)  
**Spend:** €0.00  
**Repository:** https://github.com/IberiaTools/isdoc-woocommerce  

## Deliverables
- `plugin/isdoc-woocommerce/` — WP.org-compliant PHP 8.0+ WooCommerce plugin (HPOS compatible, ISDOC 6.0.2 XML generator, Polar.sh opt-in license validator, zero global admin nags).
- `tools/build_zip.mjs` — Zero-dependency POSIX ZIP builder producing `dist/isdoc-woocommerce-0.1.0.zip`.
- `tests/isdoc.test.mjs` — Automated `node --test` verification suite (static PHP security, WP.org & i18n checks, ISDOC 6.0.2 XML math/escaping validation, ZIP integrity, `OPSEC_HITS=0`).
