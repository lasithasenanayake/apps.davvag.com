const {test}=require('node:test'),assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const {JSDOM,VirtualConsole}=require('jsdom');
const app=path.resolve(__dirname,'..'),fixtures=JSON.parse(fs.readFileSync(path.join(__dirname,'fixtures/fonts.json'),'utf8'));
const settle=async()=>{for(let i=0;i<15;i++)await new Promise(setImmediate);},copy=v=>JSON.parse(JSON.stringify(v));
const family='dv-'+crypto.createHash('sha256').update(Buffer.from(fixtures.woff2,'base64')).digest('hex').slice(0,24);
const fontId='font-'+'a'.repeat(32),asset={name:'Shared fixture',data:'data:font/woff2;base64,'+fixtures.woff2,format:'woff2',bytes:Buffer.from(fixtures.woff2,'base64').length,family,systemId:fontId};
const starter={id:'wedding-v1',version:1,occasion:'wedding',name:'Starter',custom:false,html:'<h1>{{title}}</h1>',css:'',design:{font:'serif',accent:'#264b42',background:'#ffffff',sections:[]}};
async function mount(t,screen='template-editor',admin=false,saved=null){
    const errors=[],calls=[],faces=[],downloads=[];
    const dom=new JSDOM('<!doctype html><div id="app">'+fs.readFileSync(path.join(app,'components',screen+'-view/partial.html'),'utf8')+'</div>',{url:'http://localhost/davvag-core/#/app/davvag-events/'+screen+(saved?'?templateId='+saved.id+'&templateVersion='+saved.version:''),runScripts:'outside-only',virtualConsole:new VirtualConsole().on('jsdomError',e=>errors.push(e.message))});
    const w=dom.window;t.after(()=>{if(w.app)w.app.$destroy();w.close();});w.confirm=()=>true;
    const liveFonts=new Set();w.document.fonts={add:f=>liveFonts.add(f),delete:f=>liveFonts.delete(f)};
    w.FontFace=class{constructor(name,source){this.family=name;this.source=source;faces.push(this);}load(){return w.rejectFont?Promise.reject(new Error('Unreadable font')):Promise.resolve(this);}};
    w.URL.createObjectURL=blob=>{downloads.push(blob);return 'blob:font-test';};w.URL.revokeObjectURL=()=>{};w.HTMLAnchorElement.prototype.click=function(){};
    w.eval(fs.readFileSync(path.join(process.cwd(),'davvag-core/localhost/apps/dock/shell/soss-routes-vue/vue.min.js'),'utf8'));w.Vue.config.errorHandler=e=>errors.push(e.message);
    w.eval(fs.readFileSync(path.join(app,'components/event-style/events-ui.js'),'utf8'));
    let settings={revision:0,occasions:[{id:'wedding',label:'Wedding',builtin:true,active:true}],fonts:[{id:fontId,name:asset.name,format:asset.format,bytes:asset.bytes,active:true}],google:{clientId:'fixture',clientSecret:'',hasSecret:false,keyReady:false,source:'environment'}};
    const response=result=>({then(fn){fn({success:true,result});return {error(){}};}}),services={};
    for(const name of ['Session','TemplateWallet','SaveTemplate','SystemFont','AdminSettings','SaveAdminSettings'])services[name]=input=>{
        calls.push({name,input:copy(input)});
        if(name==='Session')return response({actor:{id:'101',admin},csrf:'font-fixture',templates:[copy(starter),...(saved?[copy(saved)]:[])],occasions:settings.occasions,fonts:copy(settings.fonts),setup:{}});
        if(name==='TemplateWallet')return response({available:false,owned:[],usedTemplates:[]});
        if(name==='SystemFont')return response({font:copy(asset)});
        if(name==='SaveTemplate'){const out=copy(input);if(out.design.customFont)out.design.customFont.family=family;return response({...out,id:input.id||'custom-font-card',version:(input.version||0)+1,ownedByMe:true,createdBy:'101',custom:true});}
        if(name==='SaveAdminSettings'){
            settings.revision++;if(input.action==='upload')settings.fonts.push({id:'font-'+'b'.repeat(32),name:input.font.name,format:input.font.format,bytes:input.font.bytes,active:true});
            else settings.fonts=settings.fonts.map(f=>f.id===input.fontId?{...f,active:input.active}:f);
        }
        return response(copy(settings));
    };
    const e={getComponent:()=>({services}),getShellComponent:()=>null};w.DavvagEventsUI(e,screen);w.app=new w.Vue({...e.vue,el:'#app'});e.vue.onReady(w.app);await settle();
    return {w,d:e.vue.data,m:e.vue.methods,e,calls,errors,faces,liveFonts,downloads,document:w.document};
}
function fileEvent(h,format='woff2',name='My private font.woff2'){return {target:{files:[new h.w.File([Buffer.from(fixtures[format],'base64')],name)],value:'fixture'}};}
test('system fonts appear for creators and the selected font is embedded in canvas, preview and saved template',async t=>{
    const h=await mount(t);assert.ok([...h.document.querySelectorAll('optgroup option')].some(o=>o.textContent===asset.name));
    await h.m.selectCardFont('system:'+fontId,'template');await settle();assert.equal(h.d.templateForm.design.font,'custom');assert.equal(h.d.templateForm.design.customFont.systemId,fontId);assert.ok(h.liveFonts.size>0);assert.match(h.document.querySelector('.de-card-canvas').style.fontFamily,new RegExp(family));
    const preview=h.e.vue.computed.adminCardDocument();assert.ok(preview.includes('@font-face'));assert.ok(preview.includes(asset.data));assert.ok(preview.includes('font-src data:'));assert.equal(preview.includes('font-src https:'),false);
    await h.m.saveTemplate();assert.equal(h.calls.find(c=>c.name==='SaveTemplate').input.design.customFont.data,asset.data);assert.deepEqual(h.errors,[]);
});
test('a user font upload stays on the template, survives save/reopen, and is embedded in HTML downloads',async t=>{
    const h=await mount(t);await h.m.uploadCardFont(fileEvent(h),'template');await settle();assert.equal(h.d.templateForm.design.customFont.name,'My private font');assert.equal(h.calls.some(c=>c.name==='SaveAdminSettings'),false);assert.equal(h.d.systemFonts.length,1);
    await h.m.saveTemplate();const reopened=await mount(t,'template-editor',false,copy(h.d.templateForm));assert.equal(reopened.d.templateForm.design.customFont.data,asset.data);assert.ok(reopened.liveFonts.size>0);
    reopened.m.exportCard();const html=await new Promise(resolve=>{const r=new reopened.w.FileReader();r.onload=()=>resolve(r.result);r.readAsText(reopened.downloads[0]);});assert.ok(html.includes('@font-face'));assert.ok(html.includes(asset.data));assert.deepEqual(h.errors,[]);assert.deepEqual(reopened.errors,[]);
});
test('admin uploads and disables shared fonts independently of unsaved Google and occasion edits',async t=>{
    const h=await mount(t,'admin-settings',true);h.d.adminSettings.google.clientId='unsaved-id';h.d.customOccasions.push({id:'',label:'Unsaved occasion',active:true});await h.m.uploadCardFont(fileEvent(h),'system');h.d.systemFontName='New shared font';
    assert.equal(h.calls.some(c=>c.name==='SaveAdminSettings'),false);await h.m.saveSystemFont();await settle();const upload=h.calls.find(c=>c.name==='SaveAdminSettings').input;assert.equal(upload.section,'fonts');assert.equal(upload.action,'upload');assert.equal(upload.csrf,'font-fixture');assert.equal(upload.font.name,'New shared font');assert.equal(h.d.adminSettings.revision,1);assert.equal(h.d.adminSettings.google.clientId,'unsaved-id');assert.equal(h.d.customOccasions[0].label,'Unsaved occasion');assert.equal(h.d.pendingSystemFont,null);
    await h.m.toggleSystemFont(h.d.adminSettings.fonts[0]);await settle();assert.equal(h.d.systemFonts.some(f=>f.id===fontId),false);assert.equal(h.d.adminSettings.fonts[0].active,false);assert.deepEqual(h.errors,[]);
});
test('invalid extensions, oversized files, signature mismatches and browser decoder failures do not attach a font',async t=>{
    const h=await mount(t);
    await h.m.uploadCardFont(fileEvent(h,'woff2','bad.svg'),'template');assert.match(h.d.error,/TTF, OTF/);
    await h.m.uploadCardFont({target:{files:[new h.w.File([Buffer.alloc(262145)],'huge.ttf')],value:''}},'template');assert.match(h.d.error,/256 KB/);
    await h.m.uploadCardFont(fileEvent(h,'ttf','wrong.woff2'),'template');assert.match(h.d.error,/do not match/);
    h.w.rejectFont=true;await h.m.uploadCardFont(fileEvent(h),'template');assert.match(h.d.error,/could not be loaded/);assert.equal(h.d.templateForm.design.customFont,null);assert.equal(h.d.fontBusy,false);assert.deepEqual(h.errors,[]);
});
test('removing or switching an attached font updates the renderer and can be undone',async t=>{
    const h=await mount(t);await h.m.uploadCardFont(fileEvent(h),'template');await settle();await h.m.selectCardFont('sans','template');assert.equal(h.e.vue.computed.adminCardDocument().includes('@font-face'),false);assert.ok(h.d.templateForm.design.customFont);
    h.m.removeCardFont();assert.equal(h.d.templateForm.design.customFont,null);h.m.undoDesign();assert.ok(h.d.templateForm.design.customFont);await h.m.selectCardFont('custom','template');assert.equal(h.e.vue.computed.adminCardDocument().includes('@font-face'),true);await settle();assert.deepEqual(h.errors,[]);
});
test('non-admin direct settings routes do not expose system font upload controls',async t=>{
    const h=await mount(t,'admin-settings',false);assert.equal(h.document.querySelector('.de-system-fonts'),null);assert.equal(h.calls.some(c=>c.name==='AdminSettings'),false);assert.match(h.d.error,/Only system administrators/);assert.deepEqual(h.errors,[]);
});
