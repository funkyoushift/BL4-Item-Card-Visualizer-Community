const { findPartSelectionOrder } = require('./ordered-part-validation.cjs');

// Slots must have disjoint part IDs. Candidates carry normalized, verified rules.
// Each branch chooses a multiplicity for a part, so selection order adds no rolls.
function countPartCombinations(slots, {
  baseTags = [], requiredTags = [], tagLimits = [], stateLimit = 250000, selectedParts = null,
  ordered = false, conditionalSlotMinimums = [],
} = {}) {
  const selected = new Map();
  for (const id of selectedParts || []) selected.set(id, (selected.get(id) || 0) + 1);
  const ids = new Set();
  const relevant = new Set(requiredTags);
  const slotConditions = new Map();
  for (const { slot, tag, min } of conditionalSlotMinimums) {
    if (!ordered || !slots.some(group => group.id === slot) || typeof tag !== 'string' ||
        !Number.isSafeInteger(min) || min < 0) throw new Error('Invalid conditional slot minimum');
    relevant.add(tag);
    const conditions = slotConditions.get(slot) ?? [];
    conditions.push({ tag, min });
    slotConditions.set(slot, conditions);
  }
  for (const slot of slots) {
    if (!Number.isSafeInteger(slot.min) || !Number.isSafeInteger(slot.max) || slot.min < 0 || slot.max < slot.min) {
      throw new Error('Invalid slot limits');
    }
    for (const part of slot.parts) {
      if (ids.has(part.id)) throw new Error('Part IDs must be unique across slots');
      ids.add(part.id);
      if (part.maxCopies != null && (!Number.isSafeInteger(part.maxCopies) || part.maxCopies < 0)) {
        throw new Error('Invalid part multiplicity');
      }
      for (const tag of [...part.requires || [], ...part.excludes || []]) relevant.add(tag);
    }
  }
  const bits = new Map([...relevant].map((tag, index) => [tag, 1n << BigInt(index)]));
  for (const { tags, min = 0, max = Infinity } of tagLimits) {
    if (!tags?.length || !Number.isSafeInteger(min) || min < 0 ||
        max !== Infinity && !Number.isSafeInteger(max) || max < min) {
      throw new Error('Invalid tag count limits');
    }
  }
  const mask = tags => (tags || []).reduce((value, tag) => value | (bits.get(tag) || 0n), 0n);
  const groups = slots.map(slot => ({ ...slot, parts: slot.parts.map(part => ({
    maxCopies: part.maxCopies ?? 1, provided: mask(part.tags),
    required: mask(part.requires), excluded: mask(part.excludes),
    countedBy: tagLimits.map(rule => rule.tags.every(tag => part.tags?.includes(tag))),
  })) }));
  const futureTags = Array(groups.length + 1).fill(mask(requiredTags));
  for (let group = groups.length - 1; group >= 0; group--) {
    const conditionTags = (slotConditions.get(groups[group].id) ?? []).map(condition => condition.tag);
    futureTags[group] = groups[group].parts.reduce((needed, part) =>
      needed | part.required | part.excluded, futureTags[group + 1] | mask(conditionTags));
  }
  const effectiveMinimum = (slot, have) => (slotConditions.get(slot.id) ?? [])
    .reduce((min, rule) => (have & bits.get(rule.tag)) !== 0n ? Math.max(min, rule.min) : min, slot.min);
  const violations = [];
  if (selectedParts !== null) {
    for (const id of selected.keys()) {
      if (!ids.has(id)) violations.push({ rule: 'unknown-part', id });
    }
    for (const [index, slot] of slots.entries()) {
      const copies = slot.parts.reduce((sum, part) => sum + (selected.get(part.id) || 0), 0);
      if (copies < slot.min || copies > slot.max) {
        violations.push({ rule: 'slot-count', slot: slot.id ?? index, copies, min: slot.min, max: slot.max });
      }
      const previous = mask(baseTags) | mask(slots.slice(0, index).flatMap(group =>
        group.parts.filter(part => selected.has(part.id)).flatMap(part => part.tags ?? [])));
      const required = effectiveMinimum(slot, previous);
      if (copies >= slot.min && copies < required) {
        violations.push({ rule: 'conditional-slot-minimum', slot: slot.id, copies, min: required });
      }
    }
    const active = slots.flatMap(slot => slot.parts).filter(part => selected.has(part.id));
    const tags = new Set([...baseTags, ...active.flatMap(part => part.tags || [])]);
    for (const tag of requiredTags) {
      if (!tags.has(tag)) violations.push({ rule: 'required-tag', tag });
    }
    for (const part of active) {
      const copies = selected.get(part.id);
      if (copies > (part.maxCopies ?? 1)) violations.push({ rule: 'part-count', id: part.id, copies });
      for (const tag of ordered ? [] : part.requires || []) {
        if (!tags.has(tag)) violations.push({ rule: 'required-tag', id: part.id, tag });
      }
      for (const tag of ordered ? [] : part.excludes || []) {
        if (tags.has(tag)) violations.push({ rule: 'excluded-tag', id: part.id, tag });
      }
    }
    for (const { tags: required, min = 0, max = Infinity } of tagLimits) {
      const copies = active.reduce((sum, part) => required.every(tag => part.tags?.includes(tag)) ?
        sum + selected.get(part.id) : sum, 0);
      if (copies < min || copies > max) violations.push({ rule: 'tag-count', tags: required, copies });
    }
    if (ordered && !violations.length) {
      const witness = findPartSelectionOrder(slots.map(slot => slot.parts.flatMap(part =>
        Array(selected.get(part.id) || 0).fill(part))), { baseTags, stateLimit });
      if (witness.possible !== true) violations.push({ rule: witness.possible === null ?
        'selection-order-unverified' : 'selection-order' });
    }
  }
  const memo = new Map();
  let visitedStates = 0;
  let limited = false;
  function count(group, index, used, have, need, banned, counts) {
    if (limited || (have & banned) || (need & banned)) return 0n;
    need &= ~have;
    if (group === groups.length) {
      return need === 0n && counts.every((value, i) => value >= (tagLimits[i].min ?? 0)) ? 1n : 0n;
    }
    const { min, max, parts } = groups[group];
    if (index === parts.length) return used < min ? 0n : count(group + 1, 0, 0, have, need, banned, counts);
    const key = [group, index, used, have, need, banned, ...counts].join(',');
    if (memo.has(key)) return memo.get(key);
    if (++visitedStates > stateLimit) {
      limited = true;
      return 0n;
    }
    const part = parts[index];
    let total = count(group, index + 1, used, have, need, banned, counts);
    for (let copies = 1; copies <= Math.min(max - used, part.maxCopies) && !limited; copies++) {
      const nextCounts = counts.map((value, i) => value + (part.countedBy[i] ? copies : 0));
      if (nextCounts.some((value, i) => value > (tagLimits[i].max ?? Infinity))) break;
      total += count(group, index + 1, used + copies, have | part.provided,
        need | part.required, banned | part.excluded, nextCounts);
    }
    memo.set(key, total);
    return total;
  }
  function countOrdered(group, have, counts) {
    if (limited) return 0n;
    if (group === groups.length) {
      return (mask(requiredTags) & ~have) === 0n &&
        counts.every((value, i) => value >= (tagLimits[i].min ?? 0)) ? 1n : 0n;
    }
    // Earlier tags can affect this suffix only through remaining compatibility checks.
    have &= futureTags[group];
    const key = [group, have, ...counts].join(',');
    if (memo.has(key)) return memo.get(key);
    const { max, parts } = groups[group];
    const min = effectiveMinimum(groups[group], have);
    const selection = [];
    function visit(index, used, tags, totals) {
      if (limited || ++visitedStates > stateLimit) {
        limited = true;
        return 0n;
      }
      if (index === parts.length) {
        if (used < min) return 0n;
        const visibleTags = [...bits].filter(([, bit]) => (have & bit) !== 0n).map(([tag]) => tag);
        const witness = findPartSelectionOrder([selection], { baseTags: visibleTags,
          stateLimit: stateLimit - visitedStates });
        visitedStates += witness.states;
        if (witness.possible === null) limited = true;
        return witness.possible === true ? countOrdered(group + 1, tags, totals) : 0n;
      }
      const part = parts[index];
      let total = visit(index + 1, used, tags, totals);
      for (let copies = 1; copies <= Math.min(max - used, part.maxCopies) && !limited; copies++) {
        const next = totals.map((value, i) => value + (part.countedBy[i] ? copies : 0));
        if (next.some((value, i) => value > (tagLimits[i].max ?? Infinity))) break;
        selection.push(slots[group].parts[index]);
        total += visit(index + 1, used + copies, tags | part.provided, next);
      }
      selection.length = used;
      return total;
    }
    const total = visit(0, 0, have, counts);
    memo.set(key, total);
    return total;
  }
  const countResult = ordered ? countOrdered(0, mask(baseTags), tagLimits.map(() => 0)) :
    count(0, 0, 0, mask(baseTags), mask(requiredTags), 0n, tagLimits.map(() => 0));
  return {
    count: limited ? null : countResult.toString(),
    visitedStates,
    selectedLegal: selectedParts === null || violations.some(v => v.rule === 'selection-order-unverified') ?
      null : violations.length === 0,
    violations,
    reason: limited ? 'Counting state limit exceeded' : null,
  };
}

module.exports = { countPartCombinations };
