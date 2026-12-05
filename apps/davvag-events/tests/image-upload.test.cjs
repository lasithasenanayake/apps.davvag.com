const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm'),crypto=require('node:crypto');
const app=path.resolve(__dirname,'..');
const oldImage='data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jN1sAAAAASUVORK5CYII=';
function fixture(options={}){
 const encoded=[],drawn=[],posted=[];let reads=0,fillCalls=0;
 const context={drawImage(image,x,y,width,height){drawn.push({image,x,y,width,height});},fillRect(){fillCalls++;}};
 const document={getElementById(){return null;},querySelector(){return null;},createElement(tag){assert.equal(tag,'canvas');return {width:0,height:0,getContext(){return options.noCanvas?null:context;},toDataURL(type,quality){encoded.push({type,quality,width:this.width,height:this.height});if(options.badEncoder)return 'data:,';const format=options.pngFallback?'png':'webp';const amount=options.constantSize||Math.ceil(this.width*this.height*(options.pngFallback?4:0.8+quality));return 'data:image/'+format+';base64,'+'A'.repeat(Math.ceil(amount/4)*4);}};}};
 class Reader {readAsDataURL(){reads++;queueMicrotask(()=>{if(options.readFail){this.onerror();return;}this.result=oldImage;this.onload();});}}
 class Image {constructor(){this.width=this.naturalWidth=options.width??4000;this.height=this.naturalHeight=options.height??3000;}set src(value){this.value=value;queueMicrotask(()=>options.decodeFail?this.onerror():this.onload());}}
 const sandbox={window:{},document,FileReader:Reader,Image,location:{hash:'#/app/davvag-events/template-editor',pathname:'/davvag-core/admin',search:''},history:{replaceState(){}},URLSearchParams,Uint8Array,crypto:crypto.webcrypto,Intl,setTimeout,clearTimeout,console};vm.createContext(sandbox);
 vm.runInContext(fs.readFileSync(path.join(app,'components/event-style/card-art.js'),'utf8'),sandbox);vm.runInContext(fs.readFileSync(path.join(app,'components/event-style/events-ui.js'),'utf8'),sandbox);
 const e={getComponent(){return {services:{SaveTemplate(input){posted.push(input);const chain={then(fn){fn({success:true,result:{...input,id:'custom-fixture',version:2}});return chain;},error(){return chain;}};return chain;}}};}};sandbox.window.DavvagEventsUI(e,'template-editor');
 const d=e.vue.data,m=e.vue.methods;d.session={actor:{id:'101'},csrf:'fixture'};d.templateForm={id:'custom-fixture',version:1,name:'Fictional image card',occasion:'all',html:'<article>{{cover}}</article>',css:'',visibility:'private',priceCredits:0,active:true,builder:null,design:{accent:'#264b42',background:'#ffffff',font:'serif',cover:oldImage,backgroundImage:'',iconImage:'',sections:[]}};d.form={design:{cover:oldImage}};
 const input=(type='image/png',size=500000)=>({target:{files:[{name:'detailed.png',type,size}],value:'selected-file'}});
 return {d,m,encoded,drawn,posted,input,Art:sandbox.window.DavvagCardArt,get reads(){return reads;},get fillCalls(){return fillCalls;}};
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
