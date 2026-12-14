'use strict';
const {history} = require('../../review-history.cjs');
// Input is one ordered stream. Missing provenance starts a new window.
function audit(rows) {
  let session, previous, visit, visible;
  return rows.map(({sessionId, index, key, constructed, shown}) => {
    if (!visit || session !== sessionId || index !== previous + 1) {
      visit = history(12);
      visible = new Set();
    }
    session = sessionId;
    previous = index;
    if (!key || constructed !== true || session == null || !Number.isSafeInteger(index)) {
      visit = null;
      return {index, status:'unknown'};
    }
    const recent = visit(key);
    const spaced = visible.size >= 12 && !visible.has(key);
    visible.delete(key);
    if (shown === true) visible.add(key);
    if (visible.size > 12) visible.delete(visible.values().next().value);
    return {index, status:recent.status === 'check-order' ? 'risk' :
      spaced && shown === true ? 'spaced' : 'unverified'};
  });
}
module.exports = {audit};
