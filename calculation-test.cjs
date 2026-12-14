'use strict';
// Accept private fixtures by path. Keep serials out of comparison messages.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const [runtime, file] = process.argv.slice(2);
if (!runtime || !file) throw new Error('Usage: node calculation-test.cjs RUNTIME PRIVATE_CASES.json');
const root = path.resolve(runtime);
const api = require(path.join(root, 'local.cjs'));
const cases = JSON.parse(fs.readFileSync(file, 'utf8').replace(/^\uFEFF/, ''));
assert(Array.isArray(cases) && cases.length);
for (const {serial, expected} of cases) {
  assert(typeof serial === 'string' && serial.length && expected && !Array.isArray(expected) && typeof expected === 'object');
  assert(Object.keys(expected).length && Object.values(expected).every(v => v === null || typeof v === 'string'));
}
const php = spawnSync(process.env.PHP_BIN || 'php', ['-r', String.raw`
require 'Bl4ItemCards/private/Investigations.php';
foreach (json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR) as $case) {
    $rows = Investigations::evaluate($case['serial'])['properties'];
    $selected = [];
    foreach ($rows as $row) {
        if (array_key_exists($row['label'], $case['expected'])) $selected[$row['label']][] = $row['display'];
    }
    echo json_encode($selected, JSON_THROW_ON_ERROR)."\n";
}`], {cwd:root, input:JSON.stringify(cases), encoding:'utf8', maxBuffer:32e6});
if (php.error) throw php.error;
assert.equal(php.status, 0, 'PHP evaluation failed');
const values = php.stdout.trim().split(/\r?\n/).map(line => JSON.parse(line));
assert.equal(values.length, cases.length);
let checks = 0;
for (const [i, {serial, expected}] of cases.entries()) {
  const rows = api.evaluate(serial).properties;
  for (const [label, display] of Object.entries(expected)) {
    const want = display === null ? [] : [display];
    const js = rows.filter(r => r.label === label).map(r => r.display);
    assert.deepEqual(js, want, 'JavaScript case '+(i+1)+' '+label);
    assert.deepEqual(values[i][label] ?? [], want, 'PHP case '+(i+1)+' '+label);
    checks++;
  }
}
console.log({cases:cases.length, checksPerEvaluator:checks});
