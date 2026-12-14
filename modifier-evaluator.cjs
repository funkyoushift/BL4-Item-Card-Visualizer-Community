function effectValue(effect, absentValue) {
  const value = effect.cookedValue ?? effect.baseFormula?.candidate;
  if (Number.isFinite(value)) {
    if (effect.postScale === undefined || effect.cookedValue != null) return value;
    const scale = Number(effect.postScale);
    return String(effect.postScale ?? '').trim() && Number.isFinite(scale) ? value * scale : null;
  }
  return effect.tableCell === 'absent' && Number.isFinite(absentValue) ? absentValue : null;
}

function evaluateScaleProduct(base, effects, { absentScale, float32 = false } = {}) {
  if (!Number.isFinite(base)) return null;
  let result = float32 ? Math.fround(base) : base;
  for (const effect of effects) {
    if (effect.operation !== 'ScaleMultiply') return null;
    const value = effectValue(effect, absentScale);
    if (value === null) return null;
    result = float32 ? Math.fround(result * Math.fround(value)) : result * value;
  }
  return Number.isFinite(result) ? result : null;
}

function evaluateScaledDeltas(base, effects, options = {}) {
  const scales = [];
  let increase = 0, reduction = 0;
  for (const effect of effects) {
    if (effect.operation === 'ScaleMultiply') {
      scales.push(effect);
      continue;
    }
    if (effect.operation !== null && effect.operation !== 'ScaleAdd') return null;
    const delta = effectValue(effect, options.absentDelta);
    if (!Number.isFinite(delta)) return null;
    if (delta < 0) reduction -= delta;
    else increase += delta;
  }
  const scaled = evaluateScaleProduct(base, scales, options);
  if (scaled === null) return null;
  const value = scaled * (1 + increase) / (1 + reduction);
  const result = options.float32 ? Math.fround(value) : value;
  return Number.isFinite(result) ? result : null;
}

function damageReductionFraction(delta) {
  return Number.isFinite(delta) && delta <= 0 ? -delta / (1 - delta) : null;
}

module.exports = { effectValue, evaluateScaleProduct, evaluateScaledDeltas, damageReductionFraction };
