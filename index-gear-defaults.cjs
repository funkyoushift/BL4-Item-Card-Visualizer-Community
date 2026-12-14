const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');

const root = process.argv[2];
if (!root) throw new Error('Supply the FModel Gear export directory');
const records = [];
const parseErrors = [];
const files = fs.readdirSync(root, { recursive: true, withFileTypes: true })
  .filter(entry => entry.isFile() && entry.name.endsWith('.json'))
  .map(entry => path.join(entry.parentPath, entry.name)).sort();
for (const file of files) {
  const relativePath = path.relative(root, file).split(path.sep).join('/');
  let source;
  let objects;
  try {
    source = fs.readFileSync(file);
    objects = JSON.parse(source.toString('utf8').replace(/^\uFEFF/, ''));
  } catch (error) {
    parseErrors.push({ path: relativePath, error: 'Unreadable or incomplete JSON' });
    continue;
  }
  if (!Array.isArray(objects)) continue;
  for (const object of objects) {
    if (object.Type !== 'UserDefinedStruct' || !object.DefaultProperties) continue;
    const fields = (object.ChildProperties || []).map(({ Name, Type, ElementSize }) => ({
      name: Name,
      type: Type,
      elementSize: ElementSize,
      ...(Object.hasOwn(object.DefaultProperties, Name) ? { default: object.DefaultProperties[Name] } : {}),
    }));
    records.push({
      path: relativePath,
      package: object.Package,
      struct: object.Name,
      guid: object.Properties?.Guid,
      sha256: crypto.createHash('sha256').update(source).digest('hex'),
      fields,
    });
  }
}
console.log(JSON.stringify({ scannedFiles: files.length, parseErrors, records }, null, 2));
