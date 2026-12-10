'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { test } = require('node:test');

const root = path.join(__dirname, '..');
const limits = fs.readFileSync(
  path.join(root, 'classificamod-core', 'includes', 'class-listing-limits.php'),
  'utf8'
);
const rest = fs.readFileSync(path.join(root, 'classificamod-core', 'includes', 'class-rest.php'), 'utf8');
const shortcodes = fs.readFileSync(
  path.join(root, 'classificamod-core', 'includes', 'class-shortcodes.php'),
  'utf8'
);
const legacyAds = fs.readFileSync(path.join(root, 'classificamod', 'post-types', 'class-ad-cpt.php'), 'utf8');
const listingTemplate = fs.readFileSync(path.join(root, 'classificamod', 'single-listing.php'), 'utf8');
const legacyTemplate = fs.readFileSync(path.join(root, 'classificamod', 'single-ad.php'), 'utf8');
const themeStyles = fs.readFileSync(path.join(root, 'classificamod', 'style.css'), 'utf8');
const reviewPlugin = fs.readFileSync(
  path.join(root, 'classificamod-reviews', 'classificamod-reviews.php'),
  'utf8'
);
const reviewStyles = fs.readFileSync(
  path.join(root, 'classificamod-reviews', 'assets', 'css', 'reviews.css'),
  'utf8'
);

test('listing limits are 60 and 1000 characters and count Unicode text', () => {
  assert.match(limits, /TITLE_MAX_LENGTH\s*=\s*60/);
  assert.match(limits, /DESCRIPTION_MAX_LENGTH\s*=\s*1000/);
  assert.match(limits, /mb_strlen\(\s*\$text,\s*'UTF-8'\s*\)/);
  assert.match(limits, /preg_match_all\(\s*'\/\.\/us'/);
});

test('new listing writes reject excess while unchanged legacy values remain editable', () => {
  assert.match(limits, /rest_pre_insert_listing/);
  assert.match(limits, /wp_insert_post_data/);
  assert.match(limits, /\$title !== \$existing->post_title/);
  assert.match(limits, /\$content !== \$existing->post_content/);
  assert.match(limits, /wp_kses_post/);
  assert.match(rest, /ClassificaMod_Listing_Limits::validate_submission\(\s*\$title,\s*\$content,\s*\$post\s*\)/);
  assert.match(rest, /ClassificaMod_Listing_Limits::validate_submission\(\s*\$title,\s*\$content\s*\)/);
  assert.match(shortcodes, /ClassificaMod_Listing_Limits::validate_submission\(\s*\$title,\s*\$content,\s*\$existing_post\s*\)/);
});

test('legacy ad writes enforce the same limits through admin and native REST', () => {
  assert.match(legacyAds, /rest_pre_insert_ad/);
  assert.match(legacyAds, /wp_insert_post_data/);
  assert.match(legacyAds, /classificamod_ad_validate_lengths/);
  assert.match(legacyAds, /classificamod_ad_character_count\(\s*\$title\s*\)\s*>\s*60/);
  assert.match(legacyAds, /classificamod_ad_character_count\(\s*\$content\s*\)\s*>\s*1000/);
  assert.match(legacyAds, /\$title !== \$existing->post_title/);
  assert.match(legacyAds, /\$content !== \$existing->post_content/);
});

test('frontend listing form exposes matching limits and existing oversized values can be preserved', () => {
  assert.match(shortcodes, /maxlength="60"/);
  assert.match(shortcodes, /maxlength="1000"/);
  assert.match(shortcodes, /Máximo de 60 caracteres/);
  assert.match(shortcodes, /Máximo de 1000 caracteres/);
  assert.match(shortcodes, /Este valor existente excede o limite/);
  assert.match(shortcodes, /Esta descrição existente excede o limite/);
});

test('canonical and legacy detail pages wrap content within the viewport', () => {
  assert.match(listingTemplate, /class="single-ad__description"/);
  assert.match(legacyTemplate, /class="single-ad__description"/);
  assert.match(themeStyles, /\.single-ad__description[^}]*max-width:100%[^}]*overflow-wrap:anywhere/);
  assert.match(themeStyles, /\.single-ad__description\{[^}]*border:1px solid/);
  assert.match(themeStyles, /@media\(max-width:600px\)\{\.single-ad__description\{padding:/);
  assert.match(themeStyles, /\.single-ad__description table\{[^}]*overflow-x:auto/);
});

test('Seller Reviews forms get theme-consistent visible borders and accessible focus styling', () => {
  assert.match(reviewPlugin, /add_action\('wp_enqueue_scripts',array\(\$this,'enqueue_styles'\)\)/);
  assert.match(reviewPlugin, /assets\/css\/reviews\.css/);
  assert.match(reviewStyles, /\.cm-reviews form\{[^}]*border:1px solid/);
  assert.match(reviewStyles, /\.cm-reviews input:focus-visible[^}]*outline:3px solid/);
  assert.match(reviewStyles, /@media\(max-width:600px\)/);
});
