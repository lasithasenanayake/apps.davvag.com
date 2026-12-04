const {test}=require('node:test'),assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path');
const {JSDOM,VirtualConsole}=require('jsdom');
const app=path.resolve(__dirname,'..'),copy=v=>JSON.parse(JSON.stringify(v));
const settle=async()=>{for(let i=0;i<15;i++)await new Promise(setImmediate);};
const builtin={id:'wedding-v1',version:1,occasion:'wedding',custom:false,name:'Starter',html:'<article><h1>{{title}}</h1><p>{{start}}</p><h2>{{venue}}</h2><p>{{message}}</p>{{cover}}{{icon}}</article>[participation]',css:'.original{padding:12px}',heading:'Welcome',message:'Join us',design:{accent:'#264b42',background:'#f4f9f6',font:'serif',sections:['rsvp']}};
const legacy={...builtin,id:'custom-legacy',custom:true,name:'My HTML card',createdBy:'101',ownedByMe:true,inLibrary:true,active:true,visibility:'private'};
async function mount(t,screen='template-editor',query='',records=[legacy]){
    const errors=[],calls=[],navigations=[],downloads=[];
    const source=fs.readFileSync(path.join(app,'components',screen+'-view/partial.html'),'utf8');
    const dom=new JSDOM('<!doctype html><div id="app">'+source+'</div>',{url:'http://localhost/davvag-core/#/app/davvag-events/'+screen+query,runScripts:'outside-only',virtualConsole:new VirtualConsole().on('jsdomError',e=>errors.push(e.message))});
    const w=dom.window;t.after(()=>{if(w.app)w.app.$destroy();w.close();});w.confirm=()=>true;
    w.URL.createObjectURL=blob=>{downloads.push({blob});return 'blob:fixture';};w.URL.revokeObjectURL=()=>{};w.HTMLAnchorElement.prototype.click=function(){downloads.at(-1).name=this.download;};
    w.eval(fs.readFileSync(path.join(process.cwd(),'davvag-core/localhost/apps/dock/shell/soss-routes-vue/vue.min.js'),'utf8'));w.Vue.config.errorHandler=e=>errors.push(e.message);
    w.eval(fs.readFileSync(path.join(app,'components/event-style/events-ui.js'),'utf8'));
    const response=result=>({then(fn){fn({success:true,result});return {error(){}};}});
    const services={};for(const name of ['Session','TemplateWallet','SaveTemplate'])services[name]=input=>{
        calls.push({name,input:copy(input)});
        if(name==='Session')return response({actor:{id:'101',admin:false},csrf:'fixture',templates:[copy(builtin),...copy(records)],occasions:[{id:'wedding',label:'Wedding',active:true}],setup:{}});
        if(name==='TemplateWallet')return response({available:false,owned:[],usedTemplates:[]});
        return response({...copy(input),id:input.id||'custom-saved',version:(input.version||0)+1,ownedByMe:true,createdBy:'101',custom:true});
    };
    const e={getComponent:()=>({services}),getShellComponent:()=>({appNavigate:p=>navigations.push(p)})};w.DavvagEventsUI(e,screen);w.app=new w.Vue({...e.vue,el:'#app'});e.vue.onReady(w.app);await settle();
    return {w,d:e.vue.data,m:e.vue.methods,document:w.document,errors,calls,navigations,downloads,e};
}
test('Create and Edit navigate to their own editor page without expanding the library',async t=>{
    const h=await mount(t,'template-designer');
    [...h.document.querySelectorAll('button')].find(b=>b.textContent==='Create template').click();await settle();assert.equal(h.navigations.at(-1),'../template-editor');
    [...h.document.querySelectorAll('button')].find(b=>b.textContent==='Edit template').click();await settle();assert.equal(h.navigations.at(-1),'../template-editor?templateId=custom-legacy&templateVersion=1');assert.equal(h.document.querySelector('.de-visual-editor'),null);assert.deepEqual(h.errors,[]);
});
test('new greeting layout contains only editable greeting content and no compulsory event details',async t=>{
    const h=await mount(t);assert.ok(h.document.querySelector('.de-visual-layout'));assert.equal(h.document.querySelector('.de-event-grid'),null);
    h.m.applyCardPreset('greeting');await settle();assert.equal(h.d.templateForm.builder.kind,'greeting');assert.equal(h.d.templateForm.builder.blocks.some(b=>b.binding),false);assert.equal(h.d.designerCodes.length,0);assert.equal(h.document.querySelector('.de-card-canvas').textContent.includes('The Garden House'),false);
    const icon=h.d.templateForm.builder.blocks.find(b=>b.type==='icon');h.m.removeCardBlock(icon.id);h.d.templateForm.design.cover='data:image/png;base64,aGVsbG8=';
    const output=h.e.vue.computed.adminCardDocument();assert.equal(output.includes('<img '),false);assert.equal(output.includes('The Garden House'),false);assert.equal(output.includes('Guest greetings and memories'),false);assert.deepEqual(h.errors,[]);
});
test('blocks support inline text, adding event fields, reorder, duplicate, delete, undo and redo',async t=>{
    const h=await mount(t);h.m.applyCardPreset('blank');h.m.addCardBlock('text');const first=h.d.templateForm.builder.blocks[0];h.m.editBlockText({target:{textContent:'My personal wish'}},first);h.m.addCardBlock('heading');const second=h.d.templateForm.builder.blocks[1];
    h.m.moveCardBlock(second.id,-1);assert.equal(h.d.templateForm.builder.blocks[0].id,second.id);h.m.undoDesign();assert.equal(h.d.templateForm.builder.blocks[0].id,first.id);h.m.redoDesign();assert.equal(h.d.templateForm.builder.blocks[0].id,second.id);
    h.m.duplicateCardBlock(first.id);assert.equal(new Set(h.d.templateForm.builder.blocks.map(b=>b.id)).size,3);h.m.addCardBlock('text','venue');const field=h.d.templateForm.builder.blocks.at(-1);assert.equal(h.m.blockText(field),'The Garden House');h.m.removeCardBlock(field.id);assert.equal(h.e.vue.computed.adminCardDocument().includes('The Garden House'),false);
    const current=h.d.templateForm.builder.blocks;h.m.dragCardBlock({dataTransfer:{setData(){}}},current[0]);h.m.dropCardBlock({},current.at(-1));assert.notEqual(h.d.templateForm.builder.blocks[0].id,second.id);await settle();assert.deepEqual(h.errors,[]);
});
test('greeting document saves and reopens on its direct editor URL without creating an event',async t=>{
    const h=await mount(t);h.m.applyCardPreset('greeting');h.d.templateForm.name='Birthday wishes';h.d.templateForm.builder.blocks[1].text='Happy birthday, Maya!';await h.m.saveTemplate();await settle();
    const payload=h.calls.find(c=>c.name==='SaveTemplate').input;assert.equal(payload.builder.kind,'greeting');assert.match(payload.html,/Happy birthday, Maya!/);assert.equal(payload.html.includes('{{venue}}'),false);assert.equal(h.w.location.hash.includes('templateId=custom-saved'),true);assert.equal(h.calls.some(c=>c.name==='SaveEvent'),false);
    const reopened=await mount(t,'template-editor','?templateId=custom-saved&templateVersion=1',[copy(h.d.templateForm)]);assert.equal(reopened.d.templateForm.builder.blocks[1].text,'Happy birthday, Maya!');assert.equal(reopened.d.designerMode,'visual');assert.ok(reopened.document.querySelector('.de-card-canvas'));assert.deepEqual(h.errors,[]);assert.deepEqual(reopened.errors,[]);
});
test('legacy HTML is retained until conversion and individual date and venue blocks can then be removed',async t=>{
    const h=await mount(t,'template-editor','?templateId=custom-legacy&templateVersion=1');assert.equal(h.d.designerMode,'html');assert.equal(h.d.templateForm.html,legacy.html);assert.equal(h.d.templateForm.css,legacy.css);assert.ok(h.document.querySelector('.de-card-html-editor'));
    h.m.convertToVisual();await settle();assert.equal(h.d.designerMode,'visual');assert.ok(h.d.templateForm.builder.blocks.some(b=>b.binding==='venue'));for(const b of [...h.d.templateForm.builder.blocks])if(['start','venue'].includes(b.binding))h.m.removeCardBlock(b.id);
    await h.m.saveTemplate();const saved=h.calls.find(c=>c.name==='SaveTemplate').input;assert.equal(saved.html.includes('{{venue}}'),false);assert.equal(saved.html.includes('{{start}}'),false);assert.ok(h.document.querySelector('.de-visual-layout'));assert.deepEqual(h.errors,[]);
});
test('HTML download contains the authored greeting and no sample venue or date',async t=>{
    const h=await mount(t);h.m.applyCardPreset('greeting');h.d.templateForm.name='For Maya';h.d.templateForm.builder.blocks[1].text='Happy birthday, Maya!';h.m.exportCard();
    const file=h.downloads[0];const output=await new Promise(resolve=>{const reader=new h.w.FileReader();reader.onload=()=>resolve(reader.result);reader.readAsText(file.blob);});assert.equal(file.name,'For-Maya.html');assert.match(output,/Happy birthday, Maya!/);assert.equal(output.includes('The Garden House'),false);assert.equal(output.includes('Saturday, 12 June'),false);assert.match(output,/script-src &#39;none&#39;/);assert.deepEqual(h.errors,[]);
});
test('literal card text cannot become HTML, dynamic fields or guest activities',async t=>{
    const h=await mount(t);h.m.applyCardPreset('blank');h.m.addCardBlock('text');h.d.templateForm.builder.blocks[0].text='<script>alert(1)</script>{{venue}}[media]';const output=h.e.vue.computed.adminCardDocument();assert.match(output,/&lt;script&gt;/);assert.equal(output.includes('<script>'),false);assert.match(output,/&#123;&#123;venue&#125;&#125;/);assert.equal(output.includes('Photo and video sharing'),false);await settle();assert.deepEqual(h.errors,[]);
});
test('conversion and HTML mode can be undone without losing original markup',async t=>{
    const h=await mount(t,'template-editor','?templateId=custom-legacy&templateVersion=1');h.m.convertToVisual();h.m.undoDesign();assert.equal(h.d.designerMode,'html');assert.equal(h.d.templateForm.html,legacy.html);h.m.redoDesign();assert.equal(h.d.designerMode,'visual');h.m.enterHtmlMode();assert.equal(h.d.templateForm.builder,null);h.m.undoDesign();assert.ok(h.d.templateForm.builder);await settle();assert.deepEqual(h.errors,[]);
});
