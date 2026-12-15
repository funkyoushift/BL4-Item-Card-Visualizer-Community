'use strict';

// Opt-in diagnostics. These helpers never receive a serial or cache a card.
// A source is a candidate for comparison, never proof of a copied value.
const nonEmpty = value => typeof value === 'string' && value.trim().length > 0;
const validIndex = value => Number.isSafeInteger(value) && value >= 0;

function traceSources(rows) {
  const resident = new Map();
  let session, previous;
  return rows.map(row => {
    const {sessionId, index, key, constructed} = row ?? {};
    if ((!nonEmpty(sessionId) && !validIndex(sessionId)) || !validIndex(index) ||
        !nonEmpty(key) || constructed !== true) {
      resident.clear();
      previous = undefined;
      return {status: 'unknown', sourceIndex: null};
    }
    if (sessionId !== session || previous === undefined || index !== previous + 1) {
      resident.clear();
    }
    session = sessionId;
    previous = index;

    // Refresh recency on a revisit without replacing the original source index.
    const sourceIndex = resident.get(key);
    resident.delete(key);
    resident.set(key, sourceIndex ?? index);
    if (resident.size > 10) resident.delete(resident.keys().next().value);
    return sourceIndex === undefined
      ? {status: 'no-known-source', sourceIndex: null}
      : {status: 'possible-reuse', sourceIndex};
  });
}

// Input rows must already be in resolved group insertion order, before sorting.
// Steam 26007962 short-group path. Leave long groups and mixed visibility open.
function reviewFlavor(group) {
  const rows = group?.rows;
  if (group?.type !== 'classmod' || group.resolved !== true ||
      !Array.isArray(rows) || rows.length < 2 || rows.length > 8) return null;
  const entries = [];
  for (const row of rows) {
    if (row?.visibility !== 'visible' || row.condition || row.textState !== 'resolved' ||
        !nonEmpty(row.template) || /[{}]/.test(row.template) ||
        row.template !== row.display || !Number.isFinite(row.priority)) return null;
    const priority = Math.fround(row.priority);
    if (!Number.isFinite(priority)) return null;
    entries.push({priority, index: entries.length});
  }

  // Move the first strict maximum to the end of each remaining prefix.
  // A stable sort, a lexical tiebreak or retaining the first input can disagree.
  for (let last = entries.length - 1; last > 0; --last) {
    let max = 0;
    for (let j = 1; j <= last; ++j) {
      if (entries[j].priority > entries[max].priority) max = j;
    }
    [entries[max], entries[last]] = [entries[last], entries[max]];
  }
  if (entries[0].priority !== entries[1].priority) return null;
  return {index: entries[0].index, status: 'estimated'};
}

module.exports = {traceSources, reviewFlavor};
