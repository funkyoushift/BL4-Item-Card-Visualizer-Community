const { effectValue } = require('./modifier-evaluator.cjs');
const { records } = require('./installed-evidence/fmodel-gear-struct-defaults.json');

function resolveRepkitFraction(effects, lookupTable) {
  if (effects.length !== 1 || effects[0].operation !== 'OverrideBaseValue') return null;
  const [effect] = effects;
  const address = effect.proposed;
  let fallback;
  if (effect.tableCell === 'absent' &&
      /^Health_(Instant|OverTime)$/i.test(address?.columnname ?? '')) {
    const { rowStruct } = lookupTable(address);
    const schema = records.find(record => record.struct === 'Struct_RepKit_Manufacturer' &&
      `Asset'${record.package}.${record.struct}'`.toLowerCase() === rowStruct?.toLowerCase());
    fallback = schema?.fields.find(field =>
      field.name.replace(/_\d+_[a-f0-9]{32}$/i, '').toLowerCase() === address.columnname.toLowerCase())?.default;
  }
  const value = effectValue(effect, fallback);
  return Number.isFinite(value) && value >= 0 && value <= 1 ? value : null;
}

function resolveRepkitScaledValue(effects, lookupTable, baseOperation = 'OverrideBaseValue') {
  const bases = effects.filter(effect => effect.operation === baseOperation);
  const base = bases.length === 1 ? effectValue(bases[0]) : null;
  if (!Number.isFinite(base)) return null;
  let scale = 1;
  let increase = 0;
  let reduction = 0;
  for (const effect of effects) {
    if (effect === bases[0]) continue;
    if (effect.operation !== null && effect.operation !== 'ScaleMultiply' && effect.operation !== 'ScaleAdd') return null;
    const address = effect.proposed;
    let fallback;
    if (address && effect.tableCell === 'absent') {
      const { rowStruct } = lookupTable(address);
      const schema = records.find(record => /Struct_RepKit_(?:BaseData|Augment)$/.test(record.struct) &&
        `Asset'${record.package}.${record.struct}'`.toLowerCase() === rowStruct?.toLowerCase());
      fallback = schema?.fields.find(field => field.name.toLowerCase() === address.columnname?.toLowerCase())?.default;
    }
    const value = effectValue(effect, fallback);
    if (value === null) return null;
    if (effect.operation === 'ScaleMultiply') scale = Math.fround(scale * Math.fround(value));
    else if (value < 0) reduction -= value;
    else increase += value;
  }
  const factor = Math.fround(scale * (1 + increase) / (1 + reduction));
  const value = Math.fround(base * factor);
  return Number.isFinite(value) && value >= 0 ? value : null;
}

// Native widget records zero fixed healing for this coordinated override.
// An omitted scalar in isolation does not establish a zero default.
function fixedHealingSuppression(aspects) {
  const key = name => "attribute'repair_kit_health" + name + "'";
  const candidates = aspects.filter(({ value, unresolved }) => {
    const rows = value.attributeeffects;
    if (unresolved?.length || !Array.isArray(rows)) return false;
    const has = (suffix, operation, check) => rows.some(row =>
      row.attributetomodify?.toLowerCase() === key(suffix) &&
      row.modifiertype === operation && check(row.modifiervalue));
    return has('', 'ScaleMultiply', v => v === undefined) &&
      has('_over_time_pct', 'OverrideBaseValue', v => v === undefined) &&
      has('_instant_pct', 'OverrideBaseValue', v =>
        v && Object.keys(v).length === 1 && Number(v.constant) === 1);
  });
  if (candidates.length !== 1) return null;
  const source = candidates[0];
  for (const { value } of aspects) {
    for (const row of value.attributeeffects || []) {
      if (row.attributetomodify?.toLowerCase() === key('') &&
          ![undefined, 'PreAdd', 'ScaleMultiply', 'ScaleAdd'].includes(row.modifiertype)) return null;
    }
  }
  return { part: source.part, reason: 'Coordinated fixed healing suppression', fixedHealing: 0 };
}

module.exports = { resolveRepkitFraction, resolveRepkitScaledValue, fixedHealingSuppression };
