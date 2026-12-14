'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { createReviewer, display, scaledHit } = require('./review-candidates.cjs');

// Synthetic inputs check arithmetic and formatting without shipping a game dataset.
assert.equal(scaledHit(10, [1.5, 2]), 30);
assert.equal(scaledHit(1, [1.1, 1.2]), Math.fround(Math.fround(1.1) * Math.fround(1.2)));
assert.equal(scaledHit(1, [null]), null);
assert.equal(scaledHit(0, []), null);
assert.equal(scaledHit(Infinity, []), null);
assert.equal(display(0), '0');
assert.equal(display(1234.5), '1,235');
assert.equal(display(99999.4), '99,999');
assert.equal(display(99999.5), '100k');
assert.equal(display(123800, true), '123k');
assert.equal(display(123800), '124k');
assert.throws(() => display(NaN), RangeError);
console.log('Arithmetic and display checks passed');

const [runtime, fixtures] = process.argv.slice(2);
if (runtime || fixtures) {
  if (!runtime || !fixtures) throw new Error('Provide both a runtime and a private fixture file');
  const review = createReviewer(runtime);
  const cases = JSON.parse(fs.readFileSync(fixtures, 'utf8'));
  assert(Array.isArray(cases) && cases.length > 0);
  let failures = 0,
    eligible = 0;
  for (const [index, item] of cases.entries()) {
    try {
      const result = review(item.serial);
      if (Object.keys(result).length) eligible++;
      assert.deepEqual(result, item.expected);
    } catch {
      // Do not log the private serial, expected values or game text.
      console.error('Review failed at index', index);
      failures++;
    }
  }
  console.log({ inputs: cases.length, eligible, failures });
  if (failures) process.exitCode = 1;
}

// Exercise the same typed object boundary as the offline loader.
const { unwrap, expression } = require('./review-candidates.cjs');
const wrap = value => ({ __type: 'map:read_only', value });
const plain = { records: [{ entries: [{ demo: { attribute: 'test', value: { expression: 'demo' } } }] }] };
const typed = { records: [wrap({ entries: [{ demo: wrap({
  attribute: wrap('test'), value: wrap({ expression: wrap('demo') })
}) }] })] };
for (const source of [plain, typed]) {
  const result = unwrap(source);
  assert.deepEqual(result, plain);
  const v = result.records[0].entries[0].demo;
  const index = new Map([[v.attribute, { v }]]);
  assert.deepEqual(expression(index, 'test'), { formula: 'demo' });
  assert.match(expression(index, 'missing').unsupported, /Missing formula/);
}
assert.deepEqual(unwrap(wrap([null, wrap(0), false])), [null, 0, false]);

async function testPairing() {
  const html = fs.readFileSync(require('node:path').join(__dirname, 'review.html'), 'utf8');
  const validate = require('node:vm').runInNewContext(
    '(' + html.slice(html.indexOf('async function validatePair'), html.indexOf('let selection =')) + ')',
    { crypto: require('node:crypto').webcrypto });
  const bytes = Buffer.from('[{"id":"a"}]');
  const sourceSha256 = require('node:crypto').createHash('sha256').update(bytes).digest('hex');
  const data = JSON.parse(bytes);
  const follow = { sourceSha256, changed: { a: {} } };
  assert.equal(await validate(bytes, data, follow), follow.changed);
  await assert.rejects(validate(Buffer.from('changed'), data, follow));
  await assert.rejects(validate(bytes, data, { changed: {} }));
  await assert.rejects(validate(bytes, data, { sourceSha256, changed: { b: {} } }));
  await assert.rejects(validate(bytes, data.concat(data), follow));
}
testPairing().catch(error => { console.error(error); process.exitCode = 1; });
