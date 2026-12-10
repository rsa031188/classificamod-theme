'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { test } = require('node:test');

const root = path.join(__dirname, '..');
const frontPage = fs.readFileSync(path.join(root, 'classificamod', 'front-page.php'), 'utf8');
const stylesheet = fs.readFileSync(path.join(root, 'classificamod-search', 'assets', 'css', 'search.css'), 'utf8');

test('condition options share the aligned filter checkbox component', () => {
  assert.match(frontPage, /array\('novo','usado','seminovo','recondicionado'\).*class="filter-option"/);
  assert.match(stylesheet, /\.filter-option \{[^}]*display: flex;[^}]*align-items: center;[^}]*gap: \.55rem/);
  assert.match(stylesheet, /\.filter-option input \{[^}]*flex: 0 0 20px;[^}]*margin: 0/);
});
