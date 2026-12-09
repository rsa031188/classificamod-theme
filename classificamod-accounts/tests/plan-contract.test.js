'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { test } = require('node:test');

const root = path.join(__dirname, '..');
const contract = fs.readFileSync(path.join(root, 'includes', 'class-account-plan-contract.php'), 'utf8');
const bootstrap = fs.readFileSync(path.join(root, 'classificamod-accounts.php'), 'utf8');
const premium = fs.readFileSync(path.join(root, 'includes', 'class-account-premium.php'), 'utf8');

function phpStructure(source) {
  let state = 'code';
  let depth = 0;
  const methodDepths = [];

  for (let index = 0; index < source.length; index += 1) {
    const character = source[index];
    const next = source[index + 1];

    if (state === 'line-comment') {
      if (character === '\n') state = 'code';
      continue;
    }
    if (state === 'block-comment') {
      if (character === '*' && next === '/') {
        state = 'code';
        index += 1;
      }
      continue;
    }
    if (state === 'single-quote' || state === 'double-quote') {
      if (character === '\\') {
        index += 1;
      } else if ((state === 'single-quote' && character === "'") || (state === 'double-quote' && character === '"')) {
        state = 'code';
      }
      continue;
    }

    if (character === '/' && next === '/') {
      state = 'line-comment';
      index += 1;
    } else if (character === '#' || (character === '/' && next === '*')) {
      state = character === '#' ? 'line-comment' : 'block-comment';
      if (character === '/') index += 1;
    } else if (character === "'") {
      state = 'single-quote';
    } else if (character === '"') {
      state = 'double-quote';
    } else if (character === '{') {
      depth += 1;
    } else if (character === '}') {
      depth -= 1;
      assert.ok(depth >= 0, 'PHP closing brace without a matching opening brace');
    } else if (source.startsWith('function', index)
      && !/[A-Za-z0-9_]/.test(source[index - 1] || '')
      && !/[A-Za-z0-9_]/.test(source[index + 8] || '')) {
      methodDepths.push(depth);
    }
  }

  assert.equal(depth, 0, 'PHP braces must be balanced');
  assert.equal(state, 'code', 'PHP strings/comments must be closed');
  assert.ok(methodDepths.length > 0, 'PHP methods must be present');
  assert.ok(methodDepths.every((methodDepth) => methodDepth === 1), 'PHP methods must be declared at class scope');
}

test('catalog contract reads published account plans and represents unavailable commercial data as null', () => {
  phpStructure(contract);
  assert.match(contract, /'post_type'\s*=>\s*'account_plan'/);
  assert.match(contract, /'post_status'\s*=>\s*'publish'/);
  assert.match(contract, /'currency'\s*=>\s*null/);
  assert.match(contract, /'catalog_valid'\s*=>\s*null !== \$price[\s\S]*?null !== \$features/);
  assert.match(contract, /normalize_price/);
  assert.match(contract, /normalize_integer/);
  assert.match(contract, /normalize_features/);
});

test('a paid entitlement needs explicit active state, a valid period, and confirmed payment', () => {
  assert.match(contract, /'active'\s*!==\s*\$state/);
  assert.match(contract, /!\s*\$period_valid/);
  assert.match(contract, /'confirmed'\s*!==\s*\$payment_status/);
  assert.match(contract, /!\s*\$plan\['catalog_valid'\]/);
  assert.match(contract, /'paid_active'\s*=>\s*\$active\s*&&\s*true\s*===\s*\$is_paid_plan\s*&&\s*'confirmed'\s*===\s*\$payment_status/);
});

test('free benefits require explicit state and dates, while legacy-only plans stay unverified', () => {
  assert.match(contract, /null !== \$legacy_plan_id \? 'legacy_unverified' : 'inactive'/);
  assert.match(contract, /null !== \$start && null !== \$end && \$end > \$start/);
  assert.match(contract, /false === \$is_paid_plan/);
  assert.match(contract, /'not_required'/);
  assert.match(contract, /'explicit_state_missing'/);
});

test('bootstrap loads the contract once and legacy metadata alone cannot pass the Premium checker', () => {
  assert.match(bootstrap, /require_once\s+CLASSIFICAMOD_ACCOUNTS_DIR\s*\.\s*'includes\/class-account-plan-contract\.php'/);
  assert.match(premium, /get_entitlement\(\$id\)/);
  assert.match(premium, /return\s+\(bool\)\$premium\s*\|\|\s*\$entitlement\['paid_active'\]/);
  assert.doesNotMatch(premium, /cm_premium_expires_at/);
});
