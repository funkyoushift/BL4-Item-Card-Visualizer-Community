// A bounded subset of the installed expression language. No JS evaluation.
function evaluateExpression(expression, readAttribute, readTable, single = false) {
  const formula = typeof expression === 'string' ? expression : expression?.formula;
  if (typeof formula !== 'string' || formula.length > 1024) return null;
  const variables = new Map(Object.values(expression.variables?.variablevalues?.pairs || expression.variablevalues?.pairs || {})
    .map(pair => [pair.key.toLowerCase(), pair.value?.value]));
  const tokens = formula.match(/\s+|\d+(?:\.\d*)?(?:[eE][+-]?\d+)?|\.\d+|[a-z_][a-z_0-9]*|&&|\|\||==|!=|<=|>=|[!<>()+*/-]|./gi)
    ?.filter(token => !/^\s+$/.test(token)) || [];
  if (tokens.length > 160 || tokens.some(token =>
    !/^(?:[a-z_]\w*|(?:\d|\.\d)[\d.e+-]*|&&|\|\||==|!=|<=|>=|[!<>()+*/-])$/i.test(token))) return null;
  let cursor = 0;
  let invalid = false;
  function primary() {
    const token = tokens[cursor++];
    if (token === '+' || token === '-') return (token === '-' ? -1 : 1) * primary();
    if (token === '!') {
      const value = primary();
      return Number.isFinite(value) ? Number(value === 0) : NaN;
    }
    if (token === '(') {
      const value = booleanOr();
      if (tokens[cursor++] !== ')') invalid = true;
      return value;
    }
    if (/^(?:\d|\.\d)/.test(token || '')) return Number(token);
    if (token?.toLowerCase() === 'attr' && tokens[cursor] === '(') {
      cursor++;
      const name = tokens[cursor++];
      if (!/^[a-z_]\w*$/i.test(name || '') || tokens[cursor++] !== ')') {
        invalid = true;
        return NaN;
      }
      return readAttribute(`attribute'${name}'`) ?? NaN;
    }
    const binding = variables.get(token?.toLowerCase());
    if (binding?.type === 'Int' && /^-?\d+$/.test(String(binding.value)) &&
        ['string', 'number'].includes(typeof binding.value) && Number.isSafeInteger(Number(binding.value))) {
      return Number(binding.value);
    }
    if (binding?.type === 'Attribute') return readAttribute(binding.value) ?? NaN;
    if (binding?.type === 'DataTable') return readTable(binding.value) ?? NaN;
    invalid = true;
    return NaN;
  }
  function product() {
    let value = single ? Math.fround(primary()) : primary();
    while (tokens[cursor] === '*' || tokens[cursor] === '/') {
      const op = tokens[cursor++];
      const next = single ? Math.fround(primary()) : primary();
      value = op === '*' ? value * next : value / next;
      if (single) value = Math.fround(value);
    }
    return value;
  }
  function sum() {
    let value = product();
    while (tokens[cursor] === '+' || tokens[cursor] === '-') {
      const op = tokens[cursor++];
      const next = product();
      value = op === '+' ? value + next : value - next;
      if (single) value = Math.fround(value);
    }
    return value;
  }
  const comparisons = {
    '==': (a, b) => a === b, '!=': (a, b) => a !== b,
    '<': (a, b) => a < b, '>': (a, b) => a > b,
    '<=': (a, b) => a <= b, '>=': (a, b) => a >= b,
  };
  function comparison() {
    const left = sum();
    const op = comparisons[tokens[cursor]];
    if (!op) return left;
    cursor++;
    const right = sum();
    return Number.isFinite(left) && Number.isFinite(right) ? Number(op(left, right)) : NaN;
  }
  function logical(next, operator, decisive) {
    let left = next();
    while (tokens[cursor] === operator) {
      cursor++;
      const right = next();
      const values = [left, right].map(value => Number.isFinite(value) ? Number(value !== 0) : NaN);
      left = values.includes(decisive) ? decisive : values.every(Number.isFinite) ? 1 - decisive : NaN;
    }
    return left;
  }
  const booleanAnd = () => logical(comparison, '&&', 0);
  const booleanOr = () => logical(booleanAnd, '||', 1);
  const result = booleanOr();
  return !invalid && cursor === tokens.length && Number.isFinite(result) ? result : null;
}

module.exports = { evaluateExpression };
