// Copies the browser files of npm packages into assets/vendor so XAMPP can
// serve them directly (no CDN, works offline). Run: npm run vendor:copy
import { cpSync, mkdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const nm = (p) => join(root, 'node_modules', p);
const out = (p) => join(root, 'assets', 'vendor', p);

const files = [
  ['bootstrap/dist/css/bootstrap.min.css', 'bootstrap/bootstrap.min.css'],
  ['bootstrap/dist/js/bootstrap.bundle.min.js', 'bootstrap/bootstrap.bundle.min.js'],
  ['bootstrap-icons/font/bootstrap-icons.min.css', 'bootstrap-icons/bootstrap-icons.min.css'],
  [
    'bootstrap-icons/font/fonts/bootstrap-icons.woff2',
    'bootstrap-icons/fonts/bootstrap-icons.woff2',
  ],
  ['bootstrap-icons/font/fonts/bootstrap-icons.woff', 'bootstrap-icons/fonts/bootstrap-icons.woff'],
  ['chart.js/dist/chart.umd.min.js', 'chart.js/chart.umd.min.js'],
  [
    '@fontsource-variable/inter/files/inter-latin-wght-normal.woff2',
    'inter/inter-latin-wght-normal.woff2',
  ],
  [
    '@fontsource-variable/inter/files/inter-latin-ext-wght-normal.woff2',
    'inter/inter-latin-ext-wght-normal.woff2',
  ],
];

for (const [from, to] of files) {
  mkdirSync(dirname(out(to)), { recursive: true });
  cpSync(nm(from), out(to));
  console.log('copied', to);
}
