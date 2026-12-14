const fs = require('node:fs');
const path = require('node:path');

function indexDropPools(root) {
  const index = new Map();
  for (const layer of [0, 4, 6]) {
    const file = path.join(root, 'progress-parser', 'output', 'json', `Nexus-Data-itempool${layer}.json`);
    if (!fs.existsSync(file)) continue;
    const { itempool } = JSON.parse(fs.readFileSync(file, 'utf8'));
    for (const record of itempool.records) for (const entry of record.entries || []) {
      for (const pool of Object.values(entry)) {
        if (!pool?.itempool || !Array.isArray(pool.items)) continue;
        for (const [position, member] of pool.items.entries()) {
          let item = member;
          while (item?.item && typeof item.item === 'object') item = item.item;
          if (!/^(inv|itempool)'[^']+'$/i.test(item?.handle || '')) continue;
          const handle = item.handle.toLowerCase();
          const rows = index.get(handle) || [];
          rows.push({ pool: pool.itempool, layer, position, member });
          index.set(handle, rows);
        }
      }
    }
  }
  return index;
}

function traceDropPoolParents(index, direct) {
  const seen = new Set();
  const pending = direct.map(row => row.pool.toLowerCase());
  const edges = [];
  for (let cursor = 0; cursor < pending.length; cursor++) {
    const child = pending[cursor];
    if (seen.has(child)) continue;
    seen.add(child);
    for (const row of index.get(`itempool'${child}'`) || []) {
      edges.push({ child, ...row });
      pending.push(row.pool.toLowerCase());
    }
  }
  return edges;
}

function explainPoolMember(row, identity) {
  const weight = row.member?.weight;
  const weightInput = weight?.attribute ? 'attribute' :
    weight?.constant != null ? 'constant' : weight ? 'expression' : 'omitted';
  const restrictions = [];
  for (let entry = row.member; entry; entry = entry.item) {
    for (const criterion of entry.criteria?.criteria?.name || []) {
      for (const [type, value] of Object.entries(criterion)) {
        const tags = (value.tags || []).flatMap(Object.keys);
        if (!tags.length) continue;
        const actual = identity[type]?.toLowerCase();
        restrictions.push({ type, tags, identityMatch: actual == null ? null :
          tags.some(tag => tag.toLowerCase() === actual) });
      }
    }
  }
  return { ...row, weightInput, restrictions };
}

module.exports = { indexDropPools, traceDropPoolParents, explainPoolMember };
