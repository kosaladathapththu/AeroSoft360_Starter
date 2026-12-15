const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const ts = require('typescript');
const source = ts.transpileModule(fs.readFileSync(path.join(__dirname, '../src/CameraBarcodeScanner.tsx'), 'utf8'), { compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2020, jsx: ts.JsxEmit.ReactJSX } }).outputText;
const tick = () => new Promise(resolve => setImmediate(resolve));
function harness(secure = true) {
  const refs = [], states = [], effects = [];
  let cursor = 0, effectIndex = 0, callback, starts = 0, stops = 0, scanned = [];
  const handle = { stop() { stops++; } };
  const react = {
    useRef(value) { const i = cursor++; return refs[i] ||= { current: value }; },
    useState(value) { const i = cursor++; if (!(i in states)) states[i] = value; return [states[i], v => { states[i] = v; }]; },
    useEffect(fn) { const i = effectIndex++; if (!(i in effects)) effects[i] = fn(); },
  };
  const listeners = {};
  const output = {};
  const window = { isSecureContext: secure };
  const jsx = (type, props) => ({ type, props });
  vm.runInNewContext(source, { exports: output, window, navigator: { mediaDevices: { getUserMedia() {} } }, document: { hidden: false, addEventListener: (n, fn) => { listeners[n] = fn; }, removeEventListener() {} }, require(name) {
    if (name === 'react') return react;
    if (name === 'react/jsx-runtime') return { jsx, jsxs: jsx };
    if (name === '@zxing/browser') return { BrowserMultiFormatReader: class { async decodeFromConstraints(constraints, video, fn) { starts++; callback = fn; assert.equal(constraints.audio, false); assert.equal(constraints.video.facingMode.ideal, 'environment'); return handle; } } };
    throw new Error(name);
  } });
  function render() { cursor = 0; effectIndex = 0; const tree = output.default({ onScan: value => scanned.push(value) }); refs[0].current ||= { srcObject: null }; return tree; }
  render();
  return { render, window, listeners, emit(value) { callback({ getText: () => value }, null, handle); }, get starts() { return starts; }, get stops() { return stops; }, get scanned() { return scanned; }, unmount() { effects.forEach(fn => fn?.()); } };
}
(async () => {
  const insecure = harness(false);
  await insecure.render().props.children[0].props.onClick();
  assert.equal(insecure.starts, 0, 'HTTP cannot start camera');
  assert.match(insecure.render().props.children[2].props.children, /HTTPS/, 'HTTP explains how to open the secure website');
  const h = harness();
  await h.render().props.children[0].props.onClick();
  assert.equal(h.starts, 1);
  h.emit('AC:9346:BGE-BLK'); h.emit('AC:9346:BGE-BLK');
  assert.deepEqual(h.scanned, ['AC:9346:BGE-BLK'], 'Repeated video frames emit one scan');
  assert.ok(h.stops > 0, 'Camera stops on success');
  await h.render().props.children[0].props.onClick();
  h.listeners.visibilitychange(); // Stop is tested explicitly below; hidden state is false in this harness.
  h.render().props.children[0].props.onClick();
  h.emit('A:2501');
  assert.equal(h.scanned.length, 1, 'Cancelled camera cannot emit a stale scan');
  await h.render().props.children[0].props.onClick();
  await tick(); h.unmount(); h.emit('A:2501');
  assert.equal(h.scanned.length, 1, 'Unmounted scanner ignores pending results');
  console.log('Phone camera checks passed: HTTPS guard, rear camera, single scan, cancellation and cleanup.');
})().catch(e => { console.error(e); process.exitCode = 1; });
