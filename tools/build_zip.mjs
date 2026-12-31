/**
 * Builds dist/isdoc-woocommerce-0.1.0.zip cleanly using Node.js built-ins only (zero external deps, €0).
 * Produces standard POSIX forward-slash paths compatible with WordPress Plugin Uploader on Linux/Windows.
 */

import fs from 'node:fs';
import path from 'node:path';
import zlib from 'node:zlib';

const ROOT = path.resolve(import.meta.dirname, '..');
const SRC_DIR = path.join(ROOT, 'plugin', 'isdoc-woocommerce');
const DIST_DIR = path.join(ROOT, 'dist');
const OUT_ZIP = path.join(DIST_DIR, 'isdoc-woocommerce-0.1.0.zip');

function crc32(buf) {
  let c = 0xffffffff;
  for (let i = 0; i < buf.length; i++) {
    c ^= buf[i];
    for (let k = 0; k < 8; k++) {
      c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
    }
  }
  return (c ^ 0xffffffff) >>> 0;
}

function collectFiles(dir, basePrefix = 'isdoc-woocommerce') {
  const entries = [];
  for (const item of fs.readdirSync(dir, { withFileTypes: true })) {
    const full = path.join(dir, item.name);
    const rel = `${basePrefix}/${item.name}`;
    if (item.isDirectory()) {
      entries.push(...collectFiles(full, rel));
    } else if (item.isFile()) {
      entries.push({ full, rel: rel.replace(/\\/g, '/') });
    }
  }
  return entries.sort((a, b) => a.rel.localeCompare(b.rel));
}

function buildZip(files) {
  const localParts = [];
  const centralParts = [];
  let offset = 0;

  for (const file of files) {
    const nameBuf = Buffer.from(file.rel, 'utf8');
    const data = fs.readFileSync(file.full);
    const compressed = zlib.deflateRawSync(data, { level: 9 });
    const crc = crc32(data);

    // Local file header (30 bytes + name)
    const lfh = Buffer.alloc(30);
    lfh.writeUInt32LE(0x04034b50, 0);
    lfh.writeUInt16LE(20, 4); // version needed
    lfh.writeUInt16LE(0x0800, 6); // UTF-8
    lfh.writeUInt16LE(8, 8); // deflate
    lfh.writeUInt16LE(0, 10); // mod time
    lfh.writeUInt16LE(0x5d9f, 12); // mod date (2026-12-31)
    lfh.writeUInt32LE(crc, 14);
    lfh.writeUInt32LE(compressed.length, 18);
    lfh.writeUInt32LE(data.length, 22);
    lfh.writeUInt16LE(nameBuf.length, 26);
    lfh.writeUInt16LE(0, 28);

    localParts.push(lfh, nameBuf, compressed);

    // Central directory header (46 bytes + name)
    const cdh = Buffer.alloc(46);
    cdh.writeUInt32LE(0x02014b50, 0);
    cdh.writeUInt16LE(20, 4); // version made by
    cdh.writeUInt16LE(20, 6); // version needed
    cdh.writeUInt16LE(0x0800, 8); // UTF-8
    cdh.writeUInt16LE(8, 10); // deflate
    cdh.writeUInt16LE(0, 12); // mod time
    cdh.writeUInt16LE(0x5d9f, 14); // mod date
    cdh.writeUInt32LE(crc, 16);
    cdh.writeUInt32LE(compressed.length, 20);
    cdh.writeUInt32LE(data.length, 24);
    cdh.writeUInt16LE(nameBuf.length, 28);
    cdh.writeUInt16LE(0, 30); // extra len
    cdh.writeUInt16LE(0, 32); // comment len
    cdh.writeUInt16LE(0, 34); // disk start
    cdh.writeUInt16LE(0, 36); // internal attrs
    cdh.writeUInt32LE(0, 38); // external attrs
    cdh.writeUInt32LE(offset, 42);

    centralParts.push(cdh, nameBuf);
    offset += lfh.length + nameBuf.length + compressed.length;
  }

  const centralBuf = Buffer.concat(centralParts);
  const eocd = Buffer.alloc(22);
  eocd.writeUInt32LE(0x06054b50, 0);
  eocd.writeUInt16LE(0, 4);
  eocd.writeUInt16LE(0, 6);
  eocd.writeUInt16LE(files.length, 8);
  eocd.writeUInt16LE(files.length, 10);
  eocd.writeUInt32LE(centralBuf.length, 12);
  eocd.writeUInt32LE(offset, 16);
  eocd.writeUInt16LE(0, 20);

  return Buffer.concat([...localParts, centralBuf, eocd]);
}

fs.mkdirSync(DIST_DIR, { recursive: true });
const files = collectFiles(SRC_DIR);
if (files.length === 0) {
  throw new Error('No plugin files found under ' + SRC_DIR);
}
const zipBuf = buildZip(files);
fs.writeFileSync(OUT_ZIP, zipBuf);
console.log(`Built ${OUT_ZIP} (${zipBuf.length} bytes, ${files.length} files):`);
for (const f of files) {
  console.log(`  - ${f.rel}`);
}
