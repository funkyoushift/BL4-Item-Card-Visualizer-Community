'use strict';
// Opt-in diagnostics. The viewer can compare these estimates against private
// observations without replacing the default model or changing the HTTP API.
const path = require('node:path');
const f = Math.fround;
const number = new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 });

// Only positive, zero-precision fields with ordinary six-digit compaction.
function display(value, integer = false) {
  if (!Number.isFinite(f(value)) || value < 0) throw new RangeError('Unsupported display value');
  let n = Math.floor(f(f(value) + 0.5));
  let suffix = '';
  if (n >= 100000) {
    suffix = n >= 10000000 ? 'M' : 'k';
    n = f(n / (suffix === 'M' ? 1000000 : 1000));
  }
  return number.format(integer ? Math.trunc(n) : n) + suffix;
}

function scaledHit(base, factors) {
  if (![base, ...factors].every((v) => Number.isFinite(f(v)))) return null;
  const scale = factors.reduce((value, x) => f(value * f(x)), 1);
  const hit = f(f(base) * scale);
  return Number.isFinite(hit) && hit > 0 ? hit : null;
}

// The reference exports mix typed Nexus nodes with plain records.
function unwrap(node) {
  if (Array.isArray(node)) return node.map(unwrap);
  if (!node || typeof node !== 'object') return node;
  if (typeof node.__type === 'string' && Object.hasOwn(node, 'value')) return unwrap(node.value);
  return Object.fromEntries(Object.entries(node).map(([key, value]) => [key, unwrap(value)]));
}
function expression(attrs, key) {
  const value = attrs.get(key)?.v?.value?.expression;
  return value ? { formula: value } : { unsupported: 'Missing formula ' + key };
}

function createReviewer(folder) {
  const runtime = path.resolve(folder);
  const load = (name) => require(path.join(runtime, name));
  const data = (type, layer) => unwrap(load('installed-evidence/Nexus-Data-' + type + layer + '.json'));
  const api = load('local.cjs');
  const { evaluateExpression } = load('attribute-expression.cjs');
  const { selectFiringBehaviors } = load('firing-behavior.cjs');
  const { makeBaseFormulaReader } = load('base-formulas.cjs');
  const reader = makeBaseFormulaReader(
    [0, 4, 6].flatMap((i) => ['attribute', 'gbx_ue_data_table'].map((k) => data(k, i))),
  );
  const defaults = load('installed-evidence/fmodel-gear-struct-defaults.json').records;
  const clean = (k) =>
    String(k)
      .replace(/_\d+_[a-f0-9]{32}$/i, '')
      .toLowerCase();
  function operand(effect) {
    if (Number.isFinite(effect.cookedValue)) return effect.cookedValue;
    if (effect.tableCell !== 'absent' || !effect.proposed) return null;
    const cell = reader.lookupTable(effect.proposed);
    if (cell.status !== 'absent' || !cell.rowStruct) return null;
    const schemas = defaults.filter(
      (x) => ("Asset'" + x.package + '.' + x.struct + "'").toLowerCase() === cell.rowStruct.toLowerCase(),
    );
    if (schemas.length !== 1) return null;
    const matches = schemas[0].fields.filter((x) => clean(x.name) === clean(effect.proposed.columnname));
    return matches.length === 1 ? matches[0].default : null;
  }

  function index(type) {
    const result = new Map();
    for (const layer of [0, 4, 6]) {
      const table = data(type, layer)[type];
      for (const [i, row] of table.records.entries())
        for (const [j, e] of (row.entries ?? []).entries()) {
          for (const [k, v] of Object.entries(e)) {
            if (!v?.[type]) continue;
            result.set((type + "'" + v[type] + "'").toLowerCase(), { layer, i, j, v });
          }
        }
    }
    return result;
  }
  const ui = index('ui_stat'),
    attrs = index('attribute');

  function bind(m) {
    const effects = m.aspects.filter((a) => a.value.structtype === "Asset'/Script/GbxGame.UIStatAspect'");
    const refs = (k) => new Set(effects.flatMap((a) => a.value[k] || []).map((s) => s.toLowerCase()));
    const removed = refs('uistatstoexclude');
    const ordinary = "ui_stat'uistat_dps_headline'";
    const enabled = [...refs('uistatstoinclude')].filter(
      (x) => !removed.has(x) && ui.get(x)?.v.displaygroup?.toLowerCase() === "ui_stat_group'headline'",
    );
    if (!removed.has(ordinary) || enabled.length !== 1) return null;
    const row = ui.get(enabled[0]);
    const values = Object.values(row.v.statvalue?.argsmap?.pairs ?? {}).filter((x) => x.key === 'dps');
    if (values.length !== 1 || row.v.statvalue.formattext.split(', ').slice(2).join(', ') !== '{dps}')
      return null;
    const arg = values[0].value;
    const formula = attrs.get(arg.attributedef?.toLowerCase());
    if (!formula?.v?.value?.expression) {
      return enabled[0] === "ui_stat'uistat_dps_headline_relay'"
        ? { unsupported: 'Missing Relay formula' } : null;
    }
    return {
      key: enabled[0],
      source: arg.attributedef,
      ui: [row.layer, row.i, row.j],
      attribute: [formula.layer, formula.i, formula.j],
      arg,
      formula: formula.v.value.expression,
    };
  }

  function heavy(m) {
    if (
      m.identity.type !== 'heavy_weapon_gadget' ||
      m.inventory.unresolved ||
      m.composition.unresolved ||
      m.parts.some((x) => x.candidates.length !== 1) ||
      m.aspects.some((x) => x.unresolved.length)
    )
      return null;
    const c = m.weaponPrimaryCandidate,
      i = c?.inputs;
    if (
      !i ||
      c.projectiles != null ||
      !Number.isFinite(c.damage) ||
      c.damage <= 0 ||
      i.burstCount !== 1 ||
      i.showsCyclicRate ||
      !Number.isFinite(c.fireRatePerSecond) ||
      c.fireRatePerSecond <= 0 ||
      !(Number.isInteger(c.magazine) && c.magazine > 0) ||
      c.usesHeatMagazine ||
      i.damagePoints?.length !== 0 ||
      !Number.isFinite(i.damageFormula?.candidate) ||
      !(i.damageFormula.candidate > 0)
    )
      return null;
    const sel = selectFiringBehaviors(
      m.aspects,
      1,
      (v) => /^barrel(?:_\d+)?$/i.test(v.usemodetag) && v.behavior?.firerate,
    );
    const chosen = sel.winners[0];
    if (
      sel.winners.length !== 1 ||
      chosen.part !== i.primaryMode?.part ||
      chosen.value.usemodetag !== 'barrel' ||
      !chosen.value.behavior.lightbeam ||
      chosen.value.behavior.projectilespershot != null ||
      chosen.value.behavior.structtype !== "Asset'/Script/OakGame.WeaponBehaviorDef_FireBeam'" ||
      chosen.value.behavior.damage?.attribute?.toLowerCase() !== i.damageFormula.source.toLowerCase()
    )
      return null;
    const count = i.projectileEffects;
    if (
      count?.length !== 1 ||
      count[0].operation !== 'OverrideBaseValue' ||
      count[0].cookedValue !== 1 ||
      !sel.candidates.some(
        (x) =>
          x.part === count[0].part &&
          x.value.behavior.lightbeam === chosen.value.behavior.lightbeam &&
          x.value.behavior.damage?.attribute === chosen.value.behavior.damage.attribute,
      ) ||
      m.modifierInputs.some((x) =>
        [
          "attribute'grenade_gadget_damage'",
          "attribute'weapon_compare_projectiles_per_shot'",
          "attribute'ordnance_damage_compare'",
        ].includes(x.attribute?.toLowerCase()),
      )
    )
      return null;
    const effects = i.damageEffects;
    if (
      !effects ||
      effects.some(
        (x) =>
          x.operation !== 'ScaleMultiply' || !Number.isFinite(x.cookedValue) || !((x.useModeMask ?? 3) & 1),
      )
    )
      return null;
    const ordered = [
      ...effects.filter((x) => x.useModeMask == null),
      ...effects.filter((x) => x.useModeMask != null),
    ];
    const hit = scaledHit(
      i.damageFormula.candidate,
      ordered.map((x) => x.cookedValue),
    );
    // Only an explicit single-unit override is supported.
    const shot = expression(attrs, "attribute'weapon_damage_per_shot'");
    const dps = expression(attrs, "attribute'weapon_dps_estimate_heavy'");
    if (shot.unsupported) return shot;
    if (dps.unsupported) return dps;
    const perShot = evaluateExpression(
      shot.formula,
      (k) =>
        ({
          "attribute'weapon_damage'": hit,
          "attribute'weapon_compare_projectiles_per_shot'": count[0].cookedValue,
        })[k.toLowerCase()],
      () => null,
      true,
    );
    if (!Number.isFinite(perShot) || perShot <= 0) return null;
    const raw = evaluateExpression(
      dps.formula,
      (k) =>
        ({
          "attribute'ordnance_damage_compare'": perShot,
          "attribute'weapon_max_loaded_ammo'": c.magazine,
          "attribute'weapon_compare_burst_fire_rate'": c.fireRatePerSecond,
        })[k.toLowerCase()],
      () => null,
      true,
    );
    if (
      !Number.isFinite(raw) ||
      raw <= 0 ||
      ui.get("ui_stat'uistat_damage_heavy'")?.v?.statvalue?.roundingmode !== 'RoundToInt' ||
      ui.get("ui_stat'uistat_dps_estimate_heavy'")?.v?.statvalue?.roundingmode !== 'RoundToInt'
    )
      return null;
    const show = (x) => display(x, true);
    return { damage: show(hit), dps: show(raw) };
  }

  function relay(model) {
    const w = model.weaponPrimaryCandidate;
    if (
      !w ||
      model.composition.unresolved ||
      model.inventory.unresolved ||
      model.parts.some((p) => p.candidates.length !== 1) ||
      model.aspects.some((a) => a.unresolved.length)
    )
      return null;
    const b = bind(model);
    if (b?.unsupported) return b;
    if (
      !b ||
      b.source.toLowerCase() !== "attribute'weapon_dps_estimate_relay'" ||
      b.key !== "ui_stat'uistat_dps_headline_relay'"
    )
      return null;
    const c = (w.orderedDisplay ?? w.trialMode ?? w).timingTrace;
    if (!c?.dpsInputs) return null;
    const inputs = { ...c.dpsInputs },
      r = "attribute'weapon_compare_reload_time'",
      q = "attribute'weapon_compare_charge_time'";
    if (inputs[r] !== null && inputs[q] !== null) return null;
    if (inputs[r] === null) inputs[r] = c.estimatedReload;
    if (inputs[q] === null) inputs[q] = c.cycleCharge;
    if (![inputs[r], inputs[q]].every((x) => Number.isFinite(x) && x >= 0)) return null;
    const value = evaluateExpression(
      b.formula,
      (k) => inputs[k.toLowerCase()] ?? null,
      () => null,
      true,
    );
    if (!(Number.isFinite(value) && value > 0)) return null;
    if (Number(b.arg.floatprecision ?? 0) !== 0) return null;
    return { dps: display(value, b.arg.roundingmode === 'RoundToInt') };
  }

  function alternate(m) {
    const sources = [
      { tag: 'Underbarrel_Railgun', ref: 'uistat_UB_MAL_SM_03' },
      { tag: 'Underbarrel_Laserwire', ref: 'uistat_UB_MAL_SM_01' },
    ];
    const a = m.alternateModeTrace;
    if (
      !a ||
      !m.level ||
      m.inventory?.unresolved ||
      m.composition?.unresolved ||
      m.parts.some((x) => x.candidates.length !== 1) ||
      m.aspects.some((x) => x.unresolved.length) ||
      m.inventory.chain.at(-1)?.key.toLowerCase() !== 'mal_sm'
    )
      return null;
    const spec = sources.find((x) => x.tag === a.tag);
    if (!spec || !Number.isFinite(a.base) || !a.points?.every(Number.isFinite) || a.pointGroups?.shared !== 0)
      return null;
    const eligible = m.aspects.filter((x) => x.value.usemodebitmask === '2' && x.value.behavior?.damage);
    if (eligible.length !== 1 || eligible[0].part !== a.part) return null;
    if (
      m.aspects.some(
        (x) =>
          x.value.usemodebitmask == null &&
          x.value.statmodifiers?.some((y) => y.stattagname?.toLowerCase() === 'damage'),
      )
    )
      return null;
    const effects = m.modifierInputs.filter(
      (x) => x.attribute?.toLowerCase() === "attribute'weapon_damage'" && (x.useModeMask ?? 3) & 2,
    );
    if (effects.length !== a.modifiers.length) return null;
    const ref = "ui_stat'" + spec.ref + "'";
    const row = ui.get(ref.toLowerCase())?.v.statvalue;
    const args = Object.values(row?.argsmap?.pairs ?? {}).filter((x) => x.key === 'damage');
    if (
      args.length !== 1 ||
      args[0].value.attributedef !== "attribute'weapon_damage'" ||
      args[0].value.attributeindex !== '1' ||
      !args[0].value.structtype.endsWith(".NumericDisplayValue'") ||
      !m.aspects.some((x) => x.part === a.part && x.value.uistatstoinclude?.includes(ref)) ||
      !a.source ||
      eligible[0].value.behavior.damage.attribute !== a.source
    )
      return null;
    const i = m.weaponPrimaryCandidate?.inputs;
    if (![i?.damageStep, i?.damageManuScale, i?.rarityScale].every(Number.isFinite)) return null;
    const points = a.points.reduce((sum, x) => sum + x, 0);
    const step = f(f(f(i.damageStep) * f(i.rarityScale)) * f(i.damageManuScale));
    const bonus = f(1 + Math.max(-1, f(step * f(points))));
    const factors = (global) => effects.filter((x) => (x.useModeMask == null) === global).map(operand);
    if (effects.some((x) => x.operation !== 'ScaleMultiply')) return null;
    const hit = scaledHit(a.base, [...factors(true), bonus, ...factors(false)]);
    if (!hit) return null;
    const damage = display(hit);
    const template = row.formattext?.split(', ').slice(2).join(', ');
    if (!template?.includes('{damage}')) return null;
    const text = template.replace('{damage}', damage);
    return text.includes('{') ? null : { ident: spec.ref, damage, text };
  }

  function composition(serial, model) {
    const list = model.composition.candidates;
    if (
      model.identity.type !== 'grenade_gadget' ||
      model.composition.unresolved !== 'Multiple encoded compositions' ||
      !list ||
      list.length < 3 ||
      model.aspects.some((x) => x.value.structtype?.includes('GrenadeBehaviorAspect'))
    )
      return null;
    const branches = list.map((_, compositionIndex) => api.evaluate(serial, { compositionIndex }));
    if (
      branches.some(
        (b) =>
          b.composition.unresolved ||
          !Number.isFinite(b.statScale) ||
          b.statScale !== branches[0].statScale ||
          b.aspects.some((x) => x.unresolved.length),
      )
    )
      return null;
    const field = (key) => branches[0].grenadeStats.find((x) => x.field === key)?.candidate;
    const damage = field('damage'),
      time = field('cooldownSeconds');
    if (!Number.isFinite(damage) || damage <= 0) return null;
    const result = { grenade: display(damage) };
    if (Number.isFinite(time) && time >= 0) result.cooldown = display(time) + 's';
    return result;
  }

  return function review(serial) {
    const parsed = api.parse(serial);
    const model = api.evaluate(serial, { traceTiming: true });
    if (
      model.inventory.unresolved ||
      model.parts.some((x) => x.candidates.length !== 1) ||
      model.aspects.some((x) => x.unresolved.length)
    )
      return {};
    const fields = model.composition.unresolved
      ? { comp: composition(serial, model) }
      : {
          heavy: Number(parsed.text.split('|')[0].split(',')[2]) === 1 ? heavy(model) : null,
          relay: relay(model),
          rail: alternate(model),
        };
    const missing = Object.values(fields).find(x => x?.unsupported);
    if (missing) return missing;
    return Object.fromEntries(Object.entries(fields).filter(([, v]) => v !== null));
  };
}

module.exports = { unwrap, expression, createReviewer, display, scaledHit };
if (require.main === module) {
  if (!process.argv[2]) throw new Error('Pass a local runtime path and supply one serial per input line');
  const review = createReviewer(process.argv[2]);
  require('node:readline')
    .createInterface({ input: process.stdin })
    .on('line', (serial) => {
      try {
        const result = review(serial);
        console.log(JSON.stringify(result.unsupported ? result : { estimates: result }));
      } catch {
        console.log(JSON.stringify({ error: 'Unsupported input or incompatible runtime' }));
      }
    });
}
