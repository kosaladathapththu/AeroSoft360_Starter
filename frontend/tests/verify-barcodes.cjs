// Encode rendered barcode bars and independently decode them with ZXing; no ERP data.
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");
const ts = require("typescript");
const Code128Reader = require("@zxing/library/cjs/core/oned/Code128Reader").default;
const BitArray = require("@zxing/library/cjs/core/common/BitArray").default;

class RasterCanvas {
  constructor() { this.w = 1; this.h = 1; this.pixels = new Uint8Array(1); this.text = []; this.context = new RasterContext(this); }
  get width() { return this.w; } set width(n) { this.w = n; this.resize(); }
  get height() { return this.h; } set height(n) { this.h = n; this.resize(); }
  resize() { this.pixels = new Uint8Array(this.w * this.h); if (this.context) { this.context.tx = 0; this.context.ty = 0; } }
  getContext() { return this.context; }
}
class RasterContext {
  constructor(canvas) { this.canvas = canvas; this.tx = 0; this.ty = 0; this.fillStyle = "black"; this.font = "12px Arial"; }
  save() {} restore() {}
  translate(x, y) { this.tx += x; this.ty += y; }
  clearRect(x, y, w, h) { const old = this.fillStyle; this.fillStyle = "white"; this.fillRect(x,y,w,h); this.fillStyle = old; }
  fillRect(x, y, w, h) {
    const black = ["black", "#000000"].includes(this.fillStyle) ? 1 : 0;
    for (let row = Math.max(0, Math.floor(y + this.ty)); row < Math.min(this.canvas.h, y + this.ty + h); row++) {
      const left = Math.max(0, Math.floor(x + this.tx)); const right = Math.min(this.canvas.w, Math.ceil(x + this.tx + w));
      this.canvas.pixels.fill(black, row * this.canvas.w + left, row * this.canvas.w + right);
    }
  }
  measureText(text) { return { width: text.length * Number(/([\d.]+)px/.exec(this.font)?.[1] || 12) * .55 }; }
  fillText(text, x, y) { this.canvas.text.push({ text, x, y, font: this.font }); }
  drawImage(source, x, y) {
    for (let row=0; row<source.h; row++) for (let col=0; col<source.w; col++) this.canvas.pixels[(row+y)*this.canvas.w+col+x]=source.pixels[row*source.w+col];
  }
}
const result = {};
const source = ts.transpileModule(fs.readFileSync(path.resolve(__dirname,"../src/barcode-label.ts"),"utf8"), { compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2020, esModuleInterop: true } }).outputText;
vm.runInNewContext(source, { exports: result, require, document: { createElement: () => new RasterCanvas() }, Number, Math, Error, Promise });
const { labelCanvas } = result;
const product = { barcode_id:1, value:"9009-40-BLK", article_number:"9009", name:"Slipon", size:"40", colour:"BLACK", category:"SLIPPON", audience:"boys", selling_price:1500 };
const settings = { width:60, height:35, show_price:false };
let count=0;
function check(message, work) { work(); count++; console.log(`PASS ${message}`); }
for (const value of ["9009-40-BLK", "9009-41-BLK-TAN", "2315%28S%29-40-BLK", "ART%2D001-40-BRN"]) check(`Rendered Code 128 independently decodes: ${value}`, () => {
  const canvas = labelCanvas({ ...product, value }, { ...settings, width:90 });
  const line = new BitArray(canvas.width);
  for(let x=0;x<canvas.width;x++) if(canvas.pixels[16*12*canvas.width+x]) line.set(x);
  assert.equal(new Code128Reader().decodeRow(0,line,null).getText(),value);
});
check("Selling price omitted by default", () => assert.ok(!labelCanvas(product,settings).text.some(t=>t.text.includes("LKR"))));
check("Previously enabled price flags cannot display prices", () => assert.ok(!labelCanvas(product,{...settings,show_price:true}).text.some(t=>t.text.includes("LKR"))));
check("Label contains brand, article, size, colour and human-readable value", () => {
  const text=labelCanvas(product,settings).text.map(t=>t.text).join(" ");
  for(const word of ["AeroSoft","9009","40","BLACK",product.value]) assert.ok(text.includes(word));
});
check("Narrow labels rejected instead of squeezing barcode modules", () => assert.throws(()=>labelCanvas(product,{...settings,width:30}),/wider label/));
check("Legacy price flags do not change label size requirements", () => assert.ok(labelCanvas(product,{...settings,height:25,show_price:true})));
check("Missing selling price never prints a zero", () => assert.ok(!labelCanvas({...product,selling_price:null},{...settings,show_price:true}).text.some(t=>t.text.includes("LKR"))));
check("Non-finite dimensions rejected", () => assert.throws(()=>labelCanvas(product,{...settings,width:NaN}),/dimensions/));
check("Barcode value has clear space below bars at all supported label heights", () => {
  for (const config of [{...settings,height:25},{...settings,height:35},{...settings,height:28,show_price:true},{...settings,height:35,show_price:true}]) {
    const canvas = labelCanvas(product,config);
    const value = canvas.text.find(t=>t.text===product.value);
    const top = Math.floor(value.y-Number(/([\d.]+)px/.exec(value.font)[1]));
    for (let y=top;y<=Math.ceil(value.y);y++) assert.ok(!canvas.pixels.subarray(y*canvas.width,(y+1)*canvas.width).some(Boolean),"Barcode bars must not enter the human-readable value area");
  }
});
check("Label includes the article's existing product type", () => assert.ok(labelCanvas(product,settings).text.some(t=>t.text.includes("SLIPPON"))));
check("Permanent article labels contain only company, article number and group", () => {
  const text=labelCanvas({...product,value:"A:9009",label_kind:"article",audience:"Gents"},settings).text.map(t=>t.text).filter(Boolean);
  assert.equal(text.join("|"),"AeroSoft|9009|Gents");
});
check("Colour-specific article labels contain company, article and the exact colour", () => {
  const text=labelCanvas({...product,value:"AC:9346:BRN-TAN",article_number:"9346",label_kind:"article_colour",colour:"Brown / Tan",audience:null},settings).text.map(t=>t.text).filter(Boolean);
  assert.equal(text.join("|"),"AeroSoft|9346|Brown / Tan");
});
console.log(`${count} barcode rendering and decoding checks passed.`);
