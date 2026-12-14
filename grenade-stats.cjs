const { records: structDefaults } = require('./installed-evidence/fmodel-gear-struct-defaults.json');

const grenadeBase = structDefaults.find(record => record.struct === 'Struct_BaseGrenade_Init');
const grenadeDefaults = Object.fromEntries((grenadeBase?.fields || []).map(field => [
  field.name.replace(/_\d+_[A-F0-9]{32}$/i, '').toLowerCase(),
  field.default,
]));

const fields = {
  cooldownSeconds: 'gadget_cooldown',
  damage: 'grenade_gadget_damage',
  radiusCm: 'grenade_gadget_radius',
  charges: 'grenade_gadget_max_number_of_charges',
};
const statRows = {
  cryoEfficiency: ['elemental_power', 'CryoImpact', 1],
  damage: ['damage', 'Damage', 1],
  cooldownSeconds: ['cooldown', 'Cooldown', -1],
  radiusCm: ['splash_radius', 'Radius', 1],
};
function grenadeStatDelta(aspects, tag, step, statScale, direction) {
  const points = aspects.flatMap(({ value }) => value.statmodifiers || [])
    .filter(modifier => modifier.stattagname?.toLowerCase() === tag)
    .map(({ modifiervalue: raw }) => raw && Object.keys(raw).length === 1 &&
      typeof raw.constant === 'string' && raw.constant.trim() ? Number(raw.constant) : NaN);
  return points.length && [step, statScale, ...points].every(Number.isFinite) ?
    direction * points.reduce((sum, point) => sum + point, 0) * step * statScale : null;
}
function resolveField(model, field, attribute, readFormula, initialDelta = 0) {
  const { modifierInputs, statScale, aspects, grenadeStatStep } = model;
  const inputs = modifierInputs.filter(input => input.attribute?.toLowerCase() === `attribute'${attribute}'`);
  const bases = [];
  const assumptions = [];
  let scale = 1, radiusPenalty = 0;
  let delta = initialDelta;
  let preAdd = 0;
  let postAdd = 0;
  const unresolved = [];
  const [tag, row, direction] = statRows[field] || [];
  for (const aspect of aspects) {
    for (const modifier of aspect.value.statmodifiers || []) {
      if (modifier.stattagname?.toLowerCase() !== tag) continue;
      const raw = modifier.modifiervalue;
      const points = Number(raw?.constant);
      const step = grenadeStatStep?.[row];
      if (!raw || Object.keys(raw).length !== 1 || !Number.isFinite(points) ||
          !Number.isFinite(step) || !Number.isFinite(statScale)) {
        unresolved.push(`Unresolved stat points for ${aspect.part}`);
        continue;
      }
      assumptions.push(`Scale ${aspect.part} points by cooked stat step and rarity`);
      delta += direction * points * step * statScale;
    }
  }
  // Cooldown points scale the independently modified duration. Saturation
  // removes the base contribution even when the base overrides disagree.
  const cooldown = field === 'cooldownSeconds';
  const pointFactor = cooldown ? Math.max(0, 1 + delta) : 1;
  if (cooldown) delta = 0;
  for (const input of inputs) {
    if (input.reasons.includes('Template row precedence requires runtime verification')) {
      assumptions.push(`Use template row for ${input.part}`);
    }
    const column = input.proposed?.columnname?.replace(/_\d+_[A-F0-9]{32}$/i, '').toLowerCase();
    const isManufacturerCell = input.tableCell === 'absent' &&
      input.proposed?.datatable?.toLowerCase() === "gbx_ue_data_table'grenademod_manufacturer_init'";
    const cooldownCell = isManufacturerCell && field === 'cooldownSeconds' && column === 'cooldown' &&
      input.operation === 'OverrideBaseValue' && readFormula?.lookupTable?.(input.proposed);
    const supportedDefault = (cooldownCell?.status === 'absent' && grenadeBase &&
      cooldownCell.rowStruct?.toLowerCase() === `asset'${grenadeBase.package}.${grenadeBase.struct}'`.toLowerCase()) ||
      (field === 'charges' && column === 'charges_value' && input.operation === 'OverrideBaseValue') ||
      (field === 'radiusCm' && column === 'radius' && input.operation === 'PreAdd');
    const defaultValue = isManufacturerCell && supportedDefault ? grenadeDefaults[column] : undefined;
    const value = defaultValue ?? input.cookedValue ?? input.baseFormula?.candidate;
    if (Number.isFinite(defaultValue)) assumptions.push(`Apply serialized ${grenadeBase.struct} ${column} default for ${input.part}`);
    if (input.operation === 'ScaleMultiply' && input.tableCell === 'absent') {
      assumptions.push(`Absent scale is neutral for ${input.part}`);
    } else if (cooldown && pointFactor === 0 && input.operation === 'ScaleMultiply') {
      // No multiplier can restore the zeroed duration. PostAdd still applies.
      assumptions.push('Cooldown point factor is zero before post-additions');
    } else if (!Number.isFinite(value)) {
      const address = input.proposed;
      unresolved.push(address ?
        `Unresolved ${address.datatable} / ${address.rowname} / ${address.columnname || 'none'}` :
        `Unresolved modifier from ${input.part}`);
    } else if (input.operation === 'OverrideBaseValue') {
      bases.push(value);
    } else if (input.operation === 'ScaleMultiply') {
      scale *= value;
    } else if (input.operation === 'PreAdd') {
      preAdd += value;
    } else if (input.operation === 'PostAdd') {
      postAdd += value;
    } else if (input.operation === null && field === 'radiusCm' && value < 0) {
      radiusPenalty -= value;
      assumptions.push('Negative radius scale uses a reciprocal penalty');
    } else if (input.operation === null) {
      assumptions.push(`Default operation adds a scale delta for ${input.part}`);
      delta += value;
    } else {
      unresolved.push(`Unsupported ${input.operation} operation from ${input.part}`);
    }
  }
  if (field === 'radiusCm' && !bases.length && inputs.some(input =>
    input.operation === 'PreAdd') && Number.isFinite(preAdd) && !unresolved.length) {
    bases.push(0);
    assumptions.push('Manufacturer radius is added to a zero base');
  }
  // Repeated equal charge overrides set one base. Keep every additive source.
  if (field === 'charges' && bases.length > 1 && scale === 1 && delta === 0 && bases.every(v => v === bases[0])) {
    assumptions.push('Repeated charge overrides agree on the base');
    bases.length = 1;
  }
  if (cooldown && bases.length > 1 && (pointFactor === 0 || bases.every(v => v === bases[0]))) {
    assumptions.push('Cooldown base selection does not affect the result');
    bases.length = 1;
  }
  if (bases.length !== 1) unresolved.push(bases.length ? 'Multiple base values' : 'Base value unavailable');
  const result = unresolved.length ? null : (bases[0] + preAdd) * scale * (1 + delta) / (1 + radiusPenalty) * pointFactor + postAdd;
  const candidate = Number.isFinite(result) ? result : null;
  const displayed = candidate === null ? null : Math.round(field === 'cooldownSeconds' ? Math.fround(candidate) : candidate);
  return { field, candidate, displayed, assumptions, unresolved };
}


// Frozen native controls across ordinary and unique Borg grenades show a
// unit damage step. Chance still uses the shared table in both contexts.
function grenadeStep(model, readFormula, rowname) {
  if (rowname === 'StatusDamage' &&
      model.inventory.chain.some(a => a.key.toLowerCase() === 'borg_grenade_gadget')) return 1;
  return readFormula.tableValue({
    datatable: "gbx_ue_data_table'GrenadeMod_Stats'", rowname, columnname: 'default',
  });
}
function resolveGrenadeStats(model, readFormula) {
  if (!model.grenadeStatStep) return [];
  const incomplete = model.inventory.unresolved || model.composition.unresolved ||
    model.parts.some(part => part.candidates.length !== 1) ||
    model.aspects.some(aspect => aspect.unresolved.length);
  const stats = Object.entries(fields).map(([field, attribute]) => incomplete ?
    { field, candidate: null, displayed: null, assumptions: [], unresolved: ['Item inheritance or parts are unresolved'] } :
    resolveField(model, field, attribute, readFormula));
  // Display projection only. Retain every source for descriptions and diagnostics.
  const cd = stats.find(s=>s.field==='cooldownSeconds');
  const rival = /^part_(02_divider_(02_seeker|04_repeater)_borg|06_lingering_05_alchemic|07_damage_amp_02_suppressor)$/i;
  if (cd.candidate>0 && model.parts.some(p=>p.candidates[0]?.key.toLowerCase()==="part_borg") && model.parts.some(p=>rival.test(p.candidates[0]?.key))) {
    const kept=model.modifierInputs.filter(e=>!(e.part?.toLowerCase()==='part_07_damage_amp_03_penetrator' &&
      e.attribute?.toLowerCase()==="attribute'gadget_cooldown'" && e.operation==='ScaleMultiply'));
    if (kept.length<model.modifierInputs.length) {
      const trial=resolveField({...model,modifierInputs:kept},'cooldownSeconds',fields.cooldownSeconds,readFormula).candidate;
      if(trial>0 && Math.round(trial)!==cd.displayed) cd.estimate=trial;
    }
  }
  if (!incomplete && cd.candidate===null && cd.unresolved.length===1 && cd.unresolved[0]==='Multiple base values') {
    const base=e=>e.operation==='OverrideBaseValue' && e.attribute?.toLowerCase()==="attribute'gadget_cooldown'";
    const last=model.modifierInputs.findLastIndex(base);
    const kept=model.modifierInputs.filter((e,i)=>!base(e)||i===last);
    const projected=resolveField({...model,modifierInputs:kept},'cooldownSeconds',fields.cooldownSeconds,readFormula).candidate;
    if(projected>0)cd.estimate=projected;
  }
  const charges = stats.find(s => s.field === 'charges');
  if (!incomplete && charges.candidate === null) {
    const inputs = model.modifierInputs.filter(e => e.attribute?.toLowerCase() === "attribute'grenade_gadget_max_number_of_charges'");
    const base = inputs.filter(e => e.operation === 'OverrideBaseValue').at(-1);
    if (base && base.part !== 'part_payload_Axe') {
      const kept = inputs.filter(e => e.operation === 'OverrideBaseValue' ? e === base :
        !(e.operation === 'PostAdd' && e.cookedValue == null && !e.sourceAttribute &&
          ['part_Ordinance','part_PredatorDrone'].includes(e.part)));
      const n = resolveField({...model, modifierInputs:kept}, 'charges', fields.charges, readFormula).candidate;
      if (n > 0) charges.estimate = n;
    }
  }
  const stacked = model.modifierInputs.filter(e=>!(e.part?.toLowerCase()==='part_06_lingering_05_alchemic' &&
    e.attribute?.toLowerCase()==="attribute'grenade_gadget_damage'" && e.operation==='ScaleMultiply' &&
    e.explicit?.rowname?.toLowerCase()==='mirv' && e.proposed?.rowname?.toLowerCase()==='lingering_alchemic'));
  // Isolated Alchemic copies stack. Only project suppression with a competing augment.
  const firstAlchemic=model.parts.findIndex(p=>p.candidates[0]?.key.toLowerCase()==='part_06_lingering_05_alchemic');
  const competing=model.parts.filter(p=>/^part_0[1-7]_[a-z_]+_\d{2}_/i.test(p.candidates[0]?.key) &&
    !/^part_(06_lingering_05_alchemic|05_singularity_04_repulsor)$/i.test(p.candidates[0].key));
  const copies=model.modifierInputs.length-stacked.length;
  const mixedPayload=new Set(model.parts.map(p=>p.candidates[0]?.key).filter(k=>/^part_payload_/i.test(k))).size>1;
  const competition=new Set(competing.map(p=>p.candidates[0].key.toLowerCase()));
  const mixedRivals=mixedPayload && competition.size+(copies?1:0)>1;
  const projectAlchemic = !incomplete && copies>0 && (mixedRivals || (mixedPayload && copies>1) || (copies>1 && competing.length) ||
      (competing.length && model.parts.indexOf(competing[0])<firstAlchemic &&
       new Set(competing.map(p=>p.candidates[0].key.toLowerCase())).size>=2));
  if(projectAlchemic) {
    const projected=resolveField({...model,modifierInputs:stacked},'damage',fields.damage,readFormula).candidate;
    if (projected>0) stats.find(s=>s.field==='damage').estimate=projected;
  }
  const hit=stats.find(s=>s.field==='damage');
  const mixedMicro=mixedPayload && competing.some(p=>p.candidates[0].key.toLowerCase()==='part_01_mirv_03_micro_mirv');
  if(!incomplete && mixedRivals && !mixedMicro && competition.has('part_03_spring_03_compound')){
    const kept=(projectAlchemic?stacked:model.modifierInputs).filter(e=>!(e.part==='part_03_spring_03_compound' &&
      e.operation==='ScaleMultiply' && e.attribute?.toLowerCase()==="attribute'grenade_gadget_damage'"));
    const n=resolveField({...model,modifierInputs:kept},'damage',fields.damage,readFormula).candidate;
    if(n>0 && Number.isFinite(n) && n!==hit.candidate)Object.assign(hit,{estimate:n,estimateReason:'Assumes competing numbered augments suppress Compound and Alchemic damage scaling. Mixed payload selection may differ.'});
  }
  if(!incomplete && (mixedMicro || mixedRivals && competition.has('part_07_damage_amp_03_penetrator')) && cd.candidate==null){
    const key="attribute'gadget_cooldown'";
    const base=model.modifierInputs.findLastIndex(e=>e.attribute?.toLowerCase()===key && e.operation==='OverrideBaseValue');
    const kept=model.modifierInputs.filter((e,i)=>{
      if(e.attribute?.toLowerCase()!==key)return true;
      if(e.operation==='OverrideBaseValue')return i===base;
      if(e.operation!=='ScaleMultiply')return true;
      if(e.part==='part_07_damage_amp_03_penetrator')return false;
      return !(e.part==='part_01_mirv_03_micro_mirv' && e.tableCell==='missing row' && e.proposed?.rowname==='None' &&
        e.proposed?.datatable==="gbx_ue_data_table'GrenadeMod_Augment_Init'" && e.proposed.columnname?.startsWith('Cooldown_Scale_'));
    });
    const n=resolveField({...model,modifierInputs:kept},'cooldownSeconds',fields.cooldownSeconds,readFormula).candidate;
    if(n>0 && Number.isFinite(n))Object.assign(cd,{estimate:n,estimateReason:!mixedMicro?'Uses the last cooldown base without Penetrator scaling when numbered augments compete.':'Uses the last cooldown base with a neutral missing Micro MIRV scale. Competing augments may suppress Penetrator.'});
  }
  if(!incomplete && (!mixedPayload||mixedMicro) && hit.candidate==null && !hit.estimate) {
    const source=(projectAlchemic?stacked:model.modifierInputs).filter(e=>!(mixedMicro &&
      e.part==='part_03_spring_03_compound' && e.operation==='ScaleMultiply' && e.attribute?.toLowerCase()==="attribute'grenade_gadget_damage'"));
    const kept=source.filter(e=>!(e.part==='part_01_mirv_03_micro_mirv' && e.operation==='ScaleMultiply' &&
      e.attribute?.toLowerCase()==="attribute'grenade_gadget_damage'" && e.tableCell==='missing row' &&
      e.proposed?.datatable==="gbx_ue_data_table'GrenadeMod_Augment_Init'" && e.proposed.rowname==='None' &&
      e.proposed.columnname?.startsWith('Damage_Scale_') && e.cookedValue==null));
    if(kept.length<source.length) {
      const n=resolveField({...model,modifierInputs:kept},'damage',fields.damage,readFormula).candidate;
      if(n>0 && Number.isFinite(n)) Object.assign(hit,{estimate:n,estimateReason:mixedMicro?'Assumes the missing Micro MIRV scale is neutral and competing augments suppress Compound and Alchemic damage penalties.':'Assumes a Micro MIRV multiplier with no selected table row is neutral. Competing augments may also suppress the Alchemic penalty.'});
    }
  }
  const elements = model.parts.flatMap(part => part.candidates.length === 1 ?
    [part.candidates[0].key.match(/^part_(corrosive|fire|radiation|shock|cryo)$/i)?.[1]].filter(Boolean) : []);
  if (!elements.length) return stats;
  const element = elements.length === 1 ? elements[0].toLowerCase() : null;
  if (element === 'cryo') {
    // The grenade Cryo banner binds charge, independently of DoT damage and chance.
    const field = 'cryoEfficiency';
    const result = incomplete ?
      { field, candidate: null, assumptions: [], unresolved: ['Unresolved Cryo composition'] } :
      resolveField(model, field, 'grenade_damage_modifier_base_status_effect_charge');
    stats.push({ ...result, element, displayed: result.candidate === null ? null :
      Math.round(Math.fround(result.candidate * 100)) });
    return stats;
  }
  const damage = stats.find(stat => stat.field === 'damage').candidate;
  const interval = readFormula("attribute'Att_PlayerShared_DoTInterval'", model.level).candidate;
  const hasStatusPoints = model.aspects.some(({ value }) => (value.statmodifiers || [])
    .some(mod => /elemental|status/i.test(mod.stattagname || '')));
  for (const [field, property] of [['elementalDamagePerSecond', 'dps'], ['elementalChancePercent', 'chance']]) {
    const suffix = property === 'dps' ? 'damage' : 'chance';

    const cell = element && readFormula.tableCell({
      datatable: "gbx_ue_data_table'Status_Application_Defaults'", rowname: element, columnname: property,
    });
    const scalar = typeof cell?.value === 'string' && cell.value.trim() ? Number(cell.value) : null;
    const step = hasStatusPoints && grenadeStep(model, readFormula,
      property === 'chance' ? 'StatusChance' : 'StatusDamage');
    const delta = !hasStatusPoints ? 0 :
      !model.aspects.some(({value}) => value.statmodifiers?.some(mod =>
        /elemental|status/i.test(mod.stattagname) && mod.stattagname.toLowerCase() !== 'elemental_power')) ?
        grenadeStatDelta(model.aspects, 'elemental_power', step, model.statScale, 1) : null;
    // Direct scale deltas and elemental stat points share one additive factor.
    const scale = resolveField(model,field,`grenade_damage_modifier_base_status_effect_${suffix}`,undefined,property === 'chance' ? delta : 0).candidate;
    const supported = !incomplete && Number.isFinite(delta) && element &&
      Number.isFinite(scale) && Number.isFinite(scalar);
    const candidate = supported ? property === 'chance' ? 100 * scale * scalar :
      Number.isFinite(damage) && interval > 0 ? damage * scale * scalar * (1 + delta) / interval : null : null;
    const hit=stats.find(s=>s.field==='damage').estimate;
    const estimate=supported && property==='dps' && hit>0 && interval>0 ? hit*scale*scalar*(1+delta)/interval : null;
    stats.push({ field, ...(estimate>0 && Number.isFinite(estimate)?{estimate,estimateReason:stats.find(s=>s.field==='damage').estimateReason}:{}), candidate, displayed: Number.isFinite(candidate) ? Math.round(candidate) : null,
      element, assumptions: [], unresolved: Number.isFinite(candidate) ? [] : ['Elemental status inputs are unresolved'] });
  }
  return stats;
}

function grenadeProperties(stats) {
  const labels = { cryoEfficiency: 'Cryo efficiency', damage: 'Grenade damage', cooldownSeconds: 'Cooldown', radiusCm: 'Radius', charges: 'Charges',
    elementalDamagePerSecond: 'Elemental damage', elementalChancePercent: 'Elemental chance' };
  const units = { cryoEfficiency: '% Cryo Efficiency', cooldownSeconds: 's', radiusCm: ' cm', elementalDamagePerSecond: ' DMG/s', elementalChancePercent: '%' };
  return stats.map(({ field, candidate, displayed, assumptions, unresolved, element, estimate, estimateReason }) => ({
    label: field === 'elementalDamagePerSecond' && element ?
      `${element[0].toUpperCase()}${element.slice(1)} damage` : labels[field],
    value: candidate,
    display: displayed === null ? 'Unresolved' :
      (Number.isInteger(displayed) && !Number.isSafeInteger(displayed) ? BigInt(displayed) : displayed).toLocaleString('en-US') + (units[field] || ''),
    source: 'Installed balance calculation',
    status: displayed === null ? 'unresolved' : 'calculated',
    assumptions,
    ...(estimate>0?{estimate,display:'≈'+Math.round(estimate).toLocaleString('en-US')+(units[field]||''),
      value:null,status:'unresolved',resolution:'estimated',assumption:estimateReason || (field==='cooldownSeconds'?candidate!=null?'Assumes a competing augment suppresses Penetrator cooldown scaling. Native selection can vary.':'Uses the last cooldown override with all supported modifiers. Mixed base priority remains uncertain.':field==='charges'?'Uses the last charge override and retains each bonus. Assumes missing payload additions are inactive.':'Assumes competing augments suppress the Alchemic damage penalty. Native selection can vary between evaluations.')}:{}),
    unresolved,
  }));
}

module.exports = { resolveGrenadeStats, grenadeProperties, grenadeStatDelta, grenadeStep };
