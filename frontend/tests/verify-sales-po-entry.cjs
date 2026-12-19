const assert = require('node:assert/strict'), fs = require('node:fs'), path = require('node:path'), vm = require('node:vm');
const ts = require('typescript'), React = require('react'), { renderToStaticMarkup } = require('react-dom/server');
const cache = new Map();
function load(filename) {
  if (cache.has(filename)) return cache.get(filename);
  const exports = {}; cache.set(filename, exports);
  const js = ts.transpileModule(fs.readFileSync(filename, 'utf8'), { compilerOptions: { target: ts.ScriptTarget.ES2020, module: ts.ModuleKind.CommonJS, jsx: ts.JsxEmit.ReactJSX } }).outputText;
  vm.runInNewContext(js, { exports, require: name => {
    if (name.endsWith('.css')) return {};
    if (!name.startsWith('.')) return require(name);
    const source = path.resolve(path.dirname(filename), name);
    return load(fs.existsSync(source + '.tsx') ? source + '.tsx' : source + '.ts');
  } });
  return exports;
}
const Entry = load(path.join(__dirname, '../src/SalesPoEntry.tsx')).default;
const props = {
  articles: [{ id: 1, code: '9346', name: 'Sandal', category: 'Footwear' }],
  items: [{ id: 1, set_template_id: 1, article_id: 1, pack_name: 'Standard', size_label: '40', colours: 'BLACK/TAN, BROWN', unit_price: 100, quantity: 2, price_available: 1 }],
  customers: [{ id: 1, code: 'C1', name: 'Customer', phone: '0770000000', address: 'Address' }],
  name: 'Salesperson', initialArticleId: 1, busy: false, submitOrder: async () => {}, onDirty: () => {},
};
const html = renderToStaticMarkup(React.createElement(Entry, props));
assert(html.includes('aria-label="Order progress"') && html.includes('aria-current="step"'), 'Form announces current customer/items/review step');
assert(html.includes('Next: add items') && html.includes('Who is this order for?'), 'Customer step precedes article entry');
assert(html.includes('Complete set') && html.includes('Customize sizes &amp; colours'), 'Admin-style complete set and custom controls are rendered');
assert(html.includes('Number of sets per colour') && html.includes('BLACK/TAN'), 'Set quantities and combined colours are visible in item editor');
assert(html.includes('data-sp-step="2" hidden=""'), 'Inactive item step is hidden');
assert(html.includes('role="combobox"') && html.includes('Automatically assigned from your login'), 'Shared customer search and fixed salesperson identity are present');
assert(!html.includes('production_cost') && !html.includes('Given price') && !html.includes('Available stock'), 'Restricted portal does not show costs, rate overrides or invented stock');
assert(renderToStaticMarkup(React.createElement(Entry, { ...props, busy: true })).includes('disabled=""'), 'Saving disables editing');
console.log('8 salesperson PO entry rendering checks passed.');
