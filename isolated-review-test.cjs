'use strict';
const assert = require('node:assert/strict');
const { cellValue, durationFactor, orderedScale, orderedAttributes, pairedCycle, createCycleReviewer } = require('./isolated-review.cjs');
const { keyFor, history, previewWords } = require('./review-history.cjs');

// A missing expression must not terminate a batch or evaluate any serial.
const fs = require('node:fs');
const path = require('node:path');
const temp = fs.mkdtempSync(path.join(require('node:os').tmpdir(), 'cycle-test-'));
try {
  const evidence = path.join(temp, 'installed-evidence');
  fs.mkdirSync(evidence);
  for (const file of ['local', 'weapon-primary-candidate', 'attribute-expression'])
    fs.writeFileSync(path.join(temp, file + '.cjs'), 'module.exports = {};');
  fs.writeFileSync(path.join(temp, 'base-formulas.cjs'),
    'exports.makeBaseFormulaReader = () => ({ expressionFor: () => exports.expression });');
  fs.writeFileSync(path.join(evidence, 'fmodel-gear-struct-defaults.json'), '{"records":[]}');
  for (const layer of [0, 4, 6]) for (const kind of ['attribute', 'gbx_ue_data_table'])
    fs.writeFileSync(path.join(evidence, 'Nexus-Data-' + kind + layer + '.json'), '{}');
  const stub = require(path.join(temp, 'base-formulas.cjs'));
  for (stub.expression of [undefined, null, {}, { formula: ' ' }, '']) {
    const missing = createCycleReviewer(temp);
    for (const serial of ['first', 'second'])
      assert.deepEqual(missing(serial), { status: 'unsupported', reason: 'missing_dps_formula' });
  }
} finally {
  fs.rmSync(temp, { recursive: true, force: true });
}

const col = { datatable: 't', rowname: 'sample', columnname: 'factor' };
const schema = { package: '/A', struct: 'B', fields: [
  { name: 'Factor', type: 'DoubleProperty', default: 1 }
] };
const lookup = cell => ({ lookupTable: () => cell });
const absent = lookup({ status: 'absent', rowStruct: "Asset'/A.B'" });
assert.equal(cellValue(lookup({ status: 'found', value: '0' }), [schema], col), 0);
assert.equal(cellValue(absent, [schema], col), 1);
assert.equal(cellValue(absent, [], col), null);
assert.equal(cellValue(absent, [schema, schema], col), null);
assert.equal(cellValue(lookup({ status: 'unknown' }), [schema], col), null);
assert.equal(durationFactor(20, 0.1, 1, 1), 0);
assert.equal(durationFactor(-1, 0.25, 1, 1), 1.25);
assert.equal(durationFactor(0, null, 1, 1), null);

// Synthetic factors that differ by one binary32 step if the two masks swap.
const effect = (cookedValue, useModeMask) => ({ operation: 'ScaleMultiply', cookedValue, useModeMask });
const direct = [effect(.51, 3), effect(1.17, 1), effect(.9)];
const scale = xs => orderedScale(100, xs, [1, 1.3], () => null);
assert.equal(scale(direct), 69.81389617919922);
assert.equal(scale([effect(.51, 1), effect(1.17, 3), effect(.9)]), 69.81388854980469);
assert.equal(scale([...direct, effect(2, 1), effect(2, 1)]), 4 * scale(direct));
assert.equal(scale(direct.slice(1)), null);
for (const invalid of [effect(1, 2), effect(null, 1), effect(0, 1), effect(Infinity, 1),
  { ...effect(1, 1), operation: 'ScaleAdd' }, { ...effect(1, 1), postScale: 2 },
  { ...effect(1, 1), sourceAttribute: 'unknown' }]) {
  assert.equal(scale([...direct, invalid]), null);
}
const omitted = { ...effect(null, 3), tableCell: 'absent', proposed: col };
assert.equal(orderedScale(100, [...direct, omitted], [1, 1.3],
  cell => cellValue(absent, [schema], cell)), scale(direct));
assert.equal(scale([...direct, omitted]), null);

const part = (key, layer = 4) => ({ candidates: [{ key, layer }] });
const model = {
  headerKind: 1, level: 10, statScale: 1,
  identity: { type: 'weapon_sg', manufacturer: 'Jakobs' },
  inventory: { chain: [{ key: 'JAK_SG' }] },
  composition: { candidates: [{ key: 'root' }] },
  parts: [part('root'), part('a'), part('b'), part('b')],
  modifierInputs: [{ attribute: "attribute'weapon_reload_time'", operation: 'OverrideBaseValue',
    proposed: { rowname: 'reload' }, cookedValue: 2 }],
  aspects: ['a', 'b'].map(part => ({ part, value: {
    structtype: "Asset'/Script/GbxWeapon.WeaponUseModeAspect'", usemodebitmask: '3',
    usemodetag: 'barrel', behavior: {
      structtype: "Asset'/Script/OakGame.WeaponBehaviorDef_FireProjectile'", firerate: {}
    }
  } }))
};
model.aspects.push({ value: { inv_aspect: 'borg_charge', behavior: {
  structtype: "Asset'/Script/OakGame.WeaponBehaviorDef_Charge'",
  chargetime: { datatablevalue: { datatable: "gbx_ue_data_table'Table_WeaponBorgCharge_Init'" } }
}, statmodifiers: [{ stattagname: 'reload_speed', modifiervalue: { constant: '12' } }] } });
const read = c => c.rowname === 'reload' ? 2 : c.columnname === 'Default' ? 0.1 : 1;
const resolve = (m, first) => ({
  damage: first.part === 'a' ? 10 : 20, projectiles: 2, fireRatePerSecond: 4,
  displayReloadSeconds: 0,
  inputs: { chargeTrace: { dpsInputs: {
    "attribute'weapon_damage_per_shot'": first.part === 'a' ? 20 : 40,
    "attribute'weapon_compare_shots_per_mag'": 8,
    "attribute'weapon_compare_burst_fire_rate'": 4,
    "attribute'weapon_compare_reload_time'": null,
    "attribute'weapon_compare_charge_time'": 1
  } } }
});
const evaluate = args => {
  assert.equal(args["attribute'weapon_compare_reload_time'"], 0);
  return args["attribute'weapon_damage_per_shot'"] * 8 / 3;
};
const run = m => pairedCycle(m, read, resolve, evaluate);
const sample = structuredClone(model);
sample.aspects.push({ value: { usemodebitmask: '3', statmodifiers: [
  { stattagname: 'damage', modifiervalue: { constant: '3' } },
  { stattagname: 'fire_rate', modifiervalue: { constant: '-1' } }
] } });
const attrs = { inputs: { damageFormula: { candidate: 100 }, damageStep: .1,
  primaryDamagePointScale: 1, baseRate: 5, burstCount: 1,
  damageEffects: direct, rateEffects: [effect(1, 3), effect(1, 1)] } };
assert.deepEqual(orderedAttributes(sample, read, attrs), { hit: scale(direct), rate: 4.5 });
assert.equal(orderedAttributes(sample, read, { ...attrs, usesHeatMagazine: true }), null);
assert.equal(orderedAttributes(sample, () => null, attrs), null);
assert.equal(run(model).dps, '53');
const second = structuredClone(model);
[second.aspects[0], second.aspects[1]] = [second.aspects[1], second.aspects[0]];
[second.parts[1], second.parts[2]] = [second.parts[2], second.parts[1]];
assert.equal(run(second).dps, '107');
assert.equal(keyFor(model), keyFor(second));
assert.notEqual(keyFor(model), keyFor({ ...model, parts: model.parts.slice(0, -1) }));
assert.notEqual(keyFor(model), keyFor({ ...model, parts: [...model.parts.slice(0, -1), part('b', 6)] }));
assert.notEqual(keyFor(model), keyFor({ ...model, level: 11 }));
assert.equal(keyFor({ ...model, parts: [{ candidates: [] }] }), null);
for (const change of [
  m => { m.aspects[0].value.selectionpriority = 'High'; },
  m => { m.aspects[1].value.bremoveusemodes = true; },
  m => { m.modifierInputs[0].cookedValue = 3; },
  m => { m.modifierInputs.push({ attribute: "attribute'weapon_charge_time'" }); },
  m => { m.aspects[2].value.statmodifiers.length = 0; },
  m => { m.aspects.push(m.aspects[2]); },
  m => { m.parts.reverse(); }
]) {
  const altered = structuredClone(model);
  change(altered);
  assert.equal(run(altered), null);
}
const ids = [0x210000040n, 0x210000060n, 0x210000040n];
const words = xs => previewWords(0x210000000n, 0x210000020n, 60, xs);
assert.deepEqual(words(ids), [60, 3258191970, 1399707889, 2437053320]);
assert.deepEqual(words(ids), words([ids[1], ids[0], ids[2]]));
assert.notDeepEqual(words(ids), words(ids.slice(1)));
assert.equal(ids[1], 0x210000060n);
assert.throws(() => words([0n]), RangeError);
const visit = history();
visit('a');
for (let i = 0; i < 12; i++) visit('b');
assert.equal(visit(null).status, 'unknown');
assert.deepEqual(visit('a'), { row: 14, status: 'check-order', previous: 0, distinct: 1 });
for (let i = 0; i < 12; i++) visit('k' + i);
assert.equal(visit('a').status, 'no-recent-match');
assert.throws(() => history(0), RangeError);

if (process.argv[2]) {
  const review = createCycleReviewer(process.argv[2]);
  const cases = JSON.parse(require('node:fs').readFileSync(process.argv[3], 'utf8'));
  assert.ok(cases.length > 0);
  for (const [i, x] of cases.entries()) {
    const v = review(x.serial);
    const result = v && { damage: v.damage, dps: v.dps };
    assert.deepEqual(result, x.expected, 'Fixture index ' + i);
  }
  console.log('Private cases passed', cases.length);
}
console.log('Isolated review checks passed');
