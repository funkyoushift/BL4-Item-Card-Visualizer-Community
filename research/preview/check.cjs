'use strict';
const assert = require('node:assert/strict');
const {audit} = require('./audit.cjs');
const {history} = require('../../review-history.cjs');
const gap = Array.from({length:12}, (_, i) => String(i));
function test(keys, edit = () => {}) {
  const rows = keys.map((key,index) => ({key,index,sessionId:1,shown:true,constructed:true}));
  edit(rows);
  return audit(rows).at(-1).status;
}
assert.equal(test(['a',...gap,'a']), 'spaced');
assert.equal(test(['a',...gap.slice(1),'a']), 'risk');
assert.equal(test(['a',...gap,'a'], r=>r[4].shown=false), 'unverified');
assert.equal(test(['a',...gap,'a'], r=>r[4].constructed=false), 'unverified');
assert.equal(test(['a',...gap,'a'], r=>r.at(-1).sessionId=2), 'unverified');
assert.equal(test(['a',...Array(12).fill('b'),'a']), 'risk');
for (let n=0;n<=12;n++) {
  const v=history(10);
  v('prime');
  gap.slice(0,n).forEach(v);
  assert.equal(v('prime').status,n<10?'check-order':'no-recent-match');
}
const v=history(10);
['prime',...gap.slice(0,8),'prime',...gap.slice(8,11)].forEach(v);
assert.equal(v('prime').status,'check-order');
console.log('Preview checks passed');
