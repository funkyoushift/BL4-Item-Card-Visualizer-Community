'use strict';
// Offline risk indicator. Never reuse values or change the input to the evaluator.
const { createHash } = require('node:crypto');
const path = require('node:path');

// Reference arithmetic for caller-supplied synthetic definition IDs. Real process
// references cannot be reconstructed from a serial. Never use these words as a
// portable identity or reorder the caller's inputs.
function previewWords(host, composition, level, parts) {
  function mix(id) {
    if (typeof id !== 'bigint' || id < 0n || id > 0xffffffffffffffffn) throw new RangeError('Invalid ID');
    let x = Number((id >> 4n) & 0xffffffffn);
    x = Math.imul(x ^ (x >>> 16), 0x85ebca6b);
    x = Math.imul(x ^ (x >>> 13), 0xc2b2ae35);
    return (x ^ (x >>> 16)) >>> 0;
  }
  if (!Number.isInteger(level) || level < 0 || level > 0xffffffff) throw new RangeError('Invalid level');
  if (!Array.isArray(parts) || parts.some(id => id === 0n)) throw new RangeError('Require resolved parts');
  let bag = 0;
  for (const word of parts.map(mix).sort((a, b) => a - b)) {
    bag = (bag ^ (word + (bag << 6) + (bag >>> 2) + 0x9e3779b9)) >>> 0;
  }
  return [level, mix(host), mix(composition), bag];
}

function keyFor(m) {
  if (m.headerKind !== 1 || m.inventory?.unresolved || m.composition?.unresolved ||
      !Number.isInteger(m.level) || !m.parts?.length ||
      !m.inventory?.chain?.length || !Array.isArray(m.composition?.candidates)) return null;
  const host = m.inventory.chain.map(x => x.key);
  const composition = m.composition.candidates.map(x => x.key);
  if ([...host, ...composition].some(x => typeof x !== 'string' || !x)) return null;
  const parts = [];
  for (const p of m.parts) {
    if (p.candidates?.length !== 1) return null;
    const { layer, key } = p.candidates[0];
    if (!Number.isInteger(layer) || typeof key !== 'string' || !key) return null;
    // Preserve multiplicity. Scope comes from the resolved part definition.
    parts.push(JSON.stringify([layer, key.toLowerCase()]));
  }
  const identity = [host, composition, m.level, parts.sort()];
  return createHash('sha256').update(JSON.stringify(identity)).digest('hex');
}

// One instance per contiguous session. Unknowns cannot count toward isolation.
// Distinct intervening keys are capped, bounding both memory and per-row cost.
function history(limit = 12) {
  if (!Number.isSafeInteger(limit) || limit < 1) throw new RangeError('Invalid spacing');
  const recent = new Map();
  let index = 0;
  return key => {
    const row = index++;
    if (!key) return { row, status: 'unknown' };
    if (recent.has(key)) {
      const previous = recent.get(key);
      const distinct = recent.size - 1 - [...recent.keys()].indexOf(key);
      recent.delete(key);
      recent.set(key, row);
      return { row, status: 'check-order', previous, distinct };
    }
    recent.set(key, row);
    if (recent.size > limit) recent.delete(recent.keys().next().value);
    return { row, status: 'no-recent-match' };
  };
}

module.exports = { keyFor, history, previewWords };
if (require.main === module) {
  if (!process.argv[2]) throw new Error('Supply a local runtime directory');
  const api = require(path.resolve(process.argv[2], 'local.cjs'));
  const visit = history(process.argv[3] === undefined ? 12 : Number(process.argv[3]));
  require('node:readline').createInterface({ input: process.stdin }).on('line', serial => {
    let key = null;
    try { key = keyFor(api.evaluate(serial)); } catch { /* Keep unknown rows explicit. */ }
    console.log(JSON.stringify(visit(key)));
  });
}
