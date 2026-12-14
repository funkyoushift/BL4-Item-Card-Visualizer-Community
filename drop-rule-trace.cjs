function indexDropCandidates(groups) {
  const index = new Map();
  for (const { layer, records } of groups) {
    for (const record of records) for (const entry of record.entries || []) {
      for (const owner of Object.keys(entry)) {
        if (owner.startsWith('__')) continue;
        for (const row of entry.__dep_entries || []) for (const [id, part] of Object.entries(row)) {
          if (id.startsWith('__') || !part || part.inv_comp || typeof part !== 'object') continue;
          const key = owner.toLowerCase();
          const candidates = index.get(key) || [];
          candidates.push({ id, layer, operation: row.__op ?? entry.__op ?? null, part });
          index.set(key, candidates);
        }
      }
    }
  }
  return index;
}

function traceDropRules(inventory, composition, selectedComposition, index, selected, rootScope, rootIds, readStageGate) {
  const slots = new Map();
  const tagRules = [];
  const definitions = [...inventory.chain, ...composition.chain, { definition: selectedComposition }];
  const baseTags = [...new Set(definitions.flatMap(({ definition }) =>
    [...(definition?.basetags || []), ...(definition?.addtags || [])].flatMap(Object.keys))
    .map(tag => tag.toLowerCase()))].sort();
  for (const { definition, layer } of definitions) {
    if (!definition) continue;
    const source = definition.inv_comp ?? definition.inv;
    for (const id of definition.parttypes || []) {
      const key = id.toLowerCase();
      if (!slots.has(key)) slots.set(key, { id, rules: [] });
    }
    for (const rule of Object.values(definition.parttypeselectionrules?.pairs || {})) {
      if (!rule.key || !rule.value) continue;
      const key = rule.key.toLowerCase();
      const slot = slots.get(key) || { id: rule.key, rules: [] };
      slot.rules.push({ source, layer: layer ?? null, ...rule.value });
      slots.set(key, slot);
    }
    for (const rule of definition.parttagselectionrules || []) {
      tagRules.push({ source, layer: layer ?? null, ...rule });
    }
  }
  const sourceCandidates = inventory.chain.flatMap(({ definition }) => {
    const source = definition.inv.toLowerCase();
    return (index.get(source) || []).flatMap(({ id, layer, operation, part }) => {
      const matchedSlots = [...slots.keys()].filter(slot => Object.hasOwn(part, slot));
      if (!matchedSlots.length) return [];
      return [{
        id, source, layer, operation, slots: matchedSlots, serialIndex: part.serialindex ?? null,
        dependencies: part.dependencytags ?? [], exclusions: part.exclusiontags ?? [],
        addedTags: part.addtags ?? [], baseTags: part.basetags ?? [],
        weight: part.weight ?? null, minGameStage: part.mingamestage ?? null,
      }];
    });
  });
  const inheritedScopes = new Set([rootScope, ...inventory.chain.map(({ definition }) =>
    rootIds.get(definition.inv.toLowerCase())).filter(Boolean)]);
  const selections = new Map();
  for (const { key, definition, scope } of selected) {
    if (definition.inv_comp) continue;
    const id = `${scope}:${definition.serialindex.index}`;
    const row = selections.get(id) || {
      id, key, scope, slots: [...slots.keys()].filter(slot => Object.hasOwn(definition, slot)), copies: 0,
      external: !inheritedScopes.has(scope),
    };
    row.copies++;
    selections.set(id, row);
  }
  const selectedParts = [...selections.values()];
  const explicitChecks = [...slots.values()].flatMap(slot => slot.rules.length === 1 ?
    checkExplicitRule(slot, selectedParts) : []);
  const countingInputs = [...slots.values()].map(slot => {
    const candidates = sourceCandidates.filter(candidate => candidate.slots.includes(slot.id.toLowerCase()));
    const [rule] = slot.rules;
    const allowlist = slot.rules.length === 1 && Array.isArray(rule.parts) ?
      rule.parts.map(part => part.part?.toLowerCase()).filter(Boolean) : null;
    const applicable = allowlist ? candidates.filter(candidate => allowlist.includes(candidate.id.toLowerCase())) :
      candidates;
    const stageGateAttributes = [...new Set(applicable.map(candidate => candidate.minGameStage?.attribute)
      .filter(Boolean))].sort();
    const stageThresholds = stageGateAttributes.map(attribute => ({
      attribute, minimumGameStage: readStageGate?.(attribute) ?? null,
    }));
    const thresholds = new Map(stageThresholds.map(row => [row.attribute, row.minimumGameStage]));
    const allowlistEntries = slot.rules.length === 1 ? rule.parts ?? [] : [];
    const ignored = new Set(allowlistEntries.filter(part => [true, 'true'].includes(part.bignoremingamestage))
      .map(part => part.part?.toLowerCase()));
    return {
      slot: slot.id,
      rawCandidateRows: candidates.length,
      applicableCandidateRows: applicable.length,
      explicitAllowlist: allowlist,
      explicitMin: slot.rules.length === 1 ? rule.partcount?.min ?? null : null,
      explicitMax: slot.rules.length === 1 ? rule.partcount?.max ?? null : null,
      rowsWithStageGate: applicable.filter(candidate => candidate.minGameStage != null).length,
      stageGateAttributes,
      stageThresholds,
      candidateStages: applicable.map(candidate => ({
        id: candidate.id,
        minimumGameStage: candidate.minGameStage == null || ignored.has(candidate.id.toLowerCase()) ? 0 :
          thresholds.get(candidate.minGameStage.attribute) ?? null,
      })),
      dependencyTags: [...new Set(applicable.flatMap(candidate =>
        candidate.dependencies.flatMap(Object.keys)))].sort(),
      exclusionTags: [...new Set(applicable.flatMap(candidate =>
        candidate.exclusions.flatMap(Object.keys)))].sort(),
      duplicateCandidateIds: applicable.length - new Set(applicable.map(candidate => candidate.id.toLowerCase())).size,
    };
  });
  return { slots: [...slots.values()], tagRules, sourceCandidates, selectedParts, explicitChecks,
    baseTags, countingInputs, externalSelections: selectedParts.filter(part => part.external) };
}

function checkExplicitRule(slot, selected) {
  const [rule] = slot.rules;
  const parts = selected.filter(part => part.slots.includes(slot.id.toLowerCase()));
  const copies = parts.reduce((sum, part) => sum + part.copies, 0);
  const checks = [];
  const allowed = rule.parts?.map(part => part.part?.toLowerCase()).filter(Boolean);
  if (allowed?.length) {
    const outside = parts.filter(part => !allowed.includes(part.key.toLowerCase())).map(part => part.id);
    checks.push({ kind: 'listed-parts', outside });
  }
  for (const bound of ['min', 'max']) {
    if (!/^\d+$/.test(rule.partcount?.[bound] ?? '')) continue;
    const limit = Number(rule.partcount[bound]);
    checks.push({ kind: bound, limit, copies, matches: bound === 'min' ? copies >= limit : copies <= limit });
  }
  return checks.map(check => ({ slot: slot.id, source: rule.source, ...check }));
}

function filterDropCandidatesByStage(slot, gameStage) {
  if (!Number.isSafeInteger(gameStage) || gameStage < 0) throw new Error('Expected an explicit nonnegative game stage');
  const eligible = [], gated = [], unresolved = [];
  for (const candidate of slot.candidateStages) {
    const threshold = candidate.minimumGameStage;
    const target = !Number.isFinite(threshold) ? unresolved : threshold <= gameStage ? eligible : gated;
    target.push(candidate.id);
  }
  return { eligible, gated, unresolved };
}

module.exports = { indexDropCandidates, traceDropRules, filterDropCandidatesByStage };
