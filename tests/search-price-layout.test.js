'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { test } = require('node:test');

const root = path.join(__dirname, '..');
const read = (...parts) => fs.readFileSync(path.join(root, ...parts), 'utf8');

test('minimum and maximum price filters stack without overlap in both search layouts', () => {
  const searchStyles = read('classificamod-search', 'assets', 'css', 'search.css');
  const legacyStyles = read('classificamod', 'assets', 'css', 'legacy-search.css');
  const markup = read('classificamod', 'front-page.php');

  for (const styles of [searchStyles, legacyStyles]) {
    const priceInputsRules = [...styles.matchAll(/\.price-inputs\s*\{([^}]*)\}/g)];
    assert.equal(priceInputsRules.length, 1, 'one price input layout rule applies at every viewport');
    assert.match(priceInputsRules[0][1], /display:\s*grid/);
    assert.match(priceInputsRules[0][1], /grid-template-columns:\s*minmax\(0,\s*1fr\)/);
    assert.match(styles, /\.price-inputs > span \{\s*display: none;\s*\}/);
  }

  assert.match(markup, /class="price-inputs"[^]*name="min_price"[^]*name="max_price"/);
});
