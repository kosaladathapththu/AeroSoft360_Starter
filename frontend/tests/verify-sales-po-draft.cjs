const assert = require('node:assert/strict'), fs = require('node:fs'), path = require('node:path'), vm = require('node:vm'), ts = require('typescript');
const helpers = {};
vm.runInNewContext(ts.transpileModule(fs.readFileSync(path.join(__dirname, '../src/sales-po-draft.ts'), 'utf8'), { compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2020 } }).outputText, { exports: helpers });
const items = [
  { id: 1, article_id: 1, set_template_id: 1, pack_name: 'Ten pieces', size_label: '40', quantity: 2, unit_price: 100, colours: 'BLACK/TAN; BROWN', price_available: 1 },
  { id: 2, article_id: 1, set_template_id: 1, pack_name: 'Ten pieces', size_label: '41', quantity: 3, unit_price: 150, colours: 'BLACK/TAN, BROWN', price_available: 1 },
  { id: 3, article_id: 1, set_template_id: 1, pack_name: 'Ten pieces', size_label: '42', quantity: 5, unit_price: 200, colours: 'BLACK/TAN, BROWN', price_available: 1 },
  { id: 4, article_id: 1, set_template_id: 2, pack_name: 'Other pack', size_label: '40', quantity: 4, unit_price: 300, colours: 'BROWN', price_available: 1 },
  { id: 5, article_id: 2, set_template_id: 3, pack_name: 'Other article', size_label: '40', quantity: 10, unit_price: 1, colours: '', price_available: 1 },
];
const draft = { ...helpers.emptyPortalArticle(1, 1, items), sets: '2', colours: ['BLACK/TAN', 'BROWN'] };
assert.equal(helpers.portalPacks(items, 1).length, 2, 'Pack choices preserve original catalogue grouping');
assert.equal(helpers.portalOrderLines([draft], items).length, 6, 'Complete sets expand each original size for each colour');
assert.equal(helpers.portalLineSummary(draft, items).pieces, 40, 'Two ten-piece sets for each of two colours create forty pieces');
assert.equal(helpers.portalLineSummary(draft, items).total, 6600, 'Per-size selling prices determine the set total');
assert(helpers.itemColours(items[0]).includes('BLACK/TAN'), 'Slash remains part of a combined colour');
assert.equal(helpers.portalOrderLines([{ ...draft, colours: ['BROWN', 'BROWN'] }], items).length, 3, 'Repeated colours cannot duplicate complete sets');
assert.throws(() => helpers.portalOrderLines([{ ...draft, sets: '1.5' }], items), /whole quantities/);
assert.throws(() => helpers.portalOrderLines([{ ...draft, colours: [] }], items), /Choose a colour/);
assert.throws(() => helpers.portalOrderLines([{ ...draft, colours: ['WHITE'] }], items), /unavailable/);
const mismatch = items.map(i => i.id === 2 ? { ...i, colours: 'BROWN' } : i);
assert.equal(helpers.packColours(mismatch.slice(0, 3)).join(','), 'BROWN', 'Only colours available across the whole pack can be ordered as sets');
assert.throws(() => helpers.portalOrderLines([draft], mismatch), /unavailable/);
const custom = { ...draft, mode: 'custom', quantities: { 1: { 'BLACK/TAN': '3', BROWN: '2' }, 3: { BROWN: '4' } } };
assert.equal(helpers.portalOrderLines([custom], items).length, 3);
assert.equal(helpers.portalLineSummary(custom, items).pieces, 9, 'Custom quantities sum independently for each size and colour');
assert.equal(helpers.portalLineSummary(custom, items).total, 1300, 'Custom sizes use their own selling prices');
assert.throws(() => helpers.portalOrderLines([{ ...custom, quantities: { 1: {} } }], items), /at least one colour/);
assert.throws(() => helpers.portalOrderLines([{ ...custom, quantities: {} }], items), /at least one size/);
assert.throws(() => helpers.portalOrderLines([{ ...custom, quantities: { 5: { '': '2' } } }], items), /at least one size/, 'Cannot include a size from another article');
assert.throws(() => helpers.portalOrderLines([custom], items.map(i => ({ ...i, price_available: 0 }))), /selling price/);
assert.throws(() => helpers.portalOrderLines(Array.from({ length: 18 }, () => draft), items), /100 size/);
assert.equal(items[0].quantity, 2, 'Draft editing never mutates catalogue quantities');
console.log('20 salesperson PO pack, colour, quantity and price checks passed.');
