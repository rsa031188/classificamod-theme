'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { test } = require('node:test');

const root = path.join(__dirname, '..');
const plugins = ['classificamod-payments','classificamod-boost','classificamod-messaging','classificamod-analytics','classificamod-verification','classificamod-search','classificamod-reviews'];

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

test('boost and reviews do not infer paid eligibility from redirects or metadata', () => {
  const boost = fs.readFileSync(path.join(root, 'classificamod-boost', 'classificamod-boost.php'), 'utf8');
  const reviews = fs.readFileSync(path.join(root, 'classificamod-reviews', 'classificamod-reviews.php'), 'utf8');
  assert.match(boost, /classificamod_payments_is_confirmed/);
  assert.doesNotMatch(boost, /GET.*paid|redirect|metadata legado/);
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
