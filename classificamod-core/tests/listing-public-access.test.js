'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { test } = require('node:test');

const core = fs.readFileSync(path.join(__dirname, '..', 'classificamod-core.php'), 'utf8');
const postType = fs.readFileSync(path.join(__dirname, '..', 'includes', 'class-listing-post-type.php'), 'utf8');
const shortcodes = fs.readFileSync(path.join(__dirname, '..', 'includes', 'class-shortcodes.php'), 'utf8');
const rest = fs.readFileSync(path.join(__dirname, '..', 'includes', 'class-rest.php'), 'utf8');

test('published listing pages are public and have no login redirect', () => {
  assert.match(postType, /'public'\s*=>\s*true/);
  assert.match(postType, /'has_archive'\s*=>\s*true/);
  assert.doesNotMatch(core, /classificamod_core_require_listing_login/);
  assert.doesNotMatch(core, /add_action\s*\(\s*['"]template_redirect['"]/);
});

test('anonymous visitors cannot publish through frontend or REST operations', () => {
  const formStart = shortcodes.indexOf('public function form()');
  const saveStart = shortcodes.indexOf('private function save_frontend_listing()');
  const attachStart = shortcodes.indexOf('private function attach_images(');
  assert.ok(formStart >= 0 && saveStart > formStart && attachStart > saveStart);

  const form = shortcodes.slice(formStart, saveStart);
  const save = shortcodes.slice(saveStart, attachStart);
  const loginGuard = /if\s*\(\s*!\s*is_user_logged_in\s*\(\s*\)\s*\)/;
  assert.match(form, loginGuard);
  assert.ok(form.indexOf('is_user_logged_in') < form.indexOf('$this->save_frontend_listing()'));
  assert.match(save, loginGuard);
  assert.ok(save.indexOf('is_user_logged_in') < save.indexOf('wp_insert_post'));

  assert.match(
    rest,
    /WP_REST_Server::CREATABLE[\s\S]*?['"]permission_callback['"]\s*=>\s*function\s*\(\s*\)\s*\{\s*return\s+current_user_can\s*\(\s*['"]publish_posts['"]\s*\)\s*;\s*\}/
  );
});

test('public listing search and archive queries remain publish-only', () => {
  const themeFilters = fs.readFileSync(
    path.join(__dirname, '..', '..', 'classificamod', 'inc', 'template-functions.php'),
    'utf8'
  );

  assert.match(themeFilters, /\$query->set\(\s*'post_status'\s*,\s*'publish'\s*\)/);
  assert.doesNotMatch(themeFilters, /\$query->set\(\s*'post_status'\s*,\s*'(?:pending|draft|private)'/);
  assert.match(themeFilters, /\$query->set\(\s*'s'\s*,\s*\$filters->query_vars\['s'\]\s*\)/);
  assert.match(themeFilters, /\$public_post_type\s*=\s*classificamod_listing_post_type\(\)/);
  assert.match(themeFilters, /'ad'\s*===\s*\$requested_post_type/);
});
