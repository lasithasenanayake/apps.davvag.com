(function () {
    'use strict';
    // A bounded, values-only XLSX reader for the seven-column guest import format.
    // ZIP/XML stay in the browser; CSV still passes the existing server preview and confirmation.
    var columns=['name','email','whatsapp','group','vip','plusOnes','emailConsent'];
    function fail(message){throw Error(message);}
    function xml(bytes){
        var text=new TextDecoder('utf-8',{fatal:true}).decode(bytes);
        if(/<!DOCTYPE|<!ENTITY/i.test(text))fail('Use a standard Excel workbook without document entities.');
        var doc=new DOMParser().parseFromString(text,'application/xml');
        if(doc.getElementsByTagName('parsererror').length)fail('The workbook contains invalid XML. Save it as a new .xlsx file.');
        return doc;
    }
    function nodes(parent,name){return Array.prototype.slice.call(parent.getElementsByTagNameNS('*',name));}
    function csvCell(value){return '"'+String(value).replace(/"/g,'""')+'"';}
    async function workbookCsv(buffer){
        var bytes=new Uint8Array(buffer),view=new DataView(bytes.buffer,bytes.byteOffset,bytes.byteLength),files=Object.create(null);
        if(bytes.length>2097152)fail('Choose an Excel workbook up to 2 MB.');
        if(bytes.length<22)fail('This is not a valid .xlsx workbook.');
        var end=-1;
        for(var i=bytes.length-22;i>=Math.max(0,bytes.length-65557);i--)if(view.getUint32(i,true)===0x06054b50&&i+22+view.getUint16(i+20,true)===bytes.length){end=i;break;}
        if(end<0)fail('Choose an unencrypted .xlsx workbook, or save the sheet as CSV.');
        var count=view.getUint16(end+10,true),offset=view.getUint32(end+16,true),size=view.getUint32(end+12,true),total=0;
        if(view.getUint16(end+4,true)||view.getUint16(end+6,true)||view.getUint16(end+8,true)!==count||count>256||offset+size>end)fail('This workbook is too large or uses an unsupported archive format.');
        for(i=0;i<count;i++){
            if(offset+46>end||view.getUint32(offset,true)!==0x02014b50)fail('The workbook archive is damaged.');
            var flags=view.getUint16(offset+8,true),method=view.getUint16(offset+10,true),compressed=view.getUint32(offset+20,true),expanded=view.getUint32(offset+24,true),length=view.getUint16(offset+28,true),extra=view.getUint16(offset+30,true),comment=view.getUint16(offset+32,true),local=view.getUint32(offset+42,true);
            if(offset+46+length+extra+comment>end)fail('The workbook archive is damaged.');
            var name=new TextDecoder().decode(bytes.subarray(offset+46,offset+46+length));
            if((flags&1)||[0,8].indexOf(method)<0||expanded>4194304||(total+=expanded)>8388608||local+30>bytes.length)fail('Use an unencrypted workbook with at most 8 MB of expanded data.');
            if(/(^\/|\\|(?:^|\/)\.\.(?:\/|$))/.test(name)||files[name])fail('The workbook contains invalid archive paths.');
            files[name]={local:local,compressed:compressed,expanded:expanded,method:method};offset+=46+length+extra+comment;
        }
        var consumed=0;
        async function read(name,optional){
            var entry=files[name];if(!entry){if(optional)return null;fail('A required Excel worksheet is missing. Save the workbook again.');}
            var p=entry.local;if(view.getUint32(p,true)!==0x04034b50)fail('The workbook archive is damaged.');
            var start=p+30+view.getUint16(p+26,true)+view.getUint16(p+28,true),last=start+entry.compressed;
            if(last>bytes.length)fail('The workbook archive is incomplete.');
            var data=bytes.subarray(start,last);
            if(entry.method===8){
                if(typeof DecompressionStream==='undefined')fail('Your browser cannot open Excel files. Update it or save the sheet as CSV.');
                var stream;try{stream=new Blob([data]).stream().pipeThrough(new DecompressionStream('deflate-raw')).getReader();}catch(e){fail('Your browser cannot open Excel files. Update it or save the sheet as CSV.');}
                var chunks=[],used=0;
                try{for(;;){var part=await stream.read();if(part.done)break;used+=part.value.length;if(used>entry.expanded||used+consumed>8388608){await stream.cancel();fail('The expanded workbook exceeds its size limit.');}chunks.push(part.value);}}catch(e){fail('The workbook could not be decompressed safely. Save it again or use CSV.');}
                data=new Uint8Array(used);var at=0;chunks.forEach(function(chunk){data.set(chunk,at);at+=chunk.length;});
            }
            consumed+=data.length;if(data.length!==entry.expanded||consumed>8388608)fail('The workbook archive has invalid sizes.');return xml(data);
        }
        var book=await read('xl/workbook.xml'),relations=await read('xl/_rels/workbook.xml.rels'),sheet=nodes(book,'sheet')[0];
        if(!sheet)fail('The workbook has no worksheet.');
        var relationId=sheet.getAttribute('r:id')||sheet.getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships','id');
        var relation=nodes(relations,'Relationship').filter(function(r){return r.getAttribute('Id')===relationId;})[0];
        if(!relation||relation.getAttribute('TargetMode')==='External')fail('Use a worksheet stored inside the workbook.');
        var target=relation.getAttribute('Target')||'';
        if(/[:\\]|(?:^|\/)\.\.(?:\/|$)/.test(target))fail('The worksheet path is invalid.');
        target=target.charAt(0)==='/'?target.slice(1):'xl/'+target;
        var sharedDoc=await read('xl/sharedStrings.xml',true),shared=sharedDoc?nodes(sharedDoc,'si').map(function(si){return nodes(si,'t').map(function(t){return t.textContent;}).join('');}):[];
        var document=await read(target),rows=[],addresses=Object.create(null);
        if(nodes(document,'mergeCell').length)fail('Unmerge guest cells before importing. Use one guest per row.');
        nodes(document,'row').forEach(function(row,index){
            var values=['','','','','','',''],hasValue=false;
            nodes(row,'c').forEach(function(cell,columnIndex){
                if(nodes(cell,'f').length)fail('Guest imports accept values only. Replace formulas with their values before importing.');
                var ref=cell.getAttribute('r')||String.fromCharCode(65+columnIndex)+(index+1),match=/^([A-Z]{1,3})([1-9][0-9]*)$/.exec(ref);
                if(!match||addresses[ref])fail('The workbook contains invalid or duplicate cell positions.');addresses[ref]=true;
                var column=0;for(var c=0;c<match[1].length;c++)column=column*26+match[1].charCodeAt(c)-64;column--;
                var kind=cell.getAttribute('t'),valueNode=nodes(cell,'v')[0],value=valueNode?valueNode.textContent:'';
                if(kind==='s'){if(!/^\d+$/.test(value)||shared[Number(value)]===undefined)fail('The workbook contains an invalid text reference.');value=shared[Number(value)];}
                else if(kind==='inlineStr')value=nodes(cell,'t').map(function(t){return t.textContent;}).join('');
                else if(kind==='e')fail('Fix Excel cell errors before importing.');
                if(value.length>4000)fail('A worksheet cell is too long.');
                if(column>6){if(value.trim())fail('Use exactly seven guest columns, from name to emailConsent.');return;}
                if(value.trim())hasValue=true;values[column]=value;
            });
            if(hasValue){rows.push(values);if(rows.length>501)fail('Import at most 500 guests at a time.');}
        });
        if(!rows.length||rows[0].join(',')!==columns.join(','))fail('Use these exact headers in the first worksheet: '+columns.join(','));
        if(rows.length<2)fail('Add at least one guest below the header row.');
        var csv=rows.map(function(row){return row.map(csvCell).join(',');}).join('\r\n');
        if(new TextEncoder().encode(csv).length>250000)fail('Guest content must be at most 250 KB. Split this workbook into smaller imports.');
        return csv;
    }
    window.DavvagGuestImport={fromXlsx:workbookCsv,columns:columns};
})();
