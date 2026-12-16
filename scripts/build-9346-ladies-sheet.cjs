const fs=require('node:fs');
const {jsPDF}=require('../frontend/node_modules/jspdf');
const JsBarcode=require('../frontend/node_modules/jsbarcode');
const Reader=require('../frontend/node_modules/@zxing/library/cjs/core/oned/Code128Reader').default;
const BitArray=require('../frontend/node_modules/@zxing/library/cjs/core/common/BitArray').default;
const record=require('../backend/database/data/article-barcode-register-9346-ladies.json').records[0];
const encoded={};JsBarcode(encoded,record.value,{format:'CODE128',displayValue:false});
const bits=encoded.encodings.map(e=>e.data).join('');
const line=new BitArray(bits.length*3+60);
for(let i=0;i<bits.length;i++)if(bits[i]==='1')for(let j=0;j<3;j++)line.set(30+i*3+j);
if(new Reader().decodeRow(0,line,null).getText()!==record.value)throw Error('Independent barcode decode failed');
const doc=new jsPDF({unit:'mm',format:'a4',compress:true});
doc.setProperties({title:'Supun Aerosoft - 9346 - ladies',subject:'21 repeated labels; company, article and gender only'});
const unit=.254,w=64,h=36,total=(bits.length+20)*unit;
if(total>w-8)throw Error('Barcode exceeds label width');
for(let i=0;i<21;i++){
 const x=6+i%3*67,y=12+Math.floor(i/3)*39,mid=x+w/2;
 doc.setDrawColor(175);doc.setLineWidth(.2);doc.roundedRect(x,y,w,h,1,1);
 doc.setTextColor(0);doc.setFont('helvetica','bold');doc.setFontSize(12);doc.text('Supun Aerosoft',mid,y+6,{align:'center'});
 const left=mid-total/2+10*unit;doc.setFillColor(0);
 for(let b=0;b<bits.length;){if(bits[b]!=='1'){b++;continue;}const start=b;while(bits[b]==='1')b++;doc.rect(left+start*unit,y+9,(b-start)*unit,12,'F');}
 doc.setFontSize(12);doc.text('9346',mid,y+27,{align:'center'});
 doc.setFont('helvetica','normal');doc.setFontSize(10);doc.text('ladies',mid,y+32.5,{align:'center'});
}
fs.mkdirSync('output/pdf',{recursive:true});
const output='output/pdf/Supun-Aerosoft-9346-Ladies-Barcode-Sheet.pdf';
fs.writeFileSync(output,Buffer.from(doc.output('arraybuffer')));
console.log(JSON.stringify({output,labels:21,value:record.value,visibleText:['Supun Aerosoft','9346','ladies'],price:false,size:false,colour:false}));
