'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { test } = require('node:test');

const root = path.join(__dirname, '..');
const core = fs.readFileSync(path.join(root, 'classificamod-core', 'classificamod-core.php'), 'utf8');
const listingPostType = fs.readFileSync(
  path.join(root, 'classificamod-core', 'includes', 'class-listing-post-type.php'),
  'utf8'
);
const legacyPostType = fs.readFileSync(path.join(root, 'classificamod', 'post-types', 'class-ad-cpt.php'), 'utf8');
const listingCard = fs.readFileSync(
  path.join(root, 'classificamod', 'template-parts', 'content', 'content-ad-card.php'),
  'utf8'
);
const listingTemplate = fs.readFileSync(path.join(root, 'classificamod', 'single-listing.php'), 'utf8');
const legacyTemplate = fs.readFileSync(path.join(root, 'classificamod', 'single-ad.php'), 'utf8');

test('canonical listing permalinks get rewrite rules after the CPT registers', () => {
  const cptInit = listingPostType.indexOf("add_action( 'init', array( $this, 'register' ) )");
  const rewriteRefresh = core.indexOf(
    "add_action( 'init', 'classificamod_core_refresh_listing_rewrite_rules', 99 )"
  );
  assert.ok(cptInit >= 0, 'listing CPT should register on init');
  assert.ok(rewriteRefresh >= 0, 'Core should schedule a rewrite refresh');
  assert.match(core, /new ClassificaMod_Listing_Post_Type\(\)/);
  assert.match(listingPostType, /'public'\s*=>\s*true/);
  assert.match(listingPostType, /'rewrite'\s*=>\s*array\(\s*'slug'\s*=>\s*'anuncios'\s*\)/);
  assert.match(core, /add_action\(\s*'init'\s*,\s*'classificamod_core_refresh_listing_rewrite_rules'\s*,\s*99\s*\)/);
  assert.match(core, /flush_rewrite_rules\(\s*false\s*\)/);
  assert.match(core, /update_option\(\s*'classificamod_core_listing_rewrite_version'/);
  assert.doesNotMatch(core, /public static function activate\(\).*flush_rewrite_rules/);
});

test('listing cards link to the matching public singular template', () => {
  assert.match(listingCard, /<a href="<\?php the_permalink\(\); \?>"/);
  assert.match(listingTemplate, /while\s*\(\s*have_posts\(\)\s*\)/);
  assert.match(listingTemplate, /the_post\(\)/);
  assert.doesNotMatch(listingTemplate, /Nenhum anúncio encontrado/);
});

test('legacy ad permalink rewrite and singular template remain compatible', () => {
  assert.match(legacyPostType, /register_post_type\(\s*'ad'/);
  assert.match(legacyPostType, /'rewrite'\s*=>\s*array\(\s*'slug'\s*=>\s*'anuncio'\s*\)/);
  assert.match(legacyTemplate, /while\s*\(\s*have_posts\(\)\s*\)\s*:\s*the_post\(\)/);
});
