const { evaluateExpression } = require('./attribute-expression.cjs');

function makeBaseFormulaReader(datasets) {
  const attributes = new Map(), attributeParents = new Map(), tables = new Map();
  function insert(index, key, value) {
    const name = key.toLowerCase();
    const variants = index.get(name) || new Map();
    variants.set(JSON.stringify(value), value);
    index.set(name, variants);
  }
  function scan(node) {
    if (!node || typeof node !== 'object') return;
    if (typeof node.attribute === 'string' && (node.value?.structtype ||
        node.parent && (node.value?.expression || node.value?.attributeinit))) {
      const key = `attribute'${node.attribute}'`;
      insert(attributes, key, node.value);
      if (!node.value.structtype) insert(attributeParents, key, node.parent);
    }
    if (typeof node.gbx_ue_data_table === 'string' && Array.isArray(node.data)) {
      insert(tables, `gbx_ue_data_table'${node.gbx_ue_data_table}'`, { rows: node.data, rowStruct: node.row_struct });
    }
    for (const child of Object.values(node)) scan(child);
  }
  scan(datasets);
  function unique(index, key) {
    const matches = index.get(key?.toLowerCase());
    return matches?.size === 1 ? matches.values().next().value : null;
  }
  function effectiveResolver(reference, visiting = new Set()) {
    const value = unique(attributes, reference);
    if (!value || value.structtype) return value;
    const key = reference.toLowerCase();
    if (visiting.has(key) || visiting.size >= 32) return null;
    const parent = effectiveResolver(unique(attributeParents, reference), new Set(visiting).add(key));
    if (value.attributeinit && /\.(?:Gbx)?ConstantAttributeValueResolver'$/i.test(parent?.structtype || '') &&
        !parent.attributeinit && Object.keys(value).length === 1) {
      return { structtype: parent.structtype, attributeinit: value.attributeinit };
    }
    return value.expression && parent?.structtype?.endsWith(".GbxExpressionValueResolver'") ?
      { structtype: parent.structtype, expression: value.expression } : null;
  }
  const rowIndexes = new WeakMap();
  const cellCache = new Map();
  function lookupUncached(address) {
    if (!address.datatable || !address.rowname) return { status: 'incomplete address' };
    const variants = tables.get(address.datatable.toLowerCase());
    if (!variants) return { status: 'missing table' };
    if (variants.size !== 1) return { status: 'ambiguous table' };
    const { rows: table, rowStruct } = variants.values().next().value;
    let index = rowIndexes.get(table);
    if (!index) {
      index = new Map();
      for (const row of table) {
        const name = row.row_name?.toLowerCase();
        const matches = index.get(name) || [];
        matches.push(row);
        index.set(name, matches);
      }
      rowIndexes.set(table, index);
    }
    const rows = index.get(address.rowname.toLowerCase());
    if (!rows) return { status: 'missing row' };
    if (rows.length !== 1) return { status: 'ambiguous row' };
    const key = (address.columnname || 'none').toLowerCase();
    const normalize = field => {
      const name = field.toLowerCase().replace(/_\d+_[0-9a-f]{32}$/, '');
      return /\/Struct_SkillBalance\.Struct_SkillBalance'/i.test(rowStruct || '') ?
        name.replace(/\s+/g, '') : name;
    };
    const fields = Object.entries(rows[0].row_value || {});
    const exact = fields.filter(([field]) => field.toLowerCase() === key);
    const matches = exact.length ? exact : fields.filter(([field]) => normalize(field) === normalize(key));
    if (!matches.length) return { status: 'absent', rowStruct };
    if (matches.length !== 1) return { status: 'ambiguous column' };
    return { status: 'found', column: matches[0][0], value: matches[0][1] };
  }
  function lookupTable(address) {
    const key = JSON.stringify([address.datatable?.toLowerCase(), address.rowname?.toLowerCase(),
      (address.columnname || 'none').toLowerCase()]);
    if (!cellCache.has(key)) cellCache.set(key, lookupUncached(address));
    return cellCache.get(key);
  }
  function tableCell(address) {
    return lookupTable(address).value ?? null;
  }
  function tableValue(address) {
    return scalar(tableCell(address));
  }
  function scalar(raw) {
    return typeof raw === 'string' && raw.trim() && Number.isFinite(Number(raw)) ? Number(raw) : null;
  }
  const barrel = require('./installed-evidence/fmodel-gear-struct-defaults.json').records
    .find(record => record.struct === 'Struct_Weapon_Barrel_Init');
  function formulaCell(address) {
    const cell = lookupTable(address);
    if (cell.status !== 'absent' || !barrel ||
        cell.rowStruct?.toLowerCase() !== `asset'${barrel.package}.${barrel.struct}'`.toLowerCase())
      return scalar(cell.value);
    // An omitted field in a present row inherits its typed struct initializer.
    const clean = key => key?.toLowerCase().replace(/_\d+_[0-9a-f]{32}$/, '');
    if (clean(address.columnname) !== 'damage_scale') return null;
    const matches = barrel.fields.filter(field => clean(field.name) === clean(address.columnname) &&
      (!/_\d+_[0-9a-f]{32}$/i.test(address.columnname) ||
        field.name.toLowerCase() === address.columnname.toLowerCase()));
    return matches.length === 1 && matches[0].type === 'DoubleProperty' &&
      Number.isFinite(matches[0].default) ? matches[0].default : null;
  }
  function parameter(input, level, visiting, dependencies) {
    const address = input?.datatablevalue;
    if (address?.datatable && address.datatable.toLowerCase() !== "gbx_ue_data_table'none'") {
      if (!address.rowname && !address.columnname && !input.attribute) return scalar(input.constant);
      if (input.attribute) return null;
      return formulaCell(address);
    }
    if (input?.attribute?.toLowerCase() === "attribute'inventory_experience_level'") {
      return input.constant === undefined && Number.isFinite(level) ? level : null;
    }
    if (input?.attribute && input.constant === undefined) {
      const result = evaluate(input.attribute, level, visiting);
      Object.assign(dependencies, result.dependencies);
      dependencies[input.attribute.toLowerCase()] = result.candidate;
      return result.candidate;
    }
    return !input?.attribute ? scalar(input?.constant) : null;
  }

  function evaluate(reference, level, visiting = new Set(), resolveDependency, resolveCondition) {
    const key = reference.toLowerCase();
    if (visiting.has(key) || visiting.size >= 32) return { source: reference, candidate: null };
    const chain = new Set(visiting).add(key);
    const dependencies = Object.create(null);
    const resolver = effectiveResolver(reference);
    if (resolver?.structtype.endsWith(".GbxConditionalAttributeValueResolver'")) {
      const branches = resolver.conditionalvalues;
      if (!Array.isArray(branches) || !resolveCondition || !resolveDependency) {
        return { source: reference, candidate: null, reason: 'Conditional context is unavailable' };
      }
      // Ordered conditions must be known before a later match or the default can be selected.
      let selected = resolver.defaultvalue;
      for (const branch of branches) {
        const result = resolveCondition(branch.condition);
        if (typeof result !== 'boolean') {
          return { source: reference, candidate: null, reason: 'Conditional predicate is unresolved' };
        }
        if (result) {
          selected = branch.value;
          break;
        }
      }
      const candidate = selected?.attribute && Object.keys(selected).length === 1 ?
        resolveDependency(selected.attribute) : parameter(selected, level, chain, dependencies);
      return { source: reference, candidate: Number.isFinite(candidate) ? candidate : null,
        dependencies, resolver: 'GbxConditionalAttributeValueResolver' };
    }
    if (resolver?.structtype.endsWith(".GbxExpressionValueResolver'")) {
      const candidate = evaluateExpression(resolver.expression, dependency => {
        if (resolveDependency) return resolveDependency(dependency);
        const result = evaluate(dependency, level, chain);
        Object.assign(dependencies, result.dependencies);
        dependencies[dependency.toLowerCase()] = result.candidate;
        return result.candidate;
      }, tableValue);
      return { source: reference, candidate, dependencies, resolver: 'GbxExpressionValueResolver',
        reason: candidate === null ? 'Unsupported expression or unresolved dependency' : null };
    }
    if (resolver?.structtype.endsWith(".BalanceStateValueResolver'") &&
        resolver.valuetoresolve === 'ExperienceLevel' && Number.isFinite(level)) {
      return { source: reference, candidate: level };
    }
    if (/\.(?:Gbx)?ConstantAttributeValueResolver'$/i.test(resolver?.structtype || '')) {
      const init = resolver.attributeinit || {};
      if (Object.keys(init).every(key => ['constant', 'datatablevalue', 'postscale'].includes(key))) {
        const base = parameter(init, level, chain, dependencies);
        const scale = init.postscale === undefined ? 1 : scalar(init.postscale);
        return { source: reference, candidate: base === null || scale === null ? null : base * scale, dependencies };
      }
    }
    if (resolver?.structtype.endsWith(".GbxDataTableValueResolver'")) {
      return { source: reference, candidate: tableValue(resolver.datatablevalue || {}) };
    }
    if (!resolver?.structtype.endsWith(".BalanceFormulaValueResolver'")) return { source: reference, candidate: null };
    const slots = ['multiplier', 'level', 'power', 'scalar', 'offset'];
    if (Object.keys(resolver).some(key => !['structtype', ...slots].includes(key))) {
      return { source: reference, candidate: null };
    }
    const inputs = Object.fromEntries(slots.map(key => {
      const input = resolver[key];
      // A cooked balance exponent may be serialized as a bare decimal.
      if (key==='power' && (typeof input==='number' || typeof input==='string') &&
          /^-?[0-9]+(?:[.][0-9]+)?$/.test(String(input)) && Number.isFinite(Number(input))) return [key,Number(input)];
      if (input === undefined && key !== 'multiplier') return [key, key === 'offset' ? 0 : 1];
      const contextual = resolveDependency && input?.attribute &&
        (!input.datatablevalue?.datatable || input.datatablevalue.datatable.toLowerCase() === "gbx_ue_data_table'none'");
      return [key, contextual ? resolveDependency(input.attribute) : parameter(input, level, chain, dependencies)];
    }));
    const { multiplier, level: growth, power, scalar: scale, offset } = inputs;
    // Balance formula operands and their result use Unreal float precision.
    const f32 = Math.fround;
    const candidate = Object.values(inputs).includes(null) ? null :
      f32(f32(f32(f32(multiplier) * f32(f32(growth) ** f32(power))) * f32(scale)) + f32(offset));
    return { source: reference, inputs, dependencies, candidate: Number.isFinite(candidate) ? candidate : null };
  }
  function expressionFor(reference) {
    const resolver = effectiveResolver(reference);
    return resolver?.structtype.endsWith(".GbxExpressionValueResolver'") ? resolver.expression : null;
  }
  return Object.assign(evaluate, { tableValue, tableCell, lookupTable, expressionFor,
    resolverFor: effectiveResolver });
}
module.exports = { makeBaseFormulaReader };
