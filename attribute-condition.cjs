const comparisons = {
  Equal: (actual, expected) => actual === expected,
  NotEqual: (actual, expected) => actual !== expected,
  GreaterThan: (actual, expected) => actual > expected,
  LessThan: (actual, expected) => actual < expected,
  LessOrEqual: (actual, expected) => actual <= expected,
};

function evaluateAttributeCondition(condition, resolveAttribute, evidence) {
  if (!condition || typeof condition.attributedef !== 'string') return null;
  const repkitHeal = /^attribute'repair_kit_health_over_time_value'$/i.test(condition.attributedef);
  const type = condition.comparetype ??
    (repkitHeal || /^attribute'uistat_cond_ted_\w+'$/i.test(condition.attributedef) ? 'Equal' : null);
  const compare = Object.hasOwn(comparisons, type) && comparisons[type];
  const elementalDps = /^attribute'weapon_ui_calc_elemental_dps_scalar(?:_mode02)?'$/i.test(condition.attributedef);
  const raw = condition.comparevalue ?? (repkitHeal || elementalDps ? 0 : null);
  if (!compare || !(typeof raw === 'number' || typeof raw === 'string' && raw.trim())) return null;
  const expected = Number(raw);
  const actual = resolveAttribute?.(condition.attributedef);
  if (evidence) Object.assign(evidence, { actual: actual ?? null, expected, comparator: type });
  return Number.isFinite(actual) && Number.isFinite(expected) ? compare(actual, expected) : null;
}

function evaluateInlineCondition(condition, resolveAttribute, readTable) {
  if (condition?.type !== 'ValueResolver' ||
      condition.inlinestruct?.structtype !== "Asset'/Script/GbxEngine.GbxExpressionValueResolver'") return null;
  const value = evaluateExpression(condition.inlinestruct.expression, resolveAttribute, readTable);
  return Number.isFinite(value) ? value !== 0 : null;
}

module.exports = { evaluateAttributeCondition, evaluateInlineCondition };
const { evaluateExpression } = require('./attribute-expression.cjs');

