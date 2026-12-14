function makeInventoryResolver(groups) {
  const index = new Map();
  const compositions = new Map();
  const childSets = new Map();
  function add(target, key, definition, layer) {
    const candidates = target.get(key) || new Map();
    candidates.set(JSON.stringify(definition), { definition, layer });
    target.set(key, candidates);
  }
  for (const { records, layer } of groups) {
    for (const record of records) {
      for (const entry of record.entries || []) {
        for (const definition of Object.values(entry)) {
          if (typeof definition?.inv !== 'string' || definition.serialindex?._scope !== 'Root') continue;
          const key = `inv'${definition.inv.toLowerCase()}'`;
          add(index, key, definition, layer);
        }
        for (const [owner, definition] of Object.entries(entry)) {
          if (owner.startsWith('__')) continue;
          for (const deps of entry.__dep_entries || []) {
            // A dependency-only patch can set a child under a null owner.
            // Index the explicit child without replacing the root inventory.
            if (deps.__op === 'delete' || (!definition && deps.__op !== 'set')) continue;
            for (const part of Object.values(deps)) {
              if (typeof part?.inv_comp !== 'string') continue;
              add(definition ? compositions : childSets, `inv'${owner.toLowerCase()}.${part.inv_comp.toLowerCase()}'`, part, layer);
            }
          }
        }
      }
    }
  }
  // Partial updates cannot replace existing complete definitions.
  for (const [key, candidates] of childSets) {
    if (!compositions.has(key)) compositions.set(key, candidates);
  }
  function walk(reference, records, parentField) {
    const chain = [], seen = new Set();
    while (reference && reference !== "inv'none'") {
      if (seen.has(reference)) return { chain, unresolved: `Cycle: ${reference}` };
      seen.add(reference);
      const candidates = records.get(reference);
      if (candidates?.size !== 1) return { chain, unresolved: reference };
      const entry = candidates.values().next().value;
      chain.unshift(entry);
      reference = entry.definition[parentField]?.toLowerCase();
    }
    return { chain, unresolved: null };
  }
  return {
    inventory: key => walk(`inv'${key.toLowerCase()}'`, index, 'basetype'),
    composition: definition => walk(definition.basecomposition?.toLowerCase(), compositions, 'basecomposition'),
  };
}
module.exports = { makeInventoryResolver };
