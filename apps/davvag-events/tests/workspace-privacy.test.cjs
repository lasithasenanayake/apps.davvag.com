const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path');
const {JSDOM,VirtualConsole}=require('jsdom');
const root=path.resolve(__dirname,'..');
const framework=process.cwd();
const settle=async()=>{for(let i=0;i<15;i++)await new Promise(setImmediate);};
const ownId='11111111111111111111111111111111';
async function mount(t,screen,query=''){
    const errors=[],calls=[],navigations=[];
    const source=fs.readFileSync(path.join(root,'components',screen+'-view/partial.html'),'utf8');
    const dom=new JSDOM('<!doctype html><html><body><div id="app">'+source+'</div></body></html>',{url:'http://localhost/davvag-core/#/app/davvag-events/'+screen+query,runScripts:'outside-only',virtualConsole:new VirtualConsole().on('jsdomError',e=>errors.push(e.message))});
    const w=dom.window;t.after(()=>{if(w.app)w.app.$destroy();w.close();});
    w.eval(fs.readFileSync(path.join(framework,'davvag-core/localhost/apps/dock/shell/soss-routes-vue/vue.min.js'),'utf8'));
    w.Vue.config.errorHandler=e=>errors.push(e.message);
    w.eval(fs.readFileSync(path.join(root,'components/event-style/events-ui.js'),'utf8'));
    const builtin={id:'wedding-v1',version:1,name:'Used starter',occasion:'wedding',custom:false,heading:'Welcome',message:'Join us',html:'<article><h1>{{title}}</h1></article>',css:'',design:{accent:'#264b42',background:'#f4f9f6',font:'serif',sections:['rsvp']}};
    const mine={...builtin,id:'custom-mine',custom:true,name:'My original',createdBy:'101',ownedByMe:true,inLibrary:true,visibility:'private',privateOnly:false,active:true};
    const bought={...builtin,id:'custom-bought',custom:true,name:'Purchased garden',createdBy:'202',priceCredits:25,visibility:'market',active:true};
    const unrelated={...builtin,id:'custom-unrelated',custom:true,name:'Other user design',createdBy:'303',visibility:'market',active:true};
    const copy={...mine,id:'custom-copy',name:'My private copy',privateOnly:true,sourceTemplateId:bought.id,sourceTemplateVersion:1};
    const templates=[builtin,mine,bought,unrelated,copy];
    const event={id:ownId,role:'owner',revision:1,status:'draft',draft:{occasion:'wedding',timezone:'UTC',start:'2027-06-12T17:30:00Z',end:'2027-06-12T21:30:00Z',rsvpDeadline:null,title:'My private gathering',venue:'Garden',design:builtin.design,modules:{},windows:{},agenda:[],templateId:builtin.id,templateVersion:1,templateSnapshot:builtin},summary:{title:'My private gathering',rsvp:{Attending:0},parties:0,remaining:20,seated:0,checkins:0,pendingGreetings:0},orders:[],members:[],checkins:[]};
    const response=result=>({then(resolve){resolve(result);return{error(){}};}});
    const services={};
    for(const name of ['Session','TemplateWallet','ListEvents','Event','SaveEvent','SaveTemplate'])services[name]=input=>{
        calls.push({name,input});
        if(name==='Session')return response({success:true,result:{actor:{id:'101',admin:false},csrf:'fixture',templates,setup:{},timezones:['UTC']}});
        if(name==='TemplateWallet')return response({success:true,result:{available:true,balance:100,owned:[bought.id],usedTemplates:[{...builtin,inLibrary:true,visibility:'private',privateOnly:true}]}});
        if(name==='ListEvents')return response({success:true,result:{events:[],nextOffset:null}});
        if(name==='Event')return response(input.eventId===ownId?{success:true,result:event}:{success:false,result:{message:'You do not have access to this event operation.'}});
        if(name==='SaveEvent')return response({success:true,result:{...event,draft:{...event.draft,...input}}});
        return response({success:true,result:{...input,id:input.id||'custom-saved-copy',version:(input.version||0)+1,createdBy:'101',ownedByMe:true,inLibrary:true}});
    };
    const e={getComponent:()=>({services}),getShellComponent:()=>({appNavigate:route=>navigations.push(route)})};
    w.DavvagEventsUI(e,screen);w.app=new w.Vue(Object.assign({},e.vue,{el:'#app'}));e.vue.onReady(w.app);await settle();
    return {w,document:w.document,e,d:e.vue.data,m:e.vue.methods,calls,navigations,errors,templates,bought,mine,copy,unrelated};
}
test('global dashboard and new-event form have no branded header or event actions',async t=>{
    for(const screen of ['dashboard','editor']){const h=await mount(t,screen);assert.equal(h.document.querySelector('.de-topbar'),null);assert.equal(h.document.querySelector('.de-tabs'),null);assert.deepEqual(h.errors,[]);}
});
test('saving a new event immediately exposes its owner workspace actions',async t=>{
    const h=await mount(t,'editor');assert.equal(h.document.querySelector('.de-tabs'),null);await h.m.saveEvent();await settle();assert.equal(h.document.querySelectorAll('.de-tabs button').length,11);assert.match(h.w.location.hash,/eventId=11111111111111111111111111111111/);assert.equal(h.document.querySelector('.de-topbar'),null);assert.deepEqual(h.errors,[]);
});
test('opening an owned event loads its actions while another event ID cannot expose them',async t=>{
    const own=await mount(t,'editor','?eventId='+ownId);assert.ok(own.document.querySelector('.de-tabs'));own.m.navigate('dashboard','');assert.equal(own.navigations.at(-1),'../dashboard');
    const other=await mount(t,'editor','?eventId=22222222222222222222222222222222');assert.equal(other.document.querySelector('.de-tabs'),null);assert.equal(other.d.event,null);assert.match(other.document.querySelector('.de-error').textContent,/do not have access/);assert.deepEqual(other.errors,[]);
});
test('event dashboard remains scoped to the selected event',async t=>{
    const h=await mount(t,'dashboard','?eventId='+ownId);assert.ok(h.document.querySelector('.de-tabs'));assert.equal(h.document.querySelector('.de-event-grid'),null);assert.equal(h.calls.some(c=>c.name==='ListEvents'),false);assert.match(h.document.body.textContent,/Invite guests/);assert.deepEqual(h.errors,[]);
});
test('personal designer lists created, purchased and used designs without unrelated market designs',async t=>{
    const h=await mount(t,'template-designer');const names=[...h.document.querySelectorAll('.de-studio-tile strong')].map(el=>el.textContent);assert.deepEqual(names.sort(),['My original','My private copy','Purchased garden','Used starter'].sort());assert.equal(h.document.querySelector('.de-tabs'),null);h.m.inspectTemplate(h.unrelated);assert.equal(h.d.templateBuilderOpen,false);assert.match(h.d.error,/created, used/);assert.deepEqual(h.errors,[]);
});
test('purchased edits create private copies and cannot offer or submit a market publication',async t=>{
    const h=await mount(t,'template-editor','?templateId=custom-bought&templateVersion=1');await settle();assert.deepEqual(h.errors,[]);assert.equal(h.d.templateForm.id,null);assert.equal(h.d.templateForm.sourceTemplateId,h.bought.id);assert.equal(h.d.templateForm.privateOnly,true);assert.equal(h.document.body.textContent.includes('Publish my original design'),false);assert.match(h.document.body.textContent,/cannot be published or sold/);
    h.d.templateForm.visibility='market';h.d.templateForm.priceCredits=999;await h.m.saveTemplate();await settle();const payload=h.calls.find(c=>c.name==='SaveTemplate').input;assert.equal(payload.visibility,'private');assert.equal(payload.priceCredits,0);assert.equal(payload.sourceTemplateId,h.bought.id);assert.deepEqual(h.errors,[]);
});
test('original creators can edit their own design and private-copy provenance survives reopening',async t=>{
    const h=await mount(t,'template-editor','?templateId=custom-mine&templateVersion=1');await settle();assert.deepEqual(h.errors,[]);assert.equal(h.d.templateForm.id,h.mine.id);assert.match(h.document.body.textContent,/Publish my original design/);h.m.inspectTemplate(h.copy);await settle();assert.equal(h.d.templateForm.id,h.copy.id);assert.equal(h.d.templateForm.sourceTemplateId,h.bought.id);assert.equal(h.document.body.textContent.includes('Publish my original design'),false);assert.deepEqual(h.errors,[]);
});
