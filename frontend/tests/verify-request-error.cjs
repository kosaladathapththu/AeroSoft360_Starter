const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),vm=require('node:vm'),ts=require('typescript');
const output={};
vm.runInNewContext(ts.transpileModule(fs.readFileSync(path.join(__dirname,'../src/request-error.ts'),'utf8'),{compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2020}}).outputText,{exports:output});
assert.equal(output.requestError({message:'The given data was invalid.',errors:{'lines.0.set_item_id':['The selected size is invalid.']}},422),'The selected size is invalid.');
assert.equal(output.requestError({message:'Configure a selling price first.'},422),'Configure a selling price first.');
assert.match(output.requestError(null,500),/server/i);
assert.match(output.requestError(null,401),/session expired/i);
assert.match(output.requestError(null,403),/permission/i);
console.log('5 save error checks passed.');
