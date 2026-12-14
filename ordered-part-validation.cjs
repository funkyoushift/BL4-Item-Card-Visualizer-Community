// Slots arrive in canonical order. Search only the order within each slot.
function findPartSelectionOrder(slots, { baseTags = [], stateLimit = 100000 } = {}) {
  const tags = new Set(baseTags);
  const order = [];
  let states = 0;
  for (const parts of slots) {
    const remaining = [...parts];
    const failed = new Set();
    // For a fixed multiset, the tag set follows from which copies remain.
    function visit() {
      if (!remaining.some(Boolean)) return true;
      const key = remaining.map(part => part ? '1' : '0').join('');
      if (failed.has(key)) return false;
      if (++states > stateLimit) return null;
      for (const [index, part] of remaining.entries()) {
        if (!part || part.excludes?.some(tag => tags.has(tag))) continue;
        const contributed = new Set(part.tags || []);
        if (part.requires?.some(tag => !tags.has(tag) && !contributed.has(tag))) continue;
        const added = [...contributed].filter(tag => !tags.has(tag));
        for (const tag of added) tags.add(tag);
        remaining[index] = null;
        order.push(part.id);
        const result = visit();
        if (result !== false) return result;
        order.pop();
        remaining[index] = part;
        for (const tag of added) tags.delete(tag);
      }
      failed.add(key);
      return false;
    }
    const result = visit();
    if (result !== true) return { order: null, possible: result, states };
  }
  return { order, possible: true, states };
}

module.exports = { findPartSelectionOrder };
