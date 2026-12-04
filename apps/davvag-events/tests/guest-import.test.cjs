const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path'),zlib=require('node:zlib');
const {JSDOM}=require('jsdom');
const source=fs.readFileSync(path.join(__dirname,'../components/event-style/guest-import.js'),'utf8');
const columns=['name','email','whatsapp','group','vip','plusOnes','emailConsent'];
const xmlEscape=s=>String(s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&apos;'}[c]));
function crc32(bytes){let crc=-1;for(const byte of bytes){crc^=byte;for(let b=0;b<8;b++)crc=(crc>>>1)^((crc&1)?0xedb88320:0);}return (crc^-1)>>>0;}
function zip(entries,compressed=true){let offset=0;const local=[],central=[];
 for(const [name,text] of Object.entries(entries)){const filename=Buffer.from(name),raw=Buffer.from(text),data=compressed?zlib.deflateRawSync(raw):raw,crc=crc32(raw);const head=Buffer.alloc(30);head.writeUInt32LE(0x04034b50);head.writeUInt16LE(20,4);head.writeUInt16LE(compressed?8:0,8);head.writeUInt32LE(crc,14);head.writeUInt32LE(data.length,18);head.writeUInt32LE(raw.length,22);head.writeUInt16LE(filename.length,26);local.push(head,filename,data);
 const c=Buffer.alloc(46);c.writeUInt32LE(0x02014b50);c.writeUInt16LE(20,4);c.writeUInt16LE(20,6);c.writeUInt16LE(compressed?8:0,10);c.writeUInt32LE(crc,16);c.writeUInt32LE(data.length,20);c.writeUInt32LE(raw.length,24);c.writeUInt16LE(filename.length,28);c.writeUInt32LE(offset,42);central.push(c,filename);offset+=head.length+filename.length+data.length;}
 const directory=Buffer.concat(central),end=Buffer.alloc(22);end.writeUInt32LE(0x06054b50);end.writeUInt16LE(Object.keys(entries).length,8);end.writeUInt16LE(Object.keys(entries).length,10);end.writeUInt32LE(directory.length,12);end.writeUInt32LE(offset,16);const result=Buffer.concat([...local,directory,end]);return result.buffer.slice(result.byteOffset,result.byteOffset+result.byteLength);
}
function workbook(rows,options={}){
 const shared=[];const cell=(value,r,c)=>{const ref=String.fromCharCode(65+c)+(r+1);if(value&&typeof value==='object')return '<c r="'+ref+'"><f>'+value.formula+'</f><v>1</v></c>';if(typeof value==='number')return '<c r="'+ref+'"><v>'+value+'</v></c>';if(options.shared){shared.push(String(value));return '<c r="'+ref+'" t="s"><v>'+(shared.length-1)+'</v></c>';}return '<c r="'+ref+'" t="inlineStr"><is><t>'+xmlEscape(value)+'</t></is></c>';};
 const sheet='<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'+rows.map((row,r)=>'<row r="'+(r+1)+'">'+row.map((value,c)=>cell(value,r,c)).join('')+'</row>').join('')+'</sheetData></worksheet>';
 const entries={'xl/workbook.xml':'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Guests" sheetId="1" r:id="rId1"/></sheets></workbook>','xl/_rels/workbook.xml.rels':'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Target="'+(options.target||'worksheets/sheet1.xml')+'"'+(options.external?' TargetMode="External"':'')+'/></Relationships>','xl/worksheets/sheet1.xml':sheet};
 if(options.shared)entries['xl/sharedStrings.xml']='<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'+shared.map(value=>'<si><t>'+xmlEscape(value)+'</t></si>').join('')+'</sst>';
 if(options.extra)Object.assign(entries,options.extra);return zip(entries,options.compressed!==false);
}
function reader(t){const dom=new JSDOM('',{runScripts:'outside-only'});t.after(()=>dom.window.close());Object.assign(dom.window,{TextDecoder,TextEncoder,DecompressionStream,Blob});dom.window.eval(source);return dom.window.DavvagGuestImport.fromXlsx;}
test('reads compressed shared-string XLSX and retains Unicode, text phone numbers and CSV quoting',async t=>{
 const csv=await reader(t)(workbook([columns,['Alex, "李"','alex@example.invalid','+0094771234567','Friends',1,2,1]],{shared:true}));
 assert.equal(csv,'"name","email","whatsapp","group","vip","plusOnes","emailConsent"\r\n"Alex, ""李""","alex@example.invalid","+0094771234567","Friends","1","2","1"');
});
test('reads uncompressed inline strings and does not read a second worksheet',async t=>{
 const csv=await reader(t)(workbook([columns,['Jamie','','','Family',0,0,0]],{compressed:false,extra:{'xl/worksheets/sheet2.xml':'invalid ignored worksheet'}}));assert.match(csv,/"Jamie","","","Family","0","0","0"/);
});
test('rejects formulas, wrong headers, extra columns and empty guest lists',async t=>{
 const read=reader(t);await assert.rejects(read(workbook([columns,[{formula:'HYPERLINK("https://example.invalid")'},'','','',0,0,0]])),/values only/);
 await assert.rejects(read(workbook([['Name',...columns.slice(1)],['Alex','','','',0,0,0]])),/exact headers/);
 await assert.rejects(read(workbook([columns,['Alex','','','',0,0,0,'extra']])),/seven guest columns/);
 await assert.rejects(read(workbook([columns])),/at least one guest/);
});
test('rejects external worksheet references, archive traversal, oversized expansion and broken archives',async t=>{
 const read=reader(t),rows=[columns,['Alex','','','',0,0,0]];
 await assert.rejects(read(workbook(rows,{external:true,target:'https://example.invalid/sheet.xml'})),/inside the workbook/);
 await assert.rejects(read(workbook(rows,{extra:{'../secret.xml':'x'}})),/archive paths/);
 await assert.rejects(read(workbook(rows,{extra:{'xl/unused.xml':'x'.repeat(4194305)}})),/expanded data/);
 await assert.rejects(read(new ArrayBuffer(30)),/unencrypted/);
});
test('rejects more than 500 guests and XML document entities without fetching resources',async t=>{
 const read=reader(t);await assert.rejects(read(workbook([columns,...Array.from({length:501},()=>['Alex','','','',0,0,0])])),/500 guests/);
 await assert.rejects(read(workbook([columns,['Alex','','','',0,0,0]],{extra:{'xl/workbook.xml':'<!DOCTYPE workbook [<!ENTITY x SYSTEM "https://example.invalid/private">]><workbook>&x;</workbook>'}})),/document entities/);
});
module.exports={workbook};
