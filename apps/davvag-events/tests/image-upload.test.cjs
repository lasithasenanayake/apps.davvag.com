const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm'),crypto=require('node:crypto');
const app=path.resolve(__dirname,'..');
const oldImage='data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jN1sAAAAASUVORK5CYII=';
function fixture(options={}){
 const encoded=[],drawn=[],posted=[],downloads=[],pickerCalls=[],readTypes=[];let reads=0,fillCalls=0,selectAsset,closed=0;
 const context={drawImage(image,x,y,width,height){drawn.push({image,x,y,width,height});},fillRect(){fillCalls++;}};
 const document={removeEventListener(){},getElementById(){return null;},querySelector(){return null;},createElement(tag){assert.equal(tag,'canvas');return {width:0,height:0,getContext(){return options.noCanvas?null:context;},toDataURL(type,quality){encoded.push({type,quality,width:this.width,height:this.height});if(options.badEncoder)return 'data:,';const format=options.pngFallback?'png':'webp';const amount=options.constantSize||Math.ceil(this.width*this.height*(options.pngFallback?4:0.8+quality));return 'data:image/'+format+';base64,'+'A'.repeat(Math.ceil(amount/4)*4);}};}};
 class Reader {readAsDataURL(file){reads++;readTypes.push(file.type);queueMicrotask(()=>{if(options.readFail){this.onerror();return;}this.result=oldImage;this.onload();});}}
 class Image {constructor(){this.width=this.naturalWidth=options.width??4000;this.height=this.naturalHeight=options.height??3000;}set src(value){this.value=value;queueMicrotask(()=>options.decodeFail?this.onerror():this.onload());}}
 const sandbox={window:{},document,FileReader:Reader,Image,location:{origin:'http://localhost',href:'http://localhost/davvag-core/admin',hash:'#/app/davvag-events/template-editor',pathname:'/davvag-core/admin',search:''},history:{replaceState(){}},URL,URLSearchParams,Uint8Array,crypto:crypto.webcrypto,Intl,setTimeout,clearTimeout,console,
 fetch:async(url,init)=>{downloads.push({url,init});if(options.fetchFail)throw Error('Network unavailable');if(options.downloadWait)await options.downloadWait;return {ok:!options.denied,headers:{get(){return options.contentLength||'';}},blob:async()=>({size:options.blobSize??15000000,type:options.blobType||'image/png'})};}};vm.createContext(sandbox);
 vm.runInContext(fs.readFileSync(path.join(app,'components/event-style/card-art.js'),'utf8'),sandbox);vm.runInContext(fs.readFileSync(path.join(app,'components/event-style/events-ui.js'),'utf8'),sandbox);
 const e={getComponent(){return {services:{SaveTemplate(input){posted.push(input);const chain={then(fn){fn({success:true,result:{...input,id:'custom-fixture',version:2}});return chain;},error(){return chain;}};return chain;}}};}};sandbox.window.DavvagEventsUI(e,'template-editor');
 e.getAppComponent=(app,name,callback)=>{pickerCalls.push({app,name});callback(options.unavailable?null:{open:async(config,selected)=>{if(options.openFail)throw Error('Picker unavailable');selectAsset=selected;return {close(){closed++;}};}});};
 const d=e.vue.data,m=e.vue.methods;d.session={actor:{id:'101'},csrf:'fixture'};d.templateForm={id:'custom-fixture',version:1,name:'Fictional image card',occasion:'all',html:'<article>{{cover}}</article>',css:'',visibility:'private',priceCredits:0,active:true,builder:null,design:{accent:'#264b42',background:'#ffffff',font:'serif',cover:oldImage,backgroundImage:'',iconImage:'',sections:[]}};d.form={design:{cover:oldImage}};
 const input=(type='image/png',size=500000)=>({target:{files:[{name:'detailed.png',type,size}],value:'selected-file'}});
 return {d,m,encoded,drawn,posted,input,downloads,pickerCalls,readTypes,Art:sandbox.window.DavvagCardArt,destroy:e.vue.beforeDestroy,
 select:asset=>selectAsset({id:5,title:'Library illustration',mimeType:options.blobType||'image/png',downloadUrl:'http://localhost/davvag-core/components/asset-library/api/service/Download?id=5',...asset}),
 get closed(){return closed;},get reads(){return reads;},get fillCalls(){return fillCalls;}};
}
test('detailed images that exceed the limit at every quality are resized automatically and remain saveable',async()=>{
 const h=fixture(),event=h.input();const promise=h.m.uploadCardImage(event,'template','cover');assert.equal(h.d.imageBusy,true);assert.equal(event.target.value,'');await promise;
 assert.equal(h.d.error,'');assert.equal(h.d.imageBusy,false);assert.ok(h.encoded.filter(e=>e.width===900).length===4);assert.ok(h.encoded.some(e=>e.width<900));assert.ok(h.d.templateForm.design.cover.length<=100000);assert.match(h.d.notice,/optimized/);
 for(const item of h.drawn)assert.ok(Math.abs(item.width/item.height-4/3)<0.02);
 await h.m.saveTemplate();assert.equal(h.posted.length,1);assert.equal(h.posted[0].design.cover,h.d.templateForm.design.cover);assert.ok(h.posted[0].design.cover.length<=100000);
});
test('small images retain their original dimensions and the highest attempted quality',async()=>{
 const h=fixture({width:120,height:80});await h.m.uploadCardImage(h.input(),'template','cover');assert.equal(h.encoded.length,1);assert.equal(h.encoded[0].width,120);assert.equal(h.encoded[0].height,80);assert.equal(h.encoded[0].quality,0.85);assert.equal(h.d.error,'');
});
test('browsers that fall back to PNG resize without repeatedly lowering ineffective quality or flattening transparency',async()=>{
 const h=fixture({pngFallback:true});await h.m.uploadCardImage(h.input(),'template','backgroundImage');assert.equal(h.d.error,'');assert.match(h.d.templateForm.design.backgroundImage,/^data:image\/png;base64,/);assert.ok(h.d.templateForm.design.backgroundImage.length<=100000);assert.equal(new Set(h.encoded.map(e=>e.width+'x'+e.height)).size,h.encoded.length);assert.equal(h.fillCalls,0);assert.equal(h.d.templateForm.design.cover,oldImage);
});
test('thumbnail, icon, event and canvas image uploads use the same adaptive size limit',async()=>{
 const h=fixture();for(const [target,key] of [['template','thumbnail'],['template','iconImage'],['event','cover']]){await h.m.uploadCardImage(h.input('image/jpeg'),target,key);const value=key==='thumbnail'?h.d.templateForm.thumbnail:(target==='event'?h.d.form.design:h.d.templateForm.design)[key];assert.ok(value.length<=100000);assert.equal(h.d.error,'');}
 h.d.templateForm.builder=h.Art.blank();const node=h.Art.create('image',h.d.templateForm.builder.canvas);h.d.templateForm.builder.nodes.push(node);await h.m.uploadCardImage(h.input(),'art',node.id);assert.ok(node.props.href.length<=100000);assert.equal(h.d.error,'');
});
test('invalid, oversized, unreadable and undecodable images leave the saved image intact and release loading state',async()=>{
 const invalid=fixture();await invalid.m.uploadCardImage(invalid.input('image/svg+xml'),'template','cover');assert.equal(invalid.reads,0);assert.equal(invalid.d.templateForm.design.cover,oldImage);await invalid.m.uploadCardImage(invalid.input('image/png',10000001),'template','cover');assert.equal(invalid.reads,0);
 for(const options of [{readFail:true},{decodeFail:true},{noCanvas:true},{badEncoder:true},{width:0,height:0}]){const h=fixture(options);await h.m.uploadCardImage(h.input(),'template','cover');assert.ok(h.d.error);assert.equal(h.d.templateForm.design.cover,oldImage);assert.equal(h.d.imageBusy,false);}
});
test('concurrent selections do not overwrite an upload already being prepared; encoding failures terminate',async()=>{
 const h=fixture();const first=h.m.uploadCardImage(h.input(),'template','cover');await h.m.uploadCardImage(h.input(),'template','backgroundImage');await first;assert.equal(h.reads,1);assert.equal(h.d.templateForm.design.backgroundImage,'');
 const failure=fixture({constantSize:100004});await failure.m.uploadCardImage(failure.input(),'template','cover');assert.ok(failure.encoded.length<=128);assert.equal(failure.d.imageBusy,false);assert.match(failure.d.error,/could not prepare/);assert.equal(failure.d.templateForm.design.cover,oldImage);
});

test('library selection delegates acquisition to the shared picker and embeds the authorized original for save/export',async()=>{
 const h=fixture();await h.m.chooseLibraryImage('template','cover');assert.deepEqual(h.pickerCalls,[{app:'asset-library',name:'asset-picker'}]);
 assert.equal(h.downloads.length,0);assert.equal(h.d.templateForm.design.cover,oldImage); // Browsing/cancellation spends nothing and changes nothing.
 await h.select();assert.equal(h.downloads.length,1);assert.match(h.downloads[0].url,/\/Download\?id=5$/);assert.equal(h.downloads[0].init.credentials,'same-origin');assert.equal(h.downloads[0].init.redirect,'error');
 assert.equal(h.d.error,'');assert.equal(h.d.imageBusy,false);assert.ok(h.d.templateForm.design.cover.length<=100000);assert.match(h.d.templateForm.design.cover,/^data:image\/webp;base64,/);
 h.m.undoDesign();assert.equal(h.d.templateForm.design.cover,oldImage);h.m.redoDesign();assert.match(h.d.templateForm.design.cover,/^data:image\/webp/);
 await h.m.saveTemplate();assert.equal(h.posted[0].design.cover,h.d.templateForm.design.cover);assert.equal(JSON.stringify(h.posted[0]).includes('/Download'),false);
});
test('SVG library originals are rasterized into transparent embedded card images',async()=>{
 const h=fixture({blobType:'image/svg+xml',pngFallback:true});await h.m.chooseLibraryImage('template','backgroundImage');await h.select();
 assert.deepEqual(h.readTypes,['image/svg+xml']);assert.match(h.d.templateForm.design.backgroundImage,/^data:image\/png;base64,/);assert.ok(h.d.templateForm.design.backgroundImage.length<=100000);assert.equal(h.fillCalls,0);assert.match(h.d.notice,/SVG was converted/);assert.equal(h.d.error,'');
});
test('the same library picker supports thumbnail, icon and greeting/event images',async()=>{
 for(const [target,key] of [['template','thumbnail'],['template','iconImage'],['event','cover'],['event','backgroundImage'],['event','iconImage']]){
  const h=fixture();await h.m.chooseLibraryImage(target,key);await h.select();const value=key==='thumbnail'?h.d.templateForm.thumbnail:(target==='event'?h.d.form.design:h.d.templateForm.design)[key];assert.match(value,/^data:image\/webp;base64,/);assert.equal(h.d.error,'');
 }
});
test('adding and replacing canvas images is atomic and supports undo and redo',async()=>{
 const h=fixture();h.d.templateForm.builder=h.Art.blank();await h.m.chooseLibraryImage('art');assert.equal(h.d.templateForm.builder.nodes.length,0);await h.select();
 assert.equal(h.d.error,'');let node=h.d.templateForm.builder.nodes[0];assert.equal(node.tag,'image');assert.match(node.props.href,/^data:image\/webp/);assert.equal(node.label,'Library illustration');
 h.m.undoDesign();assert.equal(h.d.templateForm.builder.nodes.length,0);h.m.redoDesign();node=h.d.templateForm.builder.nodes[0];const previous=node.props.href;h.encoded.length=0;
 await h.m.chooseLibraryImage('art',node.id);await h.select();assert.equal(h.d.templateForm.builder.nodes.length,1);assert.equal(h.d.error,'');h.m.undoDesign();assert.equal(h.d.templateForm.builder.nodes[0].props.href,previous);
});
test('unavailable picker, denied purchase/download, invalid files and decode errors leave existing images intact',async()=>{
 for(const options of [{unavailable:true},{openFail:true},{denied:true},{fetchFail:true},{blobType:'application/json'},{blobSize:20971521},{blobSize:0},{contentLength:'20971521'},{decodeFail:true},{readFail:true},{badEncoder:true}]){
  const h=fixture(options);await h.m.chooseLibraryImage('template','cover');if(!options.unavailable&&!options.openFail)await h.select();assert.ok(h.d.error,JSON.stringify(options));assert.equal(h.d.templateForm.design.cover,oldImage);assert.equal(h.d.imageBusy,false);assert.equal(h.d.libraryLoading,false);
 }
 const h=fixture();await h.m.chooseLibraryImage('art');await h.select();assert.ok(h.d.error);assert.equal(h.d.templateForm.builder,null);
});
test('failed imports do not add placeholder artwork or overwrite locked/replaced documents',async()=>{
 const failed=fixture({decodeFail:true});failed.d.templateForm.builder=failed.Art.blank();await failed.m.chooseLibraryImage('art');await failed.select();assert.equal(failed.d.templateForm.builder.nodes.length,0);
 const locked=fixture();locked.d.templateForm.builder=locked.Art.blank();const node=locked.Art.create('image',locked.d.templateForm.builder.canvas);node.locked=true;locked.d.templateForm.builder.nodes.push(node);const before=node.props.href;await locked.m.chooseLibraryImage('art',node.id);await locked.select();assert.equal(node.props.href,before);assert.match(locked.d.error,/unlocked/);
 let finish;const changed=fixture({downloadWait:new Promise(resolve=>{finish=resolve;})});await changed.m.chooseLibraryImage('template','cover');const task=changed.select();changed.d.templateForm={...changed.d.templateForm};finish();await task;assert.equal(changed.d.templateForm.design.cover,oldImage);assert.match(changed.d.error,/card changed/);
});
test('only same-origin original download links and matching image MIME types are accepted',async()=>{
 for(const downloadUrl of ['https://example.com/asset.png','http://localhost/davvag-core/components/asset-library/api/service/Preview?id=5']){
  const h=fixture();await h.m.chooseLibraryImage('template','cover');await h.select({downloadUrl});assert.equal(h.downloads.length,0);assert.equal(h.d.templateForm.design.cover,oldImage);assert.match(h.d.error,/invalid download/);
 }
 const h=fixture();await h.m.chooseLibraryImage('template','cover');await h.select({mimeType:'image/svg+xml'});assert.equal(h.reads,0);assert.ok(h.d.error);
});
test('concurrent imports are ignored and destroying the editor closes its picker and discards pending images',async()=>{
 let finish;const h=fixture({downloadWait:new Promise(resolve=>{finish=resolve;})});await h.m.chooseLibraryImage('template','cover');const task=h.select();await h.select();await h.m.chooseLibraryImage('template','iconImage');assert.equal(h.pickerCalls.length,1);
 h.destroy();assert.equal(h.closed,1);finish();await task;assert.equal(h.d.templateForm.design.cover,oldImage);assert.equal(h.d.imageBusy,false);
});
