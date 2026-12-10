'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { test } = require('node:test');

const root = path.join(__dirname, '..');
const themeStyles = fs.readFileSync(path.join(root, 'classificamod', 'style.css'), 'utf8');
const coreStyles = fs.readFileSync(
  path.join(root, 'classificamod-core', 'assets', 'css', 'forms.css'),
  'utf8'
);
const accountStyles = fs.readFileSync(
  path.join(root, 'classificamod-accounts', 'assets', 'css', 'accounts.css'),
  'utf8'
);
const accountForms = fs.readFileSync(
  path.join(root, 'classificamod-accounts', 'includes', 'class-account-forms.php'),
  'utf8'
);
const coreAccounts = fs.readFileSync(
  path.join(root, 'classificamod-core', 'includes', 'class-accounts.php'),
  'utf8'
);
const messagingPlugin = fs.readFileSync(
  path.join(root, 'classificamod-messaging', 'classificamod-messaging.php'),
  'utf8'
);
const messagingStyles = fs.readFileSync(
  path.join(root, 'classificamod-messaging', 'assets', 'css', 'messaging.css'),
  'utf8'
);
const reviewStyles = fs.readFileSync(
  path.join(root, 'classificamod-reviews', 'assets', 'css', 'reviews.css'),
  'utf8'
);

test('listing detail grids and untrusted content wrap without intrinsic-width overflow', () => {
  assert.match(themeStyles, /\.single-ad__layout\{grid-template-columns:minmax\(0,1\.2fr\) minmax\(0,\.8fr\)\}/);
  assert.match(themeStyles, /\.single-ad__layout>div\{min-width:0\}/);
  assert.match(themeStyles, /\.single-ad h1,.ad-card h3\{[^}]*overflow-wrap:anywhere/);
  assert.match(themeStyles, /\.single-ad__description,\.single-ad__description \*\{[^}]*min-width:0;max-width:100%;overflow-wrap:anywhere/);
  assert.match(themeStyles, /\.cm-contact-form textarea\{[^}]*min-height:160px;overflow-wrap:anywhere/);
});

test('review and messaging fields have full-width borders, keyboard focus, and touch-size controls', () => {
  for (const styles of [reviewStyles, messagingStyles]) {
    assert.match(styles, /width:100%;max-width:100%;min-width:0;min-height:48px[^}]*border:1px solid/);
    assert.match(styles, /:focus-visible[^}]*outline:3px solid/);
    assert.match(styles, /min-height:48px[^}]*padding/);
    assert.match(styles, /@media\(max-width:600px\)/);
  }
  assert.match(messagingPlugin, /add_action\('wp_enqueue_scripts',array\(\$this,'enqueue_styles'\)\)/);
  assert.match(messagingPlugin, /assets\/css\/messaging\.css/);
});

test('account remember-me controls stay compact and aligned in both account providers', () => {
  assert.match(accountForms, /<label class="cm-form-check"><input type="checkbox" name="rememberme"/);
  assert.match(coreAccounts, /<label class="cm-form-check"><input type="checkbox" name="rememberme"/);
  for (const styles of [coreStyles, accountStyles]) {
    assert.match(styles, /\.cm-account-form \.cm-form-check\{display:flex;align-items:center;gap:[^;]+;min-height:44px\}/);
    assert.match(styles, /\.cm-form-check input\[type=checkbox\][^}]*width:20px!important[^}]*min-height:20px!important/);
  }
});

test('account plan cards and dynamic dashboard names adapt to narrow viewports', () => {
  assert.match(accountStyles, /\.cm-account-plans\{display:grid;grid-template-columns:repeat\(auto-fit,minmax\(min\(100%,240px\),1fr\)\)/);
  assert.match(accountStyles, /\.cm-dashboard-top>div,.cm-profile-heading>div\{min-width:0;overflow-wrap:anywhere\}/);
  assert.match(accountStyles, /\.cm-account-plan button\{width:100%;min-height:48px\}/);
});
