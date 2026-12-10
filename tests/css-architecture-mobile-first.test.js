'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { test } = require('node:test');

const root = path.join(__dirname, '..');
const read = (...parts) => fs.readFileSync(path.join(root, ...parts), 'utf8');
const styles = {
  theme: read('classificamod', 'style.css'),
  legacyListings: read('classificamod', 'assets', 'css', 'legacy-listings.css'),
  legacySearch: read('classificamod', 'assets', 'css', 'legacy-search.css'),
  coreListings: read('classificamod-core', 'assets', 'css', 'listings.css'),
  coreForms: read('classificamod-core', 'assets', 'css', 'forms.css'),
  accounts: read('classificamod-accounts', 'assets', 'css', 'accounts.css'),
  search: read('classificamod-search', 'assets', 'css', 'search.css'),
  boost: read('classificamod-boost', 'assets', 'css', 'boost.css'),
  messaging: read('classificamod-messaging', 'assets', 'css', 'messaging.css'),
  reviews: read('classificamod-reviews', 'assets', 'css', 'reviews.css'),
  verification: read('classificamod-verification', 'assets', 'css', 'verification.css'),
  analytics: read('classificamod-analytics', 'assets', 'css', 'analytics.css'),
  payments: read('classificamod-payments', 'assets', 'css', 'payments.css'),
};

test('domain CSS stays with its owning theme or plugin module', () => {
  assert.match(styles.coreListings, /\.ad-card \{/);
  assert.match(styles.coreListings, /\.single-ad__description/);
  assert.match(styles.coreForms, /\.cm-listing-form/);
  assert.doesNotMatch(styles.coreForms, /\.cm-account-form(?:\s|,|[,{:#>])/);
  assert.match(styles.accounts, /\.cm-account-dashboard/);
  assert.match(styles.search, /\.cm-search-filters/);
  assert.match(styles.boost, /\.cm-sponsored/);
  assert.match(styles.messaging, /\.cm-messaging/);
  assert.match(styles.reviews, /\.cm-reviews/);
  assert.match(styles.verification, /\.cm-verification/);
  assert.match(styles.analytics, /\.cm-analytics-filter/);
  assert.match(styles.payments, /\.cm-payment-checkout/);
  for (const selector of [/\.ad-card/, /\.cm-listing-form/, /\.cm-search-filters/, /\.filters-sidebar/, /\.filter-option/, /\.cm-sponsored/, /\.cm-account-dashboard/]) {
    assert.doesNotMatch(styles.theme, selector);
  }
  assert.match(styles.legacyListings, /\.ad-card/);
  assert.match(styles.legacySearch, /\.filters-sidebar/);
});

test('plugin stylesheets are enqueued by the modules that own their public UI', () => {
  assert.match(read('classificamod-core', 'classificamod-core.php'), /assets\/css\/listings\.css/);
  assert.match(read('classificamod-search', 'classificamod-search.php'), /assets\/css\/search\.css/);
  assert.match(read('classificamod-boost', 'classificamod-boost.php'), /assets\/css\/boost\.css/);
  assert.match(read('classificamod-messaging', 'classificamod-messaging.php'), /assets\/css\/messaging\.css/);
  assert.match(read('classificamod-reviews', 'classificamod-reviews.php'), /assets\/css\/reviews\.css/);
  assert.match(read('classificamod-verification', 'classificamod-verification.php'), /assets\/css\/verification\.css/);
  assert.match(read('classificamod-analytics', 'classificamod-analytics.php'), /assets\/css\/analytics\.css/);
  assert.match(read('classificamod-payments', 'classificamod-payments.php'), /assets\/css\/payments\.css/);
  const themeEnqueue = read('classificamod', 'inc', 'enqueue.php');
  assert.match(themeEnqueue, /! defined\( 'CLASSIFICAMOD_CORE_BOOTSTRAPPED' \)/);
  assert.match(themeEnqueue, /! defined\( 'CLASSIFICAMOD_SEARCH_BOOTSTRAPPED' \)/);
});

test('public module styles use mobile defaults and progressive min-width enhancements', () => {
  const publicStyles = Object.values(styles);
  for (const css of publicStyles) {
    assert.doesNotMatch(css, /@media\s*\(\s*max-width\s*:/);
    assert.equal((css.match(/{/g) || []).length, (css.match(/}/g) || []).length);
  }
  assert.match(styles.coreListings, /\.ad-grid \{[^}]*grid-template-columns: minmax\(0, 1fr\)/);
  assert.match(styles.coreListings, /@media \(min-width: 30rem\)/);
  assert.match(styles.search, /\.cm-search-results \{[^}]*grid-template-columns: repeat\(2, minmax\(0, 1fr\)\)/);
  assert.match(styles.accounts, /\.cm-owned-listing \{[^}]*grid-template-columns: 52px minmax\(0, 1fr\)/);
  assert.match(styles.search, /\.filter-option \{[^}]*min-height: 44px/);
  assert.match(styles.search, /\.price-inputs \{[^}]*grid-template-columns: minmax\(0, 1fr\)/);
  assert.match(styles.legacySearch, /\.price-inputs \{[^}]*grid-template-columns: minmax\(0, 1fr\)/);
});

test('listing content, images, forms, and result labels can shrink and wrap at narrow widths', () => {
  assert.match(styles.coreListings, /\.single-ad__description, \.single-ad__description \* \{[^}]*overflow-wrap: anywhere/);
  assert.match(styles.coreListings, /\.ad-card h3 \{[^}]*overflow-wrap: anywhere/);
  assert.match(styles.coreListings, /\.cm-gallery img \{[^}]*width: 100%;[^}]*height: auto/s);
  assert.match(styles.search, /\.cm-search-result \{[^}]*min-width: 0/);
  assert.match(styles.boost, /\.cm-sponsored \{[^}]*max-width: 100%/);
  assert.match(styles.payments, /\.cm-payment-plan \{[^}]*min-width: 0/);
  assert.doesNotMatch(read('classificamod-core', 'includes', 'class-admin.php'), /style="/);
  assert.match(read('classificamod-core', 'includes', 'class-admin.php'), /assets\/css\/admin\.css/);
});
