const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');

function fingerprintBalance(root) {
  const names = fs.readdirSync(root).filter(name => /^Nexus-Data-.*\.json$/.test(name));
  for (const layer of [0, 4, 6]) {
    for (const table of ['progress_graph', 'skilltrees_data', 'uitooltipdata', 'itempool']) {
      const name = `progress-parser/output/json/Nexus-Data-${table}${layer}.json`;
      if (fs.existsSync(path.join(root, name))) names.push(name);
    }
  }
  const schema = 'fmodel-gear-struct-defaults.json';
  const files = [...names, schema].sort().map(name => {
    const bytes = fs.readFileSync(path.join(name === schema ? path.join(__dirname, 'installed-evidence') : root, name));
    return { name, bytes: bytes.length, sha256: crypto.createHash('sha256').update(bytes).digest('hex') };
  });
  return { files, cookedFingerprint: crypto.createHash('sha256').update(JSON.stringify(files)).digest('hex'),
    effectiveHotfixIdentity: null };
}

module.exports = { fingerprintBalance };
