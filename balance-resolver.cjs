// Resolve fields with independently confirmed mappings. Other fields stay unknown.
function makeBalanceResolver(cooked) {
  const rows = new Map();
  function visit(node) {
    if (!node || typeof node !== 'object') return;
    if (typeof node.row_name === 'string' && node.row_value) {
      const candidates = rows.get(node.row_name) || [];
      candidates.push(node.row_value);
      rows.set(node.row_name, candidates);
    }
    for (const child of Object.values(node)) visit(child);
  }
  visit(cooked);

  function read(row, field) {
    const values = new Set((rows.get(row) || [])
      .filter(record => Object.hasOwn(record, field))
      .map(record => Number(record[field])));
    const [value] = values;
    return values.size === 1 && Number.isFinite(value) ? value : null;
  }

  return function resolve(parts) {
    const selected = new Set(parts.flatMap(part =>
      part.candidates.length === 1 ? [part.candidates[0].key] : []));
    const properties = [];
    function add(label, row, field, format = String) {
      const value = read(row, field);
      if (value !== null) properties.push({ label, value, display: format(value), source: `${row}.${field}` });
    }
    const percent = number => new Intl.NumberFormat('en', { style: 'percent' }).format(number);
    if (selected.has('part_body_energy_watts4dinner')) {
      add('Overshield booster chance', 'BOR_Watts4Dinner', 'value_2', percent);
      add('Shock damage bonus', 'BOR_Watts4Dinner', 'value_1', percent);
    }
    if (selected.has('part_07_damage_amp_03_penetrator')) {
      add('Damage taken increase', 'DamageAmp_Penetrator', 'customvalue2', percent);
      add('Damage amp duration', 'DamageAmp_Penetrator', 'customvalue1', number => `${number}s`);
    }
    if (selected.has('part_barrel_01_bod')) {
      add('Projectiles per shot', 'DAD_Bod', 'projectilespershot_value');
    }
    return properties;
  };
}
module.exports = { makeBalanceResolver };
