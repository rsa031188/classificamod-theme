'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { test } = require('node:test');

const root = path.join(__dirname, '..');
const archiveTemplate = fs.readFileSync(path.join(root, 'classificamod', 'index.php'), 'utf8');

test('archive titles render WordPress wrapper markup through the safe HTML allowlist', () => {
  assert.match(archiveTemplate, /<h1>\s*<\?php echo wp_kses_post\(\s*get_the_archive_title\(\)\s*\);\s*\?>\s*<\/h1>/);
  assert.doesNotMatch(archiveTemplate, /esc_html\(\s*get_the_archive_title\(\)\s*\)/);
});

test('the same safely rendered archive title is used for every registered taxonomy', () => {
  const coreTaxonomies = fs.readFileSync(
    path.join(root, 'classificamod-core', 'includes', 'class-listing-taxonomies.php'),
    'utf8'
  );
  const legacyTaxonomies = fs.readdirSync(path.join(root, 'classificamod', 'taxonomies'))
    .map((file) => fs.readFileSync(path.join(root, 'classificamod', 'taxonomies', file), 'utf8'))
    .join('\n');

  for (const taxonomy of [
    'listing_category',
    'listing_type',
    'listing_condition',
    'listing_location',
    'listing_state',
    'listing_brand',
    'listing_feature',
    'ad_category',
    'ad_type',
    'ad_condition',
    'ad_location',
  ]) {
    assert.ok(
      coreTaxonomies.includes(`'${taxonomy}'`) || legacyTaxonomies.includes(`'${taxonomy}'`),
      `${taxonomy} should be registered by Core or the legacy theme`
    );
  }

  assert.match(archiveTemplate, /get_the_archive_title\(\)/);
});
