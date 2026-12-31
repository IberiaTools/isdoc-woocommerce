# Privacy Policy — ISDOC WooCommerce

**Effective Date:** December 31, 2026  
**Publisher:** IberiaTools

## 1. Zero Local Telemetry & Zero Invoice Data Transmission
ISDOC WooCommerce generates Czech **ISDOC 6.0.2** XML invoices **100% locally** inside your WordPress server. Store details, customer names, addresses, order items, IČO/DIČ numbers, and generated `.isdoc` files are **never** transmitted to IberiaTools or any third-party server.

## 2. Optional Polar.sh Pro License Verification (Opt-In Only)
If you optionally enter and save a paid **Pro ($19/mo)** license key under **WooCommerce -> ISDOC Invoices**, your WordPress site sends a server-side HTTPS POST request to **Polar.sh** (`https://api.polar.sh/v1/customer-portal/license-keys/validate`) containing solely:
- Your license key string
- The plugin's Polar.sh organization ID

Verification results are cached locally in a WordPress transient (`isdoc_wc_polar_license_status`) for 24 hours. Leave the license field empty to operate completely offline.

## 3. Data Deletion
Uninstalling the plugin via **Plugins -> Delete** runs `uninstall.php`, permanently removing `isdoc_wc_settings`, `isdoc_wc_license_key`, `isdoc_wc_version`, and the cached license transient.

## 4. Contact
Open an issue at https://github.com/IberiaTools/isdoc-woocommerce/issues.
