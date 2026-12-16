const fs=require('node:fs'), path=require('node:path');
const {jsPDF}=require('../frontend/node_modules/jspdf');
const JsBarcode=require('../frontend/node_modules/jsbarcode');
const Code128Reader=require('../frontend/node_modules/@zxing/library/cjs/core/oned/Code128Reader').default;
const BitArray=require('../frontend/node_modules/@zxing/library/cjs/core/common/BitArray').default;
const catalogue=require('../tmp/variant-catalogue-snapshot.json');
const inputs=require('../tmp/barcode-input-pdf-text.json');
const normal=s=>String(s??'').trim().replace(/\s+/g,' ').toUpperCase();
const colourKey=s=>normal(s).replace(/\s*\/\s*/g,'/');
const requested=[...new Set(inputs[0].pages.flat().filter(x=>x && x!=='AeroSoft' && !['Gents','Girls','Boys'].includes(x)).concat('9346'))];
const records=[], issues=[];
const previous=new Set([...catalogue.product_barcodes,...catalogue.article_barcodes,...catalogue.article_colour_barcodes].map(r=>r.value));
for(const code of requested) {
 if(code==='9346') {
  const colours=[...new Set(inputs[1].pages.flat().filter(x=>x && x!=='AeroSoft' && x!=='9346').map(colourKey))];
  if(colours.length!==7)throw Error('Expected seven confirmed 9346 colours');
  for(const size of ['40','41','42','43','44'])for(const colour of colours)records.push({article_code:'9346',size,colour,category:'',audience:'',identity:JSON.stringify(['9346',size,colour])});
  continue;
 }
 const article=catalogue.articles.find(a=>normal(a.code)===normal(code));
 if(!article) { issues.push({article:code,size:'40, 41, 42, 43, 44',issue:'Colours required; article also missing from inventory master. Deferred by user.'}); continue; }
 const templates=catalogue.article_set_templates.filter(t=>t.article_id===article.id && t.status==='active');
 const rows=catalogue.article_set_items.filter(i=>templates.some(t=>t.id===i.set_template_id));
 if(!rows.length) {issues.push({article:code,size:'40, 41, 42, 43, 44',issue:'Colours required; sizes confirmed by user. Deferred by user.'}); continue;}
 const seen=new Set();
 for(const row of rows) {
  const size=normal(row.size_label), colours=[...new Set(String(row.colours??'').split(/[,;\r\n]+/).map(colourKey).filter(Boolean))];
  if(!size || !colours.length){issues.push({article:code,size,issue:!size?'Size missing':'Colours missing for this size',source_id:row.id}); continue;}
  for(const colour of colours) {
   const identity=JSON.stringify([normal(article.code),size,colour]);
   if(seen.has(identity))continue;seen.add(identity);
   records.push({article_code:article.code,size,colour,category:article.category||'',audience:article.audience||'',identity});
  }
 }
}
records.sort((a,b)=>a.article_code.localeCompare(b.article_code,undefined,{numeric:true})||a.size.localeCompare(b.size,undefined,{numeric:true})||a.colour.localeCompare(b.colour));
const registryPath='backend/database/data/variant-barcode-register-2026-12-15.json';
const existing=fs.existsSync(registryPath)?JSON.parse(fs.readFileSync(registryPath,'utf8')).records:[];
const oldMap=new Map(existing.map(r=>[r.identity,r]));
let sequence=Math.max(0,...existing.map(r=>Number(r.value.replace('AS26V',''))));
for(const record of records){record.value=oldMap.get(record.identity)?.value || 'AS26V'+String(++sequence).padStart(7,'0');if(previous.has(record.value))throw Error('Previous barcode reused');}
for(const old of existing)if(!records.some(r=>r.identity===old.identity))throw Error('Previously issued variant disappeared from source: '+old.identity);
if(new Set(records.map(r=>r.value)).size!==records.length)throw Error('Duplicate barcode');
fs.mkdirSync('output/pdf',{recursive:true});
const register={version:2,batch:'2026-12-15',status:issues.length?'confirmed-subset-with-deferred-articles':'complete',requested_articles:requested,deferred_articles:issues.map(i=>({article_code:i.article,confirmed_sizes:['40','41','42','43','44'],missing:'colours'})),notes:'New size/colour barcode identities. No prices. Catalogue combinations and user-confirmed 9346 sizes. Other articles lacking colours were deferred by user for later generation in the system.',records};
fs.writeFileSync(registryPath,JSON.stringify(register,null,2)+'\n');
fs.writeFileSync('output/pdf/AeroSoft-Variant-Barcode-Missing-Data.json',JSON.stringify({requested_articles:requested.length,covered_articles:new Set(records.map(r=>r.article_code)).size,issues},null,2));
const csv=s=>'"'+String(s??'').replaceAll('"','""')+'"';
fs.writeFileSync('output/pdf/AeroSoft-Variant-Barcode-Missing-Data.csv','Article,Size,Missing information\r\n'+issues.map(r=>[r.article,r.size,r.issue].map(csv).join(',')).join('\r\n'));
const bitsFor=r=>{const encoded={};JsBarcode(encoded,r.value,{format:'CODE128',displayValue:false});const bits=encoded.encodings.map(e=>e.data).join('');const line=new BitArray(bits.length*3+60);for(let i=0;i<bits.length;i++)if(bits[i]==='1')for(let j=0;j<3;j++)line.set(30+i*3+j);if(new Code128Reader().decodeRow(0,line,null).getText()!==r.value)throw Error('Decode failed');return bits;};
const doc=new jsPDF({unit:'mm',format:'a4',compress:true});
doc.setProperties({title:'AeroSoft Article Size Colour Barcodes - Confirmed Catalogue',subject:'New Code 128 values, no prices; incomplete articles listed separately'});
const thermal=new jsPDF({unit:'mm',format:[90,40],orientation:'landscape',compress:true});
function draw(pdf,r,x,y,w,h,bits){
 pdf.setDrawColor(160);pdf.setLineWidth(.2);pdf.roundedRect(x,y,w,h,1,1);
 pdf.setTextColor(0);pdf.setFont('helvetica','bold');pdf.setFontSize(12);pdf.text('AeroSoft',x+w/2,y+5,{align:'center'});
 pdf.setFontSize(10);pdf.text('Article: '+r.article_code+'   Size: '+r.size,x+w/2,y+10,{align:'center'});
 pdf.setFont('helvetica','normal');let size=9;pdf.setFontSize(size);while(pdf.getTextWidth('Colour: '+r.colour)>w-8&&size>6)pdf.setFontSize(--size);
 pdf.text('Colour: '+r.colour,x+w/2,y+14.5,{align:'center'});
 const unit=.254,total=(bits.length+20)*unit;if(total>w-8)throw Error('Barcode too wide');const left=x+(w-total)/2+10*unit;
 pdf.setFillColor(0);for(let i=0;i<bits.length;){if(bits[i]!=='1'){i++;continue;}const start=i;while(bits[i]==='1')i++;pdf.rect(left+start*unit,y+17,(i-start)*unit,12,'F');}
 pdf.setFontSize(8);pdf.text(r.value,x+w/2,y+33,{align:'center'});
}
records.forEach((r,i)=>{const bits=bitsFor(r),cell=i%14;if(i&&cell===0)doc.addPage();draw(doc,r,12+(cell%2)*96,10+Math.floor(cell/2)*40,90,37,bits);if(i)thermal.addPage([90,40],'landscape');draw(thermal,r,1,1,88,38,bits);});
fs.writeFileSync('output/pdf/AeroSoft-Article-Size-Colour-Barcodes-Confirmed-A4.pdf',Buffer.from(doc.output('arraybuffer')));
fs.writeFileSync('output/pdf/AeroSoft-Article-Size-Colour-Barcodes-Confirmed-90x40mm.pdf',Buffer.from(thermal.output('arraybuffer')));
const colourDoc=new jsPDF({unit:'mm',format:'a4',compress:true});
records.filter(r=>r.article_code==='9346').forEach((r,i)=>{const cell=i%14;if(i&&cell===0)colourDoc.addPage();draw(colourDoc,r,12+(cell%2)*96,10+Math.floor(cell/2)*40,90,37,bitsFor(r));});
fs.writeFileSync('output/pdf/AeroSoft-9346-7-Colours-Sizes-40-44.pdf',Buffer.from(colourDoc.output('arraybuffer')));
console.log(JSON.stringify({requestedArticles:requested.length,coveredArticles:new Set(records.map(r=>r.article_code)).size,labels:records.length,missingRows:issues.length,a4Pages:doc.getNumberOfPages(),allBarcodesIndependentlyDecoded:true,previousValuesReused:false},null,2));
