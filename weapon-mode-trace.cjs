const { evaluateScaleProduct } = require('./modifier-evaluator.cjs');

function traceAlternateMode(aspects, modifierInputs, level, readFormula, primary) {
  const behaviors = new Map();
  for (const { part, value, unresolved } of aspects) {
    if (unresolved.length || !(Number(value.usemodebitmask) & 2) ||
        !/^underbarrel/i.test(value.usemodetag || '') || !value.behavior?.damage) continue;
    const key = JSON.stringify([part, value.usemodetag, value.behavior]);
    const existing = behaviors.get(key);
    if (existing) existing.occurrences++;
    else behaviors.set(key, { part, tag: value.usemodetag, behavior: value.behavior, occurrences: 1 });
  }
  if (!behaviors.size) return null;
  if (behaviors.size !== 1) return { status: 'ambiguous behaviors',
    options: [...behaviors.values()].map(({ part, tag, occurrences }) => ({ part, tag, occurrences })) };
  const { part, tag, behavior, occurrences } = behaviors.values().next().value;
  const projectileOperand = behavior.projectilespershot;
  const projectileModifiers = modifierInputs.filter(effect =>
    effect.attribute?.toLowerCase() === "attribute'weapon_projectile_per_shot'" &&
    (effect.useModeMask === undefined || (effect.useModeMask & 2) !== 0));
  const projectileBase = projectileOperand?.datatablevalue ? readFormula.tableValue(projectileOperand.datatablevalue) :
    typeof projectileOperand?.constant === 'string' && projectileOperand.constant.trim() ?
      Number(projectileOperand.constant) : null;
  const projectileAdds = projectileModifiers.every(effect => effect.operation === 'PreAdd' &&
    Number.isInteger(effect.cookedValue)) ?
    projectileModifiers.reduce((sum,effect) => sum + effect.cookedValue, 0) : null;
  const projectileCount = Number.isInteger(projectileBase) && projectileBase > 0 &&
    projectileAdds !== null && projectileBase + projectileAdds > 0 ? projectileBase + projectileAdds : null;
  const address = behavior.damage.datatablevalue;
  const source = behavior.damage.attribute;
  const base = source ? readFormula(source, level).candidate : address ? readFormula.tableValue(address) : null;
  const modifiers = modifierInputs.filter(effect => effect.attribute?.toLowerCase() === "attribute'weapon_damage'" &&
    (effect.useModeMask === undefined || (effect.useModeMask & 2) !== 0));
  const sharedEffectCandidate = evaluateScaleProduct(base, modifiers, { absentScale: 1 });
  const points = aspects.filter(({ value }) => value.usemodebitmask === undefined || Number(value.usemodebitmask) & 2)
    .flatMap(({ value }) => (value.statmodifiers || [])
      .filter(modifier => modifier.stattagname?.toLowerCase() === 'damage')
      .map(modifier => ({ modifier, scoped: value.usemodebitmask !== undefined })))
    .map(({ modifier: { modifiervalue: value }, scoped }) => {
      if (value?.attribute || value?.datatablevalue?.datatable &&
          value.datatablevalue.datatable.toLowerCase() !== "gbx_ue_data_table'none'") return { scoped, points: NaN };
      return { scoped, points: typeof value?.constant === 'string' && value.constant.trim() ?
        Number(value.constant) : NaN };
    });
  const { damageStep, damageManuScale, rarityScale } = primary?.inputs || {};
  // Missing scale operands cannot establish a zero bonus. No scale is
  // required if neither group supplies damage points.
  const missingScales = points.length ? Object.entries({damageStep, damageManuScale, rarityScale})
    .filter(([, value]) => !Number.isFinite(value)).map(([key]) => key) : [];
  const step = !points.length ? 0 : missingScales.length ? NaN : damageStep * damageManuScale * rarityScale;
  const sharedPoints = points.reduce((sum, point) => sum + (point.scoped ? 0 : point.points), 0);
  const scopedPoints = points.reduce((sum, point) => sum + (point.scoped ? point.points : 0), 0);
  const withPointsCandidate = [sharedEffectCandidate, step, sharedPoints, scopedPoints].every(Number.isFinite) ?
    sharedEffectCandidate * (1 + sharedPoints * step) * (1 + scopedPoints * step) : null;
  return { status: 'diagnostic', part, tag, occurrences, base, source: source || address || null,
    sharedEffectCandidate, withPointsCandidate, missingScales, points: points.map(point => point.points),
    pointGroups: { shared: sharedPoints, scoped: scopedPoints }, projectileCount, projectileBase,
    modeOnlyCandidate: evaluateScaleProduct(base, modifiers.filter(effect => effect.useModeMask === 2), { absentScale: 1 }),
    modifiers: modifiers.map(({ part, useModeMask, operation, cookedValue, tableCell }) =>
      ({ part, useModeMask, operation, cookedValue, tableCell })) };
}

module.exports = { traceAlternateMode };
