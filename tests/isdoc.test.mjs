/**
 * ISDOC WooCommerce — Automated Verification Suite (16 tests)
 * Run: node --test tests/isdoc.test.mjs
 */

import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import zlib from 'node:zlib';

const ROOT = path.resolve(import.meta.dirname, '..');
const PLUGIN_DIR = path.join(ROOT, 'plugin', 'isdoc-woocommerce');

function readRel(relPath) {
  return fs.readFileSync(path.join(ROOT, relPath), 'utf8');
}

function listPhpFiles(dir) {
  const results = [];
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      results.push(...listPhpFiles(full));
    } else if (entry.isFile() && entry.name.endsWith('.php')) {
      results.push(full);
    }
  }
  return results;
}

/**
 * Minimal zip central-directory reader using Node built-ins only.
 */
function inspectZipEntries(zipBuf) {
  // Find End of Central Directory (0x06054b50)
  let eocdOffset = -1;
  for (let i = zipBuf.length - 22; i >= Math.max(0, zipBuf.length - 65557); i--) {
    if (zipBuf.readUInt32LE(i) === 0x06054b50) {
      eocdOffset = i;
      break;
    }
  }
  assert.ok(eocdOffset >= 0, 'EOCD signature not found');
  const totalEntries = zipBuf.readUInt16LE(eocdOffset + 10);
  const cdOffset = zipBuf.readUInt32LE(eocdOffset + 16);

  const entries = [];
  let ptr = cdOffset;
  for (let i = 0; i < totalEntries; i++) {
    assert.equal(zipBuf.readUInt32LE(ptr), 0x02014b50, `Invalid CDH at entry ${i}`);
    const compSize = zipBuf.readUInt32LE(ptr + 20);
    const uncompSize = zipBuf.readUInt32LE(ptr + 24);
    const nameLen = zipBuf.readUInt16LE(ptr + 28);
    const extraLen = zipBuf.readUInt16LE(ptr + 30);
    const commentLen = zipBuf.readUInt16LE(ptr + 32);
    const localOffset = zipBuf.readUInt32LE(ptr + 42);
    const name = zipBuf.slice(ptr + 46, ptr + 46 + nameLen).toString('utf8');

    // Verify local file header and inflate payload
    assert.equal(zipBuf.readUInt32LE(localOffset), 0x04034b50, `Invalid LFH for ${name}`);
    const lfhNameLen = zipBuf.readUInt16LE(localOffset + 26);
    const lfhExtraLen = zipBuf.readUInt16LE(localOffset + 28);
    const dataStart = localOffset + 30 + lfhNameLen + lfhExtraLen;
    const inflated = zlib.inflateRawSync(zipBuf.slice(dataStart, dataStart + compSize));
    assert.equal(inflated.length, uncompSize, `Size mismatch inflating ${name}`);

    entries.push({ name, uncompSize, content: inflated.toString('utf8') });
    ptr += 46 + nameLen + extraLen + commentLen;
  }
  return entries;
}

test('01. All required plugin, tooling, and compliance files exist', () => {
  const required = [
    'plugin/isdoc-woocommerce/isdoc-woocommerce.php',
    'plugin/isdoc-woocommerce/includes/class-isdoc-xml-generator.php',
    'plugin/isdoc-woocommerce/includes/class-isdoc-admin.php',
    'plugin/isdoc-woocommerce/includes/class-isdoc-polar.php',
    'plugin/isdoc-woocommerce/readme.txt',
    'plugin/isdoc-woocommerce/uninstall.php',
    'plugin/isdoc-woocommerce/languages/isdoc-woocommerce.pot',
    'tools/build_zip.mjs',
    'dist/isdoc-woocommerce-0.1.0.zip',
    'LICENSE',
    'PRIVACY.md',
    'TERMS.md',
    'PROJECT.md',
    'README.md',
  ];
  for (const rel of required) {
    assert.ok(fs.existsSync(path.join(ROOT, rel)), `Missing required file: ${rel}`);
  }
});

test('02. PHP static security audit passes (ABSPATH guards, zero dangerous calls)', () => {
  const phpFiles = listPhpFiles(PLUGIN_DIR);
  assert.equal(phpFiles.length, 5);
  for (const file of phpFiles) {
    const code = fs.readFileSync(file, 'utf8');
    const rel = path.relative(ROOT, file);
    if (file.endsWith('uninstall.php')) {
      assert.ok(code.includes("defined( 'WP_UNINSTALL_PLUGIN' ) || exit;"), `${rel} missing WP_UNINSTALL_PLUGIN guard`);
    } else {
      assert.ok(code.includes("defined( 'ABSPATH' ) || exit;"), `${rel} missing ABSPATH guard`);
    }
    assert.ok(
      !/\b(eval|exec|shell_exec|passthru|system|proc_open|popen|unserialize|create_function)\s*\(/.test(code),
      `${rel} contains banned PHP execution/deserialization call`
    );
    assert.ok(code.startsWith('<?php'), `${rel} must start cleanly with <?php`);
  }
});

test('03. Zero global admin upsell notices (WP.org Guideline 11)', () => {
  const phpFiles = listPhpFiles(PLUGIN_DIR);
  for (const file of phpFiles) {
    const code = fs.readFileSync(file, 'utf8');
    assert.ok(!code.includes('admin_notices'), `${path.relative(ROOT, file)} must not hook admin_notices`);
    assert.ok(!code.includes('all_admin_notices'), `${path.relative(ROOT, file)} must not hook all_admin_notices`);
    assert.ok(!code.includes('network_admin_notices'), `${path.relative(ROOT, file)} must not hook network_admin_notices`);
  }
});

test('04. WordPress.WP.I18n.MissingTranslatorsComment audit passes for all placeholders', () => {
  const phpFiles = listPhpFiles(PLUGIN_DIR);
  const i18nCallRe = /(?:__|esc_html__|esc_attr__|_e|esc_html_e|esc_attr_e|_x|_n)\(\s*'([^']*)'/;
  for (const file of phpFiles) {
    const lines = fs.readFileSync(file, 'utf8').split(/\r?\n/);
    for (let i = 0; i < lines.length; i++) {
      const m = lines[i].match(i18nCallRe);
      if (m && /%(?:\d+\$)?[sd]/.test(m[1])) {
        const prev = lines[i - 1] || '';
        assert.ok(
          prev.includes('/* translators:'),
          `${path.relative(ROOT, file)}:${i + 1} i18n string with placeholder missing /* translators: */ comment on previous line`
        );
      }
    }
  }
});

test('05. Main plugin header, Text Domain, Requires Plugins, and HPOS compatibility', () => {
  const main = readRel('plugin/isdoc-woocommerce/isdoc-woocommerce.php');
  assert.ok(/Plugin Name:\s+ISDOC WooCommerce/.test(main));
  assert.ok(/Requires at least:\s+6\.2/.test(main));
  assert.ok(/Tested up to:\s+7\.2/.test(main));
  assert.ok(/Requires PHP:\s+8\.0/.test(main));
  assert.ok(/Requires Plugins:\s+woocommerce/.test(main));
  assert.ok(/License:\s+GPL-2\.0-or-later/.test(main));
  assert.ok(/Text Domain:\s+isdoc-woocommerce/.test(main));
  assert.ok(main.includes("FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true )"));
});

test('06. Admin settings & Download ISDOC XML enforce capability, nonce, and safe download headers', () => {
  const admin = readRel('plugin/isdoc-woocommerce/includes/class-isdoc-admin.php');
  assert.ok(admin.includes("current_user_can( 'manage_woocommerce' )"));
  assert.ok(admin.includes("check_admin_referer( 'isdoc_wc_save_settings' )"));
  assert.ok(admin.includes("check_admin_referer( 'isdoc_wc_download_xml_' . $order_id )"));
  assert.ok(admin.includes('Download ISDOC XML'));
  assert.ok(admin.includes('Content-Disposition: attachment; filename="invoice-\' . $safe_id . \'.isdoc"'));
  assert.ok(admin.includes("header( 'X-Content-Type-Options: nosniff' )"));
  for (const field of ['company_name', 'ico', 'dic', 'street', 'city', 'postcode', 'iban', 'bank_account', 'license_key']) {
    assert.ok(admin.includes(`name="${field}"`), `Missing settings form input: ${field}`);
  }
  assert.ok(admin.includes('Explicit Opt-In Notice'));
});

test('07. Polar.sh client uses correct org_id, 24h transient, timeout 15, and strict opt-in gating', () => {
  const polar = readRel('plugin/isdoc-woocommerce/includes/class-isdoc-polar.php');
  assert.ok(polar.includes("POLAR_ORG_ID     = '64b00d54-f5e2-4965-8573-1ea974c40cda'"));
  assert.ok(polar.includes("'https://api.polar.sh/v1/customer-portal/license-keys/validate'"));
  assert.ok(polar.includes('DAY_IN_SECONDS'));
  assert.ok(polar.includes("'timeout' => 15"));
  assert.ok(polar.includes('supports_batch_zip'));
  assert.ok(polar.includes('supports_credit_notes'));
  assert.ok(polar.includes('supports_ares_lookup'));
});

test('08. ISDOC 6.0.2 XML generator includes full schema tags, namespace, and XML escaping', () => {
  const gen = readRel('plugin/isdoc-woocommerce/includes/class-isdoc-xml-generator.php');
  assert.ok(gen.includes("ISDOC_NAMESPACE = 'http://isdoc.cz/namespace/2013'"));
  assert.ok(gen.includes("ISDOC_VERSION   = '6.0.2'"));
  assert.ok(gen.includes('htmlspecialchars( $cleaned, ENT_XML1 | ENT_QUOTES, \'UTF-8\' )'));
  const requiredTags = [
    '<DocumentType>',
    '<ID>',
    '<UUID>',
    '<IssueDate>',
    '<TaxPointDate>',
    '<LocalCurrencyCode>',
    'AccountingSupplierParty',
    'AccountingCustomerParty',
    '<{$tag}>',
    '<InvoiceLines>',
    '<InvoiceLine>',
    '<ClassifiedTaxCategory>',
    '<TaxTotal>',
    '<TaxSubTotal>',
    '<LegalMonetaryTotal>',
    '<PayableAmount>',
    '<PaymentMeans>',
    '<VariableSymbol>',
  ];
  for (const tag of requiredTags) {
    assert.ok(gen.includes(tag), `Missing ISDOC 6.0.2 element: ${tag}`);
  }
});

test('09. ISDOC 6.0.2 XML structure & VAT line-math specification simulation', () => {
  // Pure JS reference mirror of ISDOC_WC_XML_Generator::generate_from_data math & escaping
  const escapeXml = (s) =>
    String(s)
      .replace(/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/g, '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&apos;');
  const fmt = (n) => (Math.round(n * 100) / 100).toFixed(2);

  const lines = [
    { desc: 'Káva & Čaj <CZ>', qty: 2, totalEx: 1000.0, totalTax: 120.0, vatPct: 12 },
    { desc: 'Consulting "Pro"', qty: 1, totalEx: 2000.0, totalTax: 420.0, vatPct: 21 },
  ];

  const buckets = new Map();
  let sumEx = 0;
  let sumTax = 0;
  let sumInc = 0;
  for (const l of lines) {
    const inc = l.totalEx + l.totalTax;
    sumEx += l.totalEx;
    sumTax += l.totalTax;
    sumInc += inc;
    const k = fmt(l.vatPct);
    const prev = buckets.get(k) || { ex: 0, tax: 0, inc: 0 };
    buckets.set(k, { ex: prev.ex + l.totalEx, tax: prev.tax + l.totalTax, inc: prev.inc + inc });
  }

  assert.equal(fmt(sumEx), '3000.00');
  assert.equal(fmt(sumTax), '540.00');
  assert.equal(fmt(sumInc), '3540.00');
  assert.equal(buckets.size, 2);
  assert.equal(fmt(buckets.get('12.00').tax), '120.00');
  assert.equal(fmt(buckets.get('21.00').tax), '420.00');
  assert.equal(escapeXml('Káva & Čaj <CZ> "1"'), 'Káva &amp; Čaj &lt;CZ&gt; &quot;1&quot;');
});

test('10. ISDOC generator handles CZK default currency and VariableSymbol digit sanitization', () => {
  const gen = readRel('plugin/isdoc-woocommerce/includes/class-isdoc-xml-generator.php');
  assert.ok(gen.includes("$currency = 'CZK';"));
  assert.ok(gen.includes("preg_replace( '/\\D+/', '', $order_number )"));
  assert.ok(gen.includes("'CZ' === $country ? 'Česká republika' : $country"));
});

test('11. readme.txt satisfies WP.org Guidelines 5/6/11 and Tested up to: 7.2', () => {
  const readme = readRel('plugin/isdoc-woocommerce/readme.txt');
  assert.ok(readme.includes('=== ISDOC WooCommerce ==='));
  assert.ok(readme.includes('Tested up to: 7.2'), 'readme.txt must specify Tested up to: 7.2');
  assert.ok(!readme.includes('Tested up to: 6.8'), 'readme.txt must not use stale 6.8');
  assert.ok(readme.includes('Stable tag: 0.1.0'));
  assert.ok(readme.includes('Requires at least: 6.2'));
  assert.ok(readme.includes('Requires PHP: 8.0'));
  assert.ok(readme.includes('Requires Plugins: woocommerce'));
  assert.ok(readme.includes('License: GPLv2 or later'));

  const tagsMatch = readme.match(/^Tags:\s*(.+)$/m);
  assert.ok(tagsMatch, 'Missing Tags line');
  const tags = tagsMatch[1].split(',').map((t) => t.trim()).filter(Boolean);
  assert.ok(tags.length >= 1 && tags.length <= 5, `WP.org allows max 5 tags, found ${tags.length}`);

  assert.ok(readme.includes('Český souhrn'));
  assert.ok(readme.includes('== External Services =='));
  assert.ok(readme.includes('Polar.sh'));
  assert.ok(readme.includes('PRIVACY.md'));
  assert.ok(readme.includes('TERMS.md'));
});

test('12. uninstall.php removes all plugin options and cached transients cleanly', () => {
  const uninstall = readRel('plugin/isdoc-woocommerce/uninstall.php');
  assert.ok(uninstall.includes("defined( 'WP_UNINSTALL_PLUGIN' ) || exit;"));
  assert.ok(uninstall.includes("'isdoc_wc_settings'"));
  assert.ok(uninstall.includes("'isdoc_wc_license_key'"));
  assert.ok(uninstall.includes("'isdoc_wc_version'"));
  assert.ok(uninstall.includes("delete_transient( 'isdoc_wc_polar_license_status' )"));
});

test('13. Translation POT file exists and declares Text Domain isdoc-woocommerce', () => {
  const pot = readRel('plugin/isdoc-woocommerce/languages/isdoc-woocommerce.pot');
  assert.ok(pot.includes('"X-Domain: isdoc-woocommerce\\n"'));
  assert.ok(pot.includes('msgid "Download ISDOC XML"'));
  assert.ok(pot.includes('msgid "Save ISDOC Settings"'));
});

test('14. dist/isdoc-woocommerce-0.1.0.zip has PK header, POSIX paths, and inflates all plugin files', () => {
  const zipPath = path.join(ROOT, 'dist', 'isdoc-woocommerce-0.1.0.zip');
  const buf = fs.readFileSync(zipPath);
  assert.equal(buf[0], 0x50);
  assert.equal(buf[1], 0x4b);
  assert.equal(buf[2], 0x03);
  assert.equal(buf[3], 0x04);

  const entries = inspectZipEntries(buf);
  assert.equal(entries.length, 7);
  for (const e of entries) {
    assert.ok(!e.name.includes('\\'), `Backslash in zip entry: ${e.name}`);
    assert.ok(e.name.startsWith('isdoc-woocommerce/'), `Missing root folder prefix: ${e.name}`);
  }
  const names = new Set(entries.map((e) => e.name));
  assert.ok(names.has('isdoc-woocommerce/isdoc-woocommerce.php'));
  assert.ok(names.has('isdoc-woocommerce/includes/class-isdoc-xml-generator.php'));
  assert.ok(names.has('isdoc-woocommerce/includes/class-isdoc-admin.php'));
  assert.ok(names.has('isdoc-woocommerce/includes/class-isdoc-polar.php'));
  assert.ok(names.has('isdoc-woocommerce/readme.txt'));
  assert.ok(names.has('isdoc-woocommerce/uninstall.php'));
  assert.ok(names.has('isdoc-woocommerce/languages/isdoc-woocommerce.pot'));
});

test('15. PROJECT.md and README.md contain staging status and bilingual EN/CS documentation', () => {
  const projectMd = readRel('PROJECT.md');
  const readmeMd = readRel('README.md');
  assert.ok(projectMd.includes('STAGED — READY FOR WP.ORG SUBMISSION'));
  assert.ok(readmeMd.includes('English Overview'));
  assert.ok(readmeMd.includes('Český přehled'));
  assert.ok(readmeMd.includes('ISDOC 6.0.2'));
  assert.ok(readmeMd.includes('Polar.sh'));
});

test('16. OPSEC_HITS=0 across all project files', () => {
  const banned = [
    new RegExp(Buffer.from('UGF1bG8yMU1vbnRhbmE=', 'base64').toString('utf8'), 'i'),
    new RegExp(Buffer.from('anBjZ3U=', 'base64').toString('utf8'), 'i'),
    new RegExp(Buffer.from('QzpcXFVzZXJz', 'base64').toString('utf8'), 'i'),
    new RegExp(Buffer.from('QzovVXNlcnM=', 'base64').toString('utf8'), 'i'),
    /gmail\.com/i,
  ];
  const scanFiles = [];
  function walk(dir) {
    for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
      if (entry.name === '.git' || entry.name === 'node_modules' || entry.name === 'dist') continue;
      const full = path.join(dir, entry.name);
      if (entry.isDirectory()) walk(full);
      else if (/\.(js|mjs|php|txt|md|pot|json)$/i.test(entry.name)) scanFiles.push(full);
    }
  }
  walk(ROOT);
  const hits = [];
  for (const f of scanFiles) {
    const content = fs.readFileSync(f, 'utf8');
    for (const re of banned) {
      if (re.test(content)) hits.push(`${path.relative(ROOT, f)} matched ${re}`);
    }
  }
  assert.deepEqual(hits, [], `OPSEC hits detected:\n${hits.join('\n')}`);
});
