function makeAspectResolver(tables) {
  const templates = new Map();
  function visit(node) {
    if (!node || typeof node !== 'object') return;
    if (typeof node.inv_aspect === 'string') {
      const key = `inv_aspect'${node.inv_aspect.toLowerCase()}'`;
      const candidates = templates.get(key) || new Map();
      candidates.set(JSON.stringify(node), node);
      templates.set(key, candidates);
    }
    for (const child of Object.values(node)) visit(child);
  }
  visit(tables);

  function merge(base, override) {
    if (!override || typeof override !== 'object' || Array.isArray(override)) return override;
    const result = { ...base };
    for (const [key, value] of Object.entries(override)) {
      if (key !== 'parent') result[key] = merge(base?.[key], value);
    }
    return result;
  }

  function expand(aspect, seen = new Set()) {
    const parent = aspect.parent?.toLowerCase();
    if (!parent || parent === "inv_aspect'none'") return { value: merge({}, aspect), unresolved: [] };
    if (seen.has(parent)) return { value: merge({}, aspect), unresolved: [`Cycle: ${parent}`] };
    const candidates = templates.get(parent);
    if (candidates?.size !== 1) return { value: merge({}, aspect), unresolved: [parent] };
    const inherited = expand(candidates.values().next().value, new Set([...seen, parent]));
    return { value: merge(inherited.value, aspect), unresolved: inherited.unresolved };
  }

  return definitions => definitions.flatMap(definition => (definition.aspects || []).map(aspect => {
    const result = expand(aspect);
    return { part: definition[Object.keys(definition)[0]], ...result };
  }));
}
module.exports = { makeAspectResolver };
