const priorities = { Default: 0, Low: 1, Medium: 2, High: 3, Ultra: 4, Legendary: 5 };

function compareBehaviorInputs(winners, fields) {
  const groups = Object.fromEntries(fields.map(field => [field, new Set()]));
  for (const { value: { behavior } } of winners) {
    for (const field of fields) groups[field].add(JSON.stringify(behavior[field] ?? null));
  }
  return Object.fromEntries(fields.map(field => [field, groups[field].size]));
}

function selectFiringBehaviors(aspects, modeBit, accepts) {
  const candidates = aspects.filter(({ value }) =>
    (value.usemodebitmask === undefined || (Number(value.usemodebitmask) & modeBit) !== 0) &&
    ![true, 'true'].includes(value.bremovefromusemodes) && accepts(value));
  const priority = ({ value }) => priorities[value.selectionpriority ?? 'Default'];
  if (candidates.some(candidate => !Number.isFinite(priority(candidate)))) {
    return { status: 'unknown priority', candidates, winners: [] };
  }
  const highest = Math.max(...candidates.map(priority));
  const winners = [...new Map(candidates.filter(candidate => priority(candidate) === highest)
    .map(candidate => [JSON.stringify([candidate.value.usemodetag, candidate.value.behavior]), candidate])).values()];
  return { status: winners.length === 1 ? 'selected' : winners.length ? 'tied priority' : 'no behavior', candidates, winners };
}

module.exports = { selectFiringBehaviors, compareBehaviorInputs };
