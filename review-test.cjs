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
