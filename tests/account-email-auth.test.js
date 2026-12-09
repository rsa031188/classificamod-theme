'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { test } = require('node:test');

const root = path.join(__dirname, '..');
const coreAccounts = fs.readFileSync(path.join(root, 'classificamod-core', 'includes', 'class-accounts.php'), 'utf8');
const accountsForms = fs.readFileSync(path.join(root, 'classificamod-accounts', 'includes', 'class-account-forms.php'), 'utf8');

test('public registration requires a valid, unique email and stores it on the WordPress user', () => {
  assert.match(coreAccounts, /name="user_email" required/);
  assert.match(coreAccounts, /if \( ! is_email\( \$email \) \)/);
  assert.match(coreAccounts, /if \( email_exists\( \$email \) \)/);
  assert.match(coreAccounts, /'user_email' => \$email/);
});

test('both public account login forms require email and authenticate by its account', () => {
  assert.match(coreAccounts, /type="email" name="login_email" required/);
  assert.match(accountsForms, /type="email" name="cm_login_email" required/);
  assert.match(coreAccounts, /get_user_by\( 'email', \$email \)/);
  assert.match(accountsForms, /get_user_by\( 'email', \$email \)/);
  assert.match(coreAccounts, /'user_login' => \$user->user_login/);
  assert.match(accountsForms, /'user_login' => \$user->user_login/);
  assert.doesNotMatch(coreAccounts, /wp_login_form/);
  assert.doesNotMatch(accountsForms, /wp_login_form/);
});

test('email registration rejects absent or malformed addresses before user creation', () => {
  const validation = coreAccounts.indexOf('if ( ! is_email( $email ) )');
  const duplicateCheck = coreAccounts.indexOf('if ( email_exists( $email ) )');
  const creation = coreAccounts.indexOf('wp_insert_user( array(');

  assert.notEqual(validation, -1);
  assert.notEqual(duplicateCheck, -1);
  assert.ok(validation < creation);
  assert.ok(duplicateCheck < creation);
});
