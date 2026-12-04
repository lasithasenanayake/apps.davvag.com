const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path');
const {JSDOM,VirtualConsole}=require('jsdom');
const app=path.resolve(__dirname,'..');
const settle=async()=>{for(let i=0;i<15;i++)await new Promise(setImmediate);};
async function mount(t,screen,admin=true,keyReady=true){
    const errors=[],calls=[],navigations=[];
    const source=fs.readFileSync(path.join(app,'components',screen+'-view/partial.html'),'utf8');
    const dom=new JSDOM('<!doctype html><div id="app">'+source+'</div>',{url:'http://localhost/davvag-core/#/app/davvag-events/'+screen,runScripts:'outside-only',virtualConsole:new VirtualConsole().on('jsdomError',e=>errors.push(e.message))});
    const w=dom.window;t.after(()=>{if(w.app)w.app.$destroy();w.close();});
    w.eval(fs.readFileSync(path.join(process.cwd(),'davvag-core/localhost/apps/dock/shell/soss-routes-vue/vue.min.js'),'utf8'));
    w.Vue.config.errorHandler=e=>errors.push(e.message);
    w.eval(fs.readFileSync(path.join(app,'components/event-style/events-ui.js'),'utf8'));
    const occasions=[{id:'wedding',label:'Wedding',active:true,builtin:true},{id:'anniversary',label:'Anniversary',active:true,builtin:false},{id:'retired',label:'Retired occasion',active:false,builtin:false}];
    let settings={revision:2,occasions,google:{clientId:'fixture.apps.googleusercontent.com',clientSecret:'',hasSecret:true,redirectUri:'http://localhost/davvag-core/components/davvag-events/oauth/service/Callback',expectedRedirectUri:'http://localhost/davvag-core/components/davvag-events/oauth/service/Callback',source:'admin',configured:keyReady,keyReady,keyMessage:'Configure DAVVAG_EVENTS_KEY_FILE outside the public web directory.'}};
    const template={id:'wedding-v1',version:1,occasion:'wedding',name:'Wedding',heading:'Welcome',message:'Join us',html:'<article><h1>{{title}}</h1></article>',css:'',design:{accent:'#264b42',background:'#f4f9f6',font:'serif',sections:[]}};
    const response=result=>({then(fn){fn({success:true,result});return {error(){}};}});
    const services={};
    for(const name of ['Session','AdminSettings','SaveAdminSettings','ListEvents','TemplateWallet'])services[name]=input=>{
        calls.push({name,input:JSON.parse(JSON.stringify(input))});
        if(name==='Session')return response({actor:{id:'101',admin},csrf:'fixture-csrf',templates:[template],occasions,setup:{},timezones:['UTC']});
        if(name==='ListEvents')return response({events:[],nextOffset:null});
        if(name==='TemplateWallet')return response({available:false,owned:[],usedTemplates:[]});
        if(name==='SaveAdminSettings')settings={...settings,revision:settings.revision+1,...(input.section==='google'?{google:{...settings.google,...input.google,clientSecret:'',hasSecret:true}}:{occasions:occasions.filter(o=>o.builtin).concat(input.occasions.map((o,i)=>({...o,id:o.id||'saved-'+i})))} )};
        return response(JSON.parse(JSON.stringify(settings)));
    };
    const e={getComponent:()=>({services}),getShellComponent:()=>({appNavigate:route=>navigations.push(route)})};
    w.DavvagEventsUI(e,screen);w.app=new w.Vue({...e.vue,el:'#app'});e.vue.onReady(w.app);await settle();
    return {w,d:e.vue.data,m:e.vue.methods,document:w.document,errors,calls,navigations};
}
test('admin page loads global settings without an event and saves credentials without retaining the entered secret',async t=>{
    const h=await mount(t,'admin-settings');
    assert.equal(h.document.querySelector('.de-event-grid'),null);
    assert.match(h.document.body.textContent,/Google Drive API/);
    assert.equal(h.document.querySelector('input[type=password]').value,'');
    h.d.adminSettings.google.clientSecret='new-secret-fixture';
    h.d.customOccasions[0].label='Unsaved anniversary edit';
    await h.m.saveGoogleSettings();await settle();
    const request=h.calls.find(c=>c.name==='SaveAdminSettings');
    assert.equal(request.input.google.clientSecret,'new-secret-fixture');assert.equal(request.input.revision,2);assert.equal(request.input.csrf,'fixture-csrf');
    assert.equal(h.d.adminSettings.google.clientSecret,'');assert.equal(h.d.adminSettings.revision,3);assert.equal(h.d.customOccasions[0].label,'Unsaved anniversary edit');assert.deepEqual(h.errors,[]);
});
test('custom occasions add, reject duplicates, save, and preserve unsaved Google edits',async t=>{
    const h=await mount(t,'admin-settings');h.d.newOccasion='  Anniversary  ';h.m.addOccasion();assert.match(h.d.error,/already exists/);assert.equal(h.d.customOccasions.length,2);
    h.d.adminSettings.google.clientId='unsaved.apps.googleusercontent.com';h.d.newOccasion='Graduation';await h.m.saveOccasions();await settle();
    const request=h.calls.find(c=>c.name==='SaveAdminSettings');assert.equal(request.input.section,'occasions');assert.equal(request.input.occasions.at(-1).label,'Graduation');assert.equal(request.input.google,undefined);
    assert.equal(h.d.occasions.at(-1).label,'Graduation');assert.equal(h.d.customOccasions.at(-1).id,'saved-2');assert.equal(h.d.adminSettings.google.clientId,'unsaved.apps.googleusercontent.com');assert.deepEqual(h.errors,[]);
});
test('non-admin users have no admin entry point and cannot load the direct settings route',async t=>{
    const dashboard=await mount(t,'dashboard',false);assert.equal([...dashboard.document.querySelectorAll('button')].some(b=>b.textContent==='Admin settings'),false);
    const direct=await mount(t,'admin-settings',false);assert.equal(direct.calls.some(c=>c.name==='AdminSettings'),false);assert.match(direct.d.error,/Only system administrators/);assert.equal(direct.document.querySelector('.de-admin-settings'),null);assert.deepEqual(direct.errors,[]);
});
test('missing encryption key disables Google save while custom occasion save remains available',async t=>{
    const h=await mount(t,'admin-settings',true,false);const buttons=[...h.document.querySelectorAll('button[type=submit]')];assert.equal(buttons.length,3);assert.equal(buttons[0].disabled,true);assert.equal(buttons[1].disabled,false);assert.equal(buttons[2].disabled,true);assert.match(h.document.body.textContent,/DAVVAG_EVENTS_KEY_FILE/);assert.deepEqual(h.errors,[]);
});
test('custom occasions appear in the event editor and template designer; disabled occasions are hidden',async t=>{
    for(const screen of ['editor','template-editor']){
        const h=await mount(t,screen);if(screen==='template-editor'){await settle();}
        const occasionSelect=[...h.document.querySelectorAll('label')].find(l=>l.textContent.startsWith('Occasion')&&l.querySelector('select')).querySelector('select');
        const labels=[...occasionSelect.options].map(o=>o.textContent);assert.ok(labels.includes('Anniversary'));assert.equal(labels.includes('Retired occasion'),false);assert.deepEqual(h.errors,[]);
    }
});
