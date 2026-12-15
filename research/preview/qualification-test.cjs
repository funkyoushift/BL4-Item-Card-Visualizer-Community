'use strict';
const assert = require('node:assert/strict');
const {traceSources, reviewFlavor} = require('./qualification.cjs');

const stream = keys => keys.map((key, index) => ({key, index, sessionId: 1, constructed: true}));
const gap = Array.from({length: 10}, (_, i) => 'gap-' + i);
const last = keys => traceSources(stream(keys)).at(-1);
assert.deepEqual(last(['a', 'a', 'a']), {status: 'possible-reuse', sourceIndex: 0});
assert.equal(last(['a', ...gap.slice(1), 'a']).sourceIndex, 0);
assert.equal(last(['a', ...gap, 'a']).status, 'no-known-source');
assert.equal(last(['a', ...Array(12).fill('b'), 'a']).sourceIndex, 0);
assert.equal(last(['a', ...gap.slice(1), 'a', 'b', 'a']).sourceIndex, 0);
assert.equal(last(['a', ...gap.slice(1), 'a', 'b', gap[1]]).sourceIndex, null);
const invisible = stream(['a', ...gap, 'a']);
invisible[1].shown = false;
assert.equal(traceSources(invisible).at(-1).sourceIndex, null);
for (const edit of [{key: ''}, {sessionId: null}, {index: -1}, {constructed: false}, {key: {}}]) {
  const rows = stream(['a', 'b', 'a']);
  Object.assign(rows[1], edit);
  const result = traceSources(rows);
  assert.equal(result[1].status, 'unknown');
  assert.equal(result[2].sourceIndex, null);
}
for (const edit of [{sessionId: 2}, {index: 20}, {index: 0}]) {
  const rows = stream(['a', 'a']);
  Object.assign(rows[1], edit);
  assert.equal(traceSources(rows)[1].status, 'no-known-source');
}

const group = priorities => ({
  type: 'classmod', resolved: true,
  rows: priorities.map((priority, i) => ({
    priority, visibility: 'visible', textState: 'resolved',
    display: 'line ' + i, template: 'line ' + i
  }))
});
const pair = group([1, 1]);
const snapshot = structuredClone(pair);
assert.deepEqual(reviewFlavor(pair), {index: 1, status: 'estimated'});
assert.deepEqual(pair, snapshot);
assert.equal(reviewFlavor(group([1, 1 + 1e-9])).index, 1);
assert.equal(reviewFlavor(group([3, 1, 1])).index, 1);
assert.equal(reviewFlavor(group(Array(8).fill(1))).index, 1);
for (const priorities of [[], [1], [1, 2, 2], [1, NaN], [1, 1e99], Array(9).fill(1)]) {
  assert.equal(reviewFlavor(group(priorities)), null);
}
assert.equal(reviewFlavor({...pair, resolved: false}), null);
assert.equal(reviewFlavor({...pair, type: 'other'}), null);
for (const edit of [{condition: true}, {visibility: 'hidden'}, {textState: 'unresolved'},
                    {display: 'different'}, {template: '{x}', display: '{x}'}]) {
  const changed = structuredClone(pair);
  Object.assign(changed.rows[0], edit);
  assert.equal(reviewFlavor(changed), null);
}
console.log('Source trace and tied flavor checks passed');
