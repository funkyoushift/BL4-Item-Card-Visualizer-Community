const { effectValue, evaluateScaleProduct, damageReductionFraction } = require('./modifier-evaluator.cjs');

// Project capacity using the builder's part-before-composition visitation.
// Keep the input order within each group and the original evidence indices.
function projectedCapacity(model, base, initializer, scales, bonuses) {
  const f = Math.fround;
  const formula = initializer?.baseFormula;
  if (initializer?.cookedValue == null &&
      formula?.source?.toLowerCase() === "attribute'player_shield_capacity_formula'") {
    const { multiplier, level, power, offset, scalar } = formula.inputs || {};
    if ([multiplier, level, power, offset, scalar].every(Number.isFinite)) {
      const raised = f(f(level) ** f(power));
      base = f(f(scalar) * f(f(multiplier) * f(f(offset) + raised)));
    }
  }
  const inherited = new Set(model.composition.parents.map(p => p.key.toLowerCase()));
  const first = model.parts[0];
  const hasComposition = model.composition.candidates.some(c =>
    c.scope === first?.scope && c.key.toLowerCase() === first.candidates[0]?.key.toLowerCase());
  const ordered = rows => {
    const parts = [], parents = [];
    for (const row of rows) {
      if (!inherited.has(row.part.toLowerCase())) parts.push(row);
      else if (hasComposition) parents.push(row);
    }
    return parts.concat(parents);
  };
  const product = evaluateScaleProduct(1, ordered(scales), { absentScale: 1, float32: true });
  if (product === null) return null;
  let up = 0, down = 0;
  for (const { delta } of ordered(bonuses)) {
    if (delta < 0) down = f(down - f(delta));
    else up = f(up + f(delta));
  }
  return f(f(f(f(1 + up) / f(1 + down)) * product) * f(base));
}

function checkScaling(item, bases) {
  return Object.entries(bases).map(([attribute, base]) => {
    const inputs = item.modifierInputs.filter(input => input.attribute === `attribute'${attribute}'`);
    const scales = inputs.filter(input => input.operation === 'ScaleMultiply');
    const deltas = inputs.filter(input => input.operation === null);
    const multiplier = evaluateScaleProduct(1, scales);
    const values = deltas.map(input => effectValue(input, 0));
    if (!Number.isFinite(base) || multiplier === null || values.includes(null) ||
        inputs.some(input => ![null, 'ScaleMultiply', 'OverrideBaseValue'].includes(input.operation))) {
      return { attribute, candidate: null };
    }
    const additive = values.reduce((total, value) => total + value, 1);
    return { attribute, base, multiplier, additive, candidate: base * multiplier * additive,
      missingCellsAssumedZero: deltas.filter(input => input.cookedValue === null).map(input => input.part) };
  });
}

function shieldProperties(model, tableValue, readEffective, operationEvidence = new Map(), project = false, overflow = false, largeEnergy = false) {
  if (!model.inventory.chain.some(entry => entry.key === 'Shield')) return [];
  const armorShield = model.inventory.chain.some(entry => entry.key.toLowerCase() === 'armor_shield');
  const energyShield = model.inventory.chain.some(entry => entry.key === 'energy_shield');
  const fields = [['shield_capacity', 'Capacity', '']];
  if (armorShield) fields.push(['shield_segments', 'Armor segments', ''],
    ['shield_armor_damage_reduction', 'Damage reduction', '%']);
  if (energyShield) fields.push(['shield_regen_rate', 'Recharge rate', '/s'],
    ['shield_regen_delay', 'Recharge delay', 's']);
  const complete = !model.inventory.unresolved && !model.composition.unresolved &&
    model.parts.every(part => part.candidates.length === 1) &&
    model.aspects.every(aspect => !aspect.unresolved.length);
  const properties = fields.map(([attribute, label, unit]) => {
    const inputs = model.modifierInputs.filter(input => input.attribute === `attribute'${attribute}'`);
    const initializers = inputs.filter(input => input.operation === 'OverrideBaseValue');
    const initializer = initializers.length === 1 ? initializers[0] : null;
    const formula = initializer?.baseFormula;
    let base = initializer?.cookedValue ?? formula?.candidate ?? null;
    // The shield capacity growth coefficient enters the native power calculation as a float.
    if (energyShield && attribute === 'shield_capacity' && initializer?.cookedValue == null &&
        formula?.source?.toLowerCase() === "attribute'player_shield_capacity_formula'") {
      const { multiplier, level: growth, power, scalar } = formula.inputs || {};
      if ([multiplier, growth, power, scalar].every(Number.isFinite)) {
        base = multiplier * Math.fround(growth) ** power * scalar;
      }
    }
    let candidate = null;
    if (complete && ((armorShield && ['shield_capacity', 'shield_armor_damage_reduction'].includes(attribute)) ||
        (energyShield && ['shield_capacity', 'shield_regen_rate', 'shield_regen_delay'].includes(attribute)))) {
      // A paired augment resolver already reads the combined column. Keep both
      // parts for inspection, but count the shared operand once per target.
      const paired = inputs.filter(input => {
        const tag = input.part.match(/^part_(.+)_secondary$/i)?.[1];
        if ((!energyShield && !(armorShield && attribute === "shield_capacity" && tag === "unv_capacity" && input.operation === "ScaleMultiply" && !overflow)) || !['unv_capacity', 'eng_recharge_rate', 'eng_recharge_delay'].includes(tag) ||
            input.sourceAttribute !== `attribute'shield_${tag}_value'` ||
            ![null, 'ScaleMultiply'].includes(input.operation)) return false;
        const peers = inputs.filter(other => other.operation === input.operation &&
          other.sourceAttribute === input.sourceAttribute);
        if (energyShield && project && (peers.length === 4 || (largeEnergy && tag === 'unv_capacity' && peers.length > 4)) && peers.filter(x => x.part === 'part_'+tag+'_primary').length === peers.length/2) return true;
        return peers.length === 2 && peers.some(other => other.part === `part_${tag}_primary`) &&
          model.aspects.filter(a => a.value.augment?.tag === tag).length === 2;
      });
      const active = inputs.filter(input => !paired.includes(input) &&
        !(overflow && attribute==='shield_capacity' && input.part==='part_unv_capacity_secondary' &&
          input.operation==='ScaleMultiply' && input.sourceAttribute==="attribute'shield_unv_capacity_value'") &&
        !(project && attribute === 'shield_regen_rate' && input.part === 'stat2_shield_regen_rate'));
      const scales = active.filter(input => input.operation === 'ScaleMultiply');
      const implicit = active.filter(input => input.operation === null);
      const contextualScales = scales.map(input => {
        if (!input.sourceAttribute || effectValue(input) !== null) return input;
        const value = readEffective?.(input.sourceAttribute);
        return Number.isFinite(value) ? { ...input, cookedValue: value } : input;
      });
      const scaled = evaluateScaleProduct(base, contextualScales, { absentScale: 1 });
      const deltas = implicit.map(input => input.sourceAttribute ?
        readEffective?.(input.sourceAttribute) ?? null : effectValue(input, 0));
      if (Number.isFinite(scaled) && deltas.every(Number.isFinite) &&
          active.length === initializers.length + scales.length + implicit.length) {
        const increase = deltas.filter(value => value > 0).reduce((sum, value) => sum + value, 0);
        const reduction = deltas.filter(value => value < 0).reduce((sum, value) => sum + value, 0);
        candidate = scaled * (1 + increase) / (1 - reduction);
        // Projected armor and energy capacity. Accumulate scale and signed bonuses separately, then apply base last.
        if (project && (armorShield || energyShield) && attribute === 'shield_capacity' && Number.isFinite(candidate)) {
          const bonuses = implicit.map(({ part }, i) => ({ part, delta: deltas[i] }));
          const projected = projectedCapacity(model, base, initializer, contextualScales, bonuses);
          if (Number.isFinite(projected) && projected > 0) candidate = projected;
        }
        if (attribute === 'shield_armor_damage_reduction') {
          const fraction = damageReductionFraction(candidate);
          candidate = fraction === null ? null : 100 * fraction;
        }
        if (Number.isFinite(candidate) && candidate >= 0) {
          for (const input of paired) operationEvidence.set(input, {
            value: readEffective(input.sourceAttribute), operation: 'Paired shield augment',
            detail: 'Included in the combined primary and secondary value, applied once.'
          });
          for (const [index, input] of implicit.entries()) {
            operationEvidence.set(input, { value: deltas[index], operation: 'Shield fractional modifier',
              detail: attribute === 'shield_armor_damage_reduction' ?
                'Applied to the raw mitigation scale before converting it to damage reduction.' :
                'Applied by the shield stacking calculation compared against native cards.' });
          }
        }
      }
    }
    if (complete && armorShield && inputs.length === 1 && Number.isFinite(base)) {
      if (attribute === 'shield_segments' && Number.isInteger(base)) candidate = base;
    }
    if (complete && armorShield && attribute === 'shield_segments' && initializers.length === 1 &&
        Number.isInteger(base) && inputs.every(input =>
          ['OverrideBaseValue', 'ScaleMultiply'].includes(input.operation))) {
      const scaled = evaluateScaleProduct(base, inputs.filter(input => input.operation === 'ScaleMultiply'));
      // Captured fractional values distinguish truncation from ceiling and nearest, but not the latter two.
      if (Number.isFinite(scaled) && Math.ceil(scaled) === Math.round(scaled)) candidate = Math.ceil(scaled);
    }
    if (complete && armorShield && attribute === 'shield_segments' && initializers.length > 1 &&
        initializers.length === inputs.length) {
      const values = new Set(initializers.map(input => effectValue(input)));
      const [segments] = values;
      if (values.size === 1 && Number.isInteger(segments) && segments > 0) candidate = segments;
      const manufacturer = model.inventory.chain.at(-1)?.key.toLowerCase();
      const bodyParts = new Set(model.naturalDrop?.ruleTrace.selectedParts.filter(part =>
        part.slots.includes('body') && !part.external && part.copies === 1).map(part => part.key.toLowerCase()));
      const body = initializers.filter(input => bodyParts.has(input.part.toLowerCase()));
      const defaultValue = initializers.filter(input => input.part.toLowerCase() === manufacturer);
      // An absent unique armor cell leaves the manufacturer's segment count intact.
      if(initializers.length===2 && defaultValue.length===1 && initializers.some(e=>e.tableCell==='absent' &&
        e.explicit?.columnname==='ArmorSegments' && /^gbx_ue_data_table'Unique_Shield_Armor_/i.test(e.explicit.datatable)) &&
        Number.isInteger(defaultValue[0].cookedValue) && defaultValue[0].cookedValue>0) candidate=defaultValue[0].cookedValue;
      if (initializers.length === 2 && body.length === 1 && defaultValue.length === 1) {
        const override = effectValue(body[0]);
        if (Number.isInteger(override) && override >= 0) {
          candidate = override;
          operationEvidence.set(body[0], { value: override, operation: 'Body override',
            detail: 'The selected armor body supplies the segment count in the native-compared path.' });
        }
      }
    }
    if (complete && armorShield && attribute === 'shield_segments') {
      const baseValues = new Set(initializers.map(input => effectValue(input)));
      const [agreedBase] = baseValues;
      const additions = inputs.filter(input => input.operation !== 'OverrideBaseValue');
      const pre = additions.find(input => input.operation === 'PreAdd');
      const post = additions.find(input => input.operation === 'PostAdd');
      if (baseValues.size === 1 && Number.isInteger(agreedBase) && additions.length === 2 &&
          pre?.part.toLowerCase() === 'part_ra_armor_segment_secondary' && pre.part === post?.part &&
          pre.sourceAttribute === "attribute'shield_ra_armor_segment_value'" && effectValue(post) === 1) {
        candidate = agreedBase + effectValue(post);
      }
    }
    const noComposition=model.composition.unresolved==='No encoded composition' && !model.inventory.unresolved &&
      model.parts.every(p=>p.candidates.length===1) && model.aspects.every(a=>!a.unresolved.length);
    if ((complete||noComposition) && armorShield && attribute==='shield_segments' && candidate==null) {
      const available=initializers.filter(e=>!(e.tableCell==='absent' && e.cookedValue==null && e.part.toLowerCase()==='part_unique_hydrowerks'));
      const body=available.filter(e=>/^part_body_/i.test(e.part));
      const source=body.at(-1) ?? available[0];
      const n=source?.cookedValue;
      const extra=inputs.filter(e=>e.operation!=='OverrideBaseValue');
      const post=extra.filter(e=>e.operation==='PostAdd' && e.cookedValue===1);
      const pre=extra.filter(e=>e.operation==='PreAdd' && e.sourceAttribute==="attribute'shield_ra_armor_segment_value'");
      const counts=list=>list.map(e=>e.part.toLowerCase()).sort().join(',');
      if (Number.isInteger(n) && n>=0 && (body.length || available.every(e=>e.cookedValue===n)) &&
          extra.every(e=>/^part_ra_armor_segment_(primary|secondary)$/i.test(e.part)) &&
          pre.length+post.length===extra.length && counts(pre)===counts(post)) {
        const primaryCount=post.filter(e=>/_primary$/i.test(e.part)).length;
        const paired=primaryCount>0 && primaryCount<post.length;
        const overflow=['primary','secondary'].some(slot=>model.parts.filter(p=>{
          const key=p.candidates[0].key.toLowerCase();
          return /^part_(eng|unv|ra)_/.test(key) && key.endsWith('_'+slot);
        }).length>128);
        const estimate=n+(paired?primaryCount*(overflow?1:2):post.length);
        if(noComposition||(!body.length&&available.length!==initializers.length)){
          if(!paired)return {label,value:null,display:'Unresolved',status:'unresolved',unresolved:['Paired segment evidence is missing']};
          return {label,value:null,display:'≈'+estimate,estimate,status:'unresolved',resolution:'estimated',assumption:'Uses the available armor base and paired segment counts. An absent override or missing composition may change the result.'};
        }
        if(paired) return {label,value:null,display:'≈'+estimate,estimate,status:'unresolved',resolution:'estimated',assumption:'Paired segments use the primary count twice unless either augment slot exceeds 128 entries. Mixed armor body priority may differ.'};
        return {label,value:null,display:'≈'+estimate,estimate,status:'unresolved',resolution:'estimated',assumption:'Uses the last armor body override and counts explicit segment bonuses. Mixed body priority remains uncertain.'};
      }
    }
    const valid = Number.isFinite(candidate) && candidate >= 0;
    return { label, value: valid ? candidate : null,
      display: valid ? (attribute === 'shield_regen_delay' ? candidate.toFixed(1) :
        armorShield && ['shield_capacity', 'shield_segments'].includes(attribute) && candidate === 0 ? '-' :
          Math.round(candidate).toLocaleString('en-US')) + unit : 'Unresolved',
      source: 'Installed balance calculation', status: valid ? 'calculated' : 'unresolved',
      unresolved: valid ? [] : ['Required shield balance inputs are unresolved'] };
  });
  const capacity = properties[0].value;
  if (!complete || !energyShield || !Number.isFinite(capacity)) return properties;
  const parts = new Set(model.parts.map(part => part.candidates[0].key.toLowerCase()));
  const percent = value => Math.round(value * 100) + '%';
  const lookup = (rowname, columnname) => tableValue({
    datatable: "gbx_ue_data_table'Shield_Augment_Energy'", rowname, columnname,
  });
  for (const [key, row] of [['siphon', 'Siphon'], ['amp', 'Amp']]) {
    const primary = parts.has(`part_eng_${key}_primary`);
    const secondary = parts.has(`part_eng_${key}_secondary`);
    if (!primary && !secondary) continue;
    const column = `augment_${primary && secondary ? 'both' : primary ? 'primary' : 'secondary'}`;
    const first = lookup(row, column);
    const second = lookup(row, column + '_2');
    if (![first, second].every(Number.isFinite)) continue;
    const display = row === 'Siphon' ?
      `${percent(first)} chance to grant ${Math.round(capacity * second).toLocaleString('en-US')} Overshield when dealing damage` :
      `When full, shots drain ${percent(second)} of the shield for +${percent(first)} gun damage`;
    properties.push({ label: row, display, source: `Shield_Augment_Energy / ${row} / ${column}`,
      status: 'calculated' });
  }
  return properties;
}

module.exports = { checkScaling, shieldProperties };
