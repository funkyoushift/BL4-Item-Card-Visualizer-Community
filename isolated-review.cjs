'use strict';
// Offline experiments only. No production imports, observed labels or preview state.
const path = require('node:path');
const { unwrap, display, scaledHit } = require('./review-candidates.cjs');
const f = Math.fround;
const active = mask => (Number(mask ?? 3) & 1) !== 0;
const chargeKey = "attribute'weapon_compare_charge_time'";
const reloadKey = "attribute'weapon_compare_reload_time'";

function cellValue(reader, defaults, cell) {
  if (!cell?.columnname || !cell.rowname || !cell.datatable) return null;
  const r = reader.lookupTable(cell);
  if (r?.status === 'found') {
    if (r.value == null || String(r.value).trim() === '') return null;
    return Number.isFinite(Number(r.value)) ? Number(r.value) : null;
  }
  if (r?.status !== 'absent' || !r.rowStruct) return null;
  const types = defaults.filter(s =>
    ("Asset'" + s.package + '.' + s.struct + "'").toLowerCase() === r.rowStruct.toLowerCase());
  if (types.length !== 1) return null;
  const clean = s => s.replace(/_\d+_[0-9a-f]{32}$/i, '').toLowerCase();
  const fields = types[0].fields.filter(x => clean(x.name) === clean(cell.columnname));
  const field = fields[0];
  if (fields.length !== 1 || !['DoubleProperty', 'FloatProperty'].includes(field.type)) return null;
  return Number.isFinite(field.default) ? field.default : null;
}

function pointFactor(points, step, scale, rarity, decreasing = false) {
  if (![points, step, scale, rarity].every(Number.isFinite) || Math.min(step, scale, rarity) <= 0) return null;
  const delta = f(f(f(f(step) * f(rarity)) * f(scale)) * f(points));
  return Number.isFinite(delta) ? f(1 + Math.max(-1, decreasing ? -delta : delta)) : null;
}

function durationFactor(points, step, scale, rarity) {
  return pointFactor(points, step, scale, rarity, true);
}

function pointGroups(model, tag) {
  const points = [0, 0];
  for (const { value: aspect } of model.aspects) {
    if (!active(aspect.usemodebitmask)) continue;
    for (const mod of aspect.statmodifiers ?? []) {
      if (mod.stattagname?.toLowerCase() !== tag) continue;
      const v = mod.modifiervalue;
      if (v?.constant == null || !String(v.constant).trim() || v.attribute ||
          (v.datatablevalue && v.datatablevalue.datatable !== "gbx_ue_data_table'none'")) return null;
      const lane = Number(aspect.usemodebitmask != null);
      points[lane] = f(points[lane] + f(Number(v.constant)));
    }
  }
  return points;
}

function statScales(model, read, row) {
  const cell = columnname => read({
    datatable: "gbx_ue_data_table'Weapon_Stats'", rowname: row, columnname
  });
  return [cell('Default'), cell(model.identity.manufacturer)];
}

function duration(model, read, row, tag) {
  const points = pointGroups(model, tag);
  if (!points) return null;
  // Only accept the result when split and combined point groups agree.
  const [step, scale] = statScales(model, read, row);
  const convert = n => durationFactor(n, step, scale, model.statScale);
  const [shared, scoped] = points.map(convert);
  const combined = convert(f(points[0] + points[1]));
  if (shared === null || scoped === null || f(shared * scoped) !== combined) return null;
  return combined;
}

// Only used after the existing tied-primary checks. Preserve duplicates and
// source order inside each group. Do not guess missing table values.
function orderedScale(base, effects, factors, read) {
  if (!(base > 0) || !Number.isFinite(base) || !Array.isArray(effects) ||
      !Array.isArray(factors) || factors.length !== 2 || !factors.every(v => Number.isFinite(v) && v > 0)) return null;
  const shared = [], primary = [], both = [];
  for (const e of effects) {
    if (e.operation !== 'ScaleMultiply' || (e.postScale != null && Number(e.postScale) !== 1) ||
        (e.sourceAttribute && e.sourceAttribute !== "attribute'none'")) return null;
    const v = e.cookedValue == null && e.tableCell === 'absent' ? read(e.proposed) : e.cookedValue;
    if (!Number.isFinite(v) || v <= 0) return null;
    if (e.useModeMask == null) shared.push(v);
    else if (e.useModeMask === 1) primary.push(v);
    else if (e.useModeMask === 3) both.push(v);
    else return null;
  }
  if (!primary.length || !both.length) return null;
  return scaledHit(base, [...shared, ...factors, ...primary, ...both]);
}

function orderedAttributes(model, read, t) {
  const i = t.inputs;
  if (i.burstCount !== 1 || t.usesHeatMagazine || !Array.isArray(i.damageEffects) ||
      !Array.isArray(i.rateEffects) || i.rateEffects.some(e => e.useModeMask == null)) return null;
  const points = pointGroups(model, 'damage');
  const cadence = pointGroups(model, 'fire_rate');
  if (!points || !cadence) return null;
  const [step, scalar] = statScales(model, read, 'Fire_Rate');
  const damageFactors = points.map(n => pointFactor(n, i.damageStep, i.primaryDamagePointScale, model.statScale));
  const rateFactors = cadence.map(n => pointFactor(n, step, scalar, model.statScale));
  const hit = orderedScale(i.damageFormula?.candidate, i.damageEffects, damageFactors, read);
  const rate = orderedScale(i.baseRate, i.rateEffects, rateFactors, read);
  if (!hit || !rate) return null;
  return { hit, rate };
}

function pairedCycle(model, read, resolve, evaluate) {
  if (model.identity.type !== 'weapon_sg' || model.identity.manufacturer !== 'Jakobs' ||
      model.inventory.chain.at(-1)?.key?.toUpperCase() !== 'JAK_SG' ||
      model.composition.candidates.length !== 1 ||
      model.parts[0]?.candidates[0]?.key?.toLowerCase() !== model.composition.candidates[0].key.toLowerCase()) return null;
  const modes = model.aspects.filter(({ value: v }) =>
    v.structtype?.endsWith(".WeaponUseModeAspect'") && active(v.usemodebitmask));
  if (new Set(modes.map(x => x.part)).size !== 2 || modes.some(({ value: v }) =>
      v.usemodetag !== 'barrel' || (v.selectionpriority ?? 'Default') !== 'Default' ||
      v.bremoveusemodes || v.bremovefromusemodes || Number(v.usemodebitmask) !== 3 ||
      !v.behavior?.firerate || !v.behavior.structtype?.endsWith(".WeaponBehaviorDef_FireProjectile'"))) return null;
  const charges = model.aspects.filter(({ value: v }) =>
    active(v.usemodebitmask) && v.behavior?.structtype?.endsWith(".WeaponBehaviorDef_Charge'"));
  const charge = charges[0]?.value.behavior.chargetime;
  if (charges.length !== 1 || charges[0].value.inv_aspect?.toLowerCase() !== 'borg_charge' ||
      charge?.attribute || charge?.constant != null ||
      charge?.datatablevalue?.datatable !== "gbx_ue_data_table'Table_WeaponBorgCharge_Init'") return null;
  const seconds = read(charge.datatablevalue);
  const modifiers = model.modifierInputs.filter(x => active(x.useModeMask));
  const reloads = modifiers.filter(x => x.attribute === "attribute'weapon_reload_time'");
  if (!(seconds > 0) || modifiers.some(x => x.attribute === "attribute'weapon_charge_time'") ||
      !reloads.length || reloads.some(x => x.operation !== 'OverrideBaseValue' ||
        !Number.isFinite(x.cookedValue) || x.cookedValue !== read(x.proposed))) return null;
  const reload = duration(model, read, 'Reload_Time', 'reload_speed');
  const factor = duration(model, read, 'Charge_Time', 'fire_rate');
  if (reload !== 0 || factor === null) return null;
  const selectedMode = modes[0];
  const t = resolve(model, selectedMode);
  const data = t?.inputs?.chargeTrace?.dpsInputs;
  if (!data || t.displayReloadSeconds !== 0 || t.inputs.showsCyclicRate ||
      !Number.isInteger(t.projectiles) || t.projectiles <= 0 ||
      ![t.damage, t.fireRatePerSecond].every(v => Number.isFinite(v) && v > 0)) return null;
  const adjusted = f(f(seconds) * factor);
  if (data[chargeKey] == null || f(data[chargeKey]) !== adjusted ||
      (data[reloadKey] != null && data[reloadKey] !== 0)) return null;
  const cycle = { ...data, [reloadKey]: 0, [chargeKey]: adjusted };
  if (Object.values(cycle).some(v => !Number.isFinite(v) || v < 0) ||
      !(cycle["attribute'weapon_compare_shots_per_mag'"] > 0) ||
      f(cycle["attribute'weapon_damage_per_shot'"]) !== f(t.damage * t.projectiles)) return null;
  // Re-evaluate both operands together. The comparison rate is unrounded.
  // Keep the previous estimate outside the supported stack shape.
  const ordered = orderedAttributes(model, read, t);
  const hit = ordered?.hit ?? t.damage;
  const rate = ordered?.rate ?? t.fireRatePerSecond;
  if (ordered) {
    cycle["attribute'weapon_damage_per_shot'"] = f(hit * t.projectiles);
    cycle["attribute'weapon_compare_burst_fire_rate'"] = rate;
  }
  const dps = evaluate(cycle);
  if (!Number.isFinite(dps) || dps <= 0) return null;
  return {
    provider: selectedMode.part, hit, projectiles: t.projectiles,
    damage: display(hit, true) + (t.projectiles > 1 ? ' x ' + t.projectiles : ''),
    rate, chargeSeconds: adjusted, reloadSeconds: 0,
    shotsPerMagazine: cycle["attribute'weapon_compare_shots_per_mag'"], dps: display(dps), rawDps: dps
  };
}

function createCycleReviewer(folder) {
  const load = name => require(path.join(path.resolve(folder), name));
  const api = load('local.cjs');
  const { makeBaseFormulaReader } = load('base-formulas.cjs');
  const { resolvePrimaryCandidate } = load('weapon-primary-candidate.cjs');
  const { evaluateExpression } = load('attribute-expression.cjs');
  const defaults = load('installed-evidence/fmodel-gear-struct-defaults.json').records;
  const reader = makeBaseFormulaReader([0, 4, 6].flatMap(i =>
    ['attribute', 'gbx_ue_data_table'].map(k => unwrap(load('installed-evidence/Nexus-Data-' + k + i + '.json')))));
  const formula = reader.expressionFor("attribute'weapon_dps_estimate'");
  const text = typeof formula === 'string' ? formula : formula?.formula;
  if (typeof text !== 'string' || !text.trim()) return () => ({ status: 'unsupported', reason: 'missing_dps_formula' });
  const read = cell => cellValue(reader, defaults, cell);
  const compute = cycle => evaluateExpression(formula, k => cycle[k.toLowerCase()], reader.tableValue, true);
  const resolve = (m, selectedMode) => resolvePrimaryCandidate({
    ...m, manufacturer: m.identity.manufacturer, rarity: m.identity.rarity
  }, reader, { selectedMode, displayTie: true, traceTiming: true });
  return serial => {
    const m = api.evaluate(serial, { traceTiming: true });
    if (m.headerKind !== 1 || m.inventory.unresolved || m.composition.unresolved ||
        m.parts.some(p => p.candidates.length !== 1) || m.aspects.some(x => x.unresolved.length)) return null;
    return pairedCycle(m, read, resolve, compute);
  };
}

module.exports = { createCycleReviewer, pairedCycle, cellValue, durationFactor, orderedScale, orderedAttributes };
if (require.main === module) {
  if (!process.argv[2]) throw new Error('Supply a local runtime directory');
  const review = createCycleReviewer(process.argv[2]);
  require('node:readline').createInterface({ input: process.stdin }).on('line', serial => {
    try { console.log(JSON.stringify({ experimental: review(serial) })); }
    catch { console.log(JSON.stringify({ error: 'Invalid input or incompatible runtime' })); }
  });
}
