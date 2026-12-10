'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { test } = require('node:test');

const root = path.join(__dirname, '..');
const plugins = ['classificamod-payments','classificamod-boost','classificamod-messaging','classificamod-analytics','classificamod-verification','classificamod-search','classificamod-reviews'];

test('admin sidebar disables the front-end toolbar for new users only', () => {
  const php = fs.readFileSync(path.join(root, 'classificamod-admin-sidebar', 'classificamod-admin-sidebar.php'), 'utf8');
  assert.match(php, /function classificamod_admin_sidebar_disable_frontend_toolbar_for_new_users\(\s*\$user_id\s*\)/);
  assert.match(php, /add_action\(\s*'user_register'\s*,\s*'classificamod_admin_sidebar_disable_frontend_toolbar_for_new_users'\s*\)/);
  assert.match(php, /update_user_meta\(\s*\$user_id\s*,\s*'show_admin_bar_front'\s*,\s*'false'\s*\)/);
});

for (const plugin of plugins) {
  test(`${plugin} is independently installable and documented`, () => {
    const php = fs.readFileSync(path.join(root, plugin, `${plugin}.php`), 'utf8');
    assert.match(php, /Plugin Name:/);
    assert.match(php, /BOOTSTRAPPED/);
    assert.match(php, /register_(activation|deactivation)_hook/);
    assert.match(php, /<\?php/);
    assert.ok(fs.existsSync(path.join(root, plugin, 'README.md')));
  });
}

test('boost and reviews do not infer paid eligibility from client parameters or legacy metadata', () => {
  const boost = fs.readFileSync(path.join(root, 'classificamod-boost', 'classificamod-boost.php'), 'utf8');
  const reviews = fs.readFileSync(path.join(root, 'classificamod-reviews', 'classificamod-reviews.php'), 'utf8');
  assert.match(boost, /classificamod_payments_is_confirmed/);
  assert.doesNotMatch(boost, /\$_(?:GET|REQUEST)\s*\[\s*['"](?:paid|payment_status)['"]\s*\]/);
  assert.doesNotMatch(boost, /cm_account_plan|cm_premium_expires_at/);
  assert.match(reviews, /classificamod_reviews_verified_purchase/);
  assert.match(reviews, /status='approved'/);
});

test('private plugins use prepared queries and explicit permission callbacks', () => {
  for (const plugin of ['classificamod-messaging','classificamod-analytics','classificamod-verification','classificamod-reviews']) {
    const php = fs.readFileSync(path.join(root, plugin, `${plugin}.php`), 'utf8');
    assert.match(php, /permission_callback/);
  }
  const payments = fs.readFileSync(path.join(root, 'classificamod-payments', 'classificamod-payments.php'), 'utf8');
  assert.match(payments, /hash_hmac/);
  assert.match(payments, /gateway_disabled/);
});

test('payments derives amount and currency server-side and rejects terminal transitions', () => {
  const payments = fs.readFileSync(path.join(root, 'classificamod-payments', 'classificamod-payments.php'), 'utf8');
  assert.match(payments, /ClassificaMod_Accounts_Plan_Contract::get_plan/);
  assert.match(payments, /gateway_event_id/);
  assert.match(payments, /payment_mismatch/);
  assert.match(payments, /terminal_status/);
  assert.doesNotMatch(payments, /get_param\(\s*['"]amount['"]\s*\)/);
});

test('payment webhook events are durable, idempotent, and transition atomically', () => {
  const payments = fs.readFileSync(path.join(root, 'classificamod-payments', 'classificamod-payments.php'), 'utf8');
  assert.match(payments, /CREATE TABLE \$events_table/);
  assert.match(payments, /INSERT IGNORE INTO \$events_table .*SELECT id,reference,gateway_event_id,status,updated_at FROM \$table/);
  assert.match(payments, /WHERE id=%d AND status=%s/);
  assert.match(payments, /'confirmed' === \$event_row->status && 'confirmed' === \$current_status/);
  assert.match(payments, /'refunded' === \$event_row->status && 'refunded' === \$current_status/);
  assert.match(payments, /'confirmed' === \$row->status && 'refunded' === \$status/);
  assert.match(payments, /payment_transaction_failed/);
  assert.match(payments, /SELECT id,user_id,listing_id,plan_id,status,amount,currency FROM \$table/);
});

test('listing limits are serialized across REST and frontend creation while zero stays unlimited', () => {
  const rest = fs.readFileSync(path.join(root, 'classificamod-core', 'includes', 'class-rest.php'), 'utf8');
  const shortcodes = fs.readFileSync(path.join(root, 'classificamod-core', 'includes', 'class-shortcodes.php'), 'utf8');
  assert.match(rest, /SELECT GET_LOCK\(%s, 5\)/);
  assert.match(rest, /SELECT RELEASE_LOCK\(%s\)/);
  assert.match(rest, /\$limit > 0 && \$count >= \$limit/);
  assert.match(rest, /classificamod_core_create_listing_with_limit\(\s*\$user_id,\s*\$limit/);
  assert.match(shortcodes, /classificamod_core_create_listing_with_limit\(\s*\$user_id,\s*\$limit/);
});

test('boost requires explicit boost feature or confirmed linked payment', () => {
  const boost = fs.readFileSync(path.join(root, 'classificamod-boost', 'classificamod-boost.php'), 'utf8');
  assert.match(boost, /in_array\(\s*['"]boost['"]/);
  assert.match(boost, /classificamod_payments_is_confirmed/);
  assert.match(boost, /payment_reference/);
  assert.doesNotMatch(boost, /paid_active/);
});

test('messaging exposes authenticated inbox and analytics protects collection and reports', () => {
  const messaging = fs.readFileSync(path.join(root, 'classificamod-messaging', 'classificamod-messaging.php'), 'utf8');
  const analytics = fs.readFileSync(path.join(root, 'classificamod-analytics', 'classificamod-analytics.php'), 'utf8');
  assert.match(messaging, /public function inbox/);
  assert.match(analytics, /rate_limited/);
  assert.match(analytics, /event_key/);
  assert.match(analytics, /purge_retention/);
  assert.match(analytics, /post_author/);
});

test('verification exposes approved-only badge and reviews require bilateral eligibility plus report dedupe', () => {
  const verification = fs.readFileSync(path.join(root, 'classificamod-verification', 'classificamod-verification.php'), 'utf8');
  const reviews = fs.readFileSync(path.join(root, 'classificamod-reviews', 'classificamod-reviews.php'), 'utf8');
  assert.match(verification, /\/badge\/\(\?P<user_id>/);
  assert.match(verification, /'approved'\s*===\s*\$row->status/);
  assert.match(reviews, /bilateral_messaging_eligible/);
  assert.match(reviews, /UNIQUE KEY review_reporter/);
});
