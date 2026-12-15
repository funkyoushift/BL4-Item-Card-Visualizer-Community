'use strict';
// Compare complete JSON results. The parent receives only counts, times and digests.
const {fork} = require('node:child_process');
const {createHash} = require('node:crypto');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');

function measure(load, items) {
  const start = performance.now();
  const evaluate = load();
  const imported = performance.now();
  const hashes = [];
  let first, total = 0;
  for (const item of items) {
    const before = performance.now();
    const result = evaluate(item);
    const elapsed = performance.now() - before;
    first ??= elapsed;
    total += elapsed;
    hashes.push(createHash('sha256').update(JSON.stringify(result)).digest('hex'));
  }
  return {hashes, importMs: imported-start, firstMs: first, evaluationMs: total,
    wallMs: performance.now()-start, maxRSSKiB: process.resourceUsage().maxRSS};
}

function collect(root, input) {
  return new Promise((resolve, reject) => {
    const child = fork(__filename, ['--worker', input], {cwd:root, stdio:'ignore'});
    let result;
    child.on('message', data => { result = data; });
    child.once('error', reject);
    child.once('close', code => {
      if (code !== 0 || !result) reject(Error('Evaluator failed'));
      else resolve(result);
    });
  });
}

function mismatch(a, b) {
  assert.equal(a.length, b.length);
  return a.reduce((n, hash, i) => n + Number(hash !== b[i]), 0);
}

async function main(args) {
  if (args[0] === '--worker' && process.send) {
    const items = JSON.parse(fs.readFileSync(args[1], 'utf8').replace(/^\uFEFF/, ''));
    assert(Array.isArray(items) && items.length && items.every(s => typeof s === 'string' && s.length));
    process.send(measure(() => require(path.resolve('local.cjs')).evaluate, items));
    return;
  }
  if (args.length === 1 && args[0] === '--self-test') {
    const test = rows => measure(() => s => ({value:s}), rows).hashes;
    const ref = test(['a','a','A']);
    assert.equal(mismatch(ref, test(['a','a','A'])), 0);
    assert.equal(mismatch(ref, test(['A','a','a'])), 2);
    assert.throws(() => mismatch(ref, test(['a'])));
    console.log('Order, duplicates, case and count checks passed.');
    return;
  }
  assert.equal(args.length, 3);
  const [base, candidate, input] = args.map(s => path.resolve(s));
  const {hashes: a, ...baseline} = await collect(base, input);
  const {hashes: b, ...trial} = await collect(candidate, input);
  const changedRows = mismatch(a, b);
  console.log(JSON.stringify({count:a.length, changedRows, baseline, trial}));
  if (changedRows) process.exitCode = 1;
}
main(process.argv.slice(2)).catch(() => {
  console.error('Comparison failed. Check both local runtimes and the input array.');
  process.exitCode = 2;
});
