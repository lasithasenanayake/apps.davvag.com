const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path');
const {JSDOM,VirtualConsole}=require('jsdom');
const app=path.resolve(__dirname,'..');
const settle=async()=>{for(let i=0;i<12;i++)await new Promise(setImmediate);};
async function mount(t,screen='editor'){
 const errors=[],calls=[];
 const dom=new JSDOM('<div id="app">'+fs.readFileSync(path.join(app,'ui.html'),'utf8')+'</div>',{url:'http://localhost/davvag-core/admin#/app/davvag-events/'+screen,runScripts:'outside-only',virtualConsole:new VirtualConsole().on('jsdomError',e=>errors.push(e.message))});
 const w=dom.window;t.after(()=>{w.app?.$destroy();w.close();});
 w.eval(fs.readFileSync(path.join(process.cwd(),'davvag-core/localhost/apps/dock/shell/soss-routes-vue/vue.min.js'),'utf8'));
 w.Vue.config.errorHandler=e=>errors.push(e.message);w.eval(fs.readFileSync(path.join(app,'components/event-style/events-ui.js'),'utf8'));
 const policy={freeAllowed:true,paidAllowed:true,creditsEnabled:true,features:{seating:{enabled:true,free:'credits',paid:'included',price:25}}};
 const access={tier:'free',canCreate:true,scope:'One-time profile and tenant unlock',wallet:{available:true,balance:100},features:[{id:'seating',label:'Seating management',state:'credits',allowed:false,price:25,quote:'quote-1',scope:'One-time profile and tenant unlock'}]};
 const template={id:'wedding-v1',version:1,occasion:'wedding',name:'Starter',heading:'Hello',message:'Welcome',html:'<article><h1>{{title}}</h1><p>{{sender}}</p><p>{{recipient}}</p><p>{{venue}}</p><p>{{start}}</p></article>[participation][media]',css:'',design:{accent:'#264b42',background:'#f4f9f6',font:'serif',sections:['message','details','rsvp','media']}};
 let saved=null,settings={revision:7,access:policy,featureRegistry:{seating:'Seating management'},occasions:[],fonts:[],google:{}};
 const response=result=>({then(fn){fn({success:true,result});return {error(){}};}});
 const services=new Proxy({}, {get(_,name){return input=>{calls.push({name,input:JSON.parse(JSON.stringify(input))});
  if(name==='Session')return response({actor:{id:'101',admin:true},csrf:'fixture',templates:[template],occasions:[{id:'wedding',label:'Wedding',active:true}],fonts:[],hostAccess:access,setup:{},timezones:['UTC']});
  if(name==='TemplateWallet')return response({available:false,owned:[],usedTemplates:[]});
  if(name==='FeatureAccess')return response(access);
  if(name==='UnlockFeature'){assert.equal(input.confirmed,true);access.features[0].allowed=true;access.features[0].state='purchased';access.wallet.balance-=25;return response({featureId:'seating'});}
  if(name==='SaveEvent'){saved=JSON.parse(JSON.stringify(input));return response({id:'fixture',role:'owner',revision:1,draft:saved,summary:{title:saved.title}});}
  if(name==='AdminSettings')return response(settings);
  if(name==='SaveAdminSettings'){settings={...settings,revision:8,access:input.access};return response(settings);}
  return response({events:[],nextOffset:null});
 };}});
 const e={getComponent:()=>({services}),getShellComponent:()=>({appNavigate(){}})};w.DavvagEventsUI(e,screen);w.app=new w.Vue({...e.vue,el:'#app'});e.vue.onReady(w.app);await settle();return {w,d:e.vue.data,m:e.vue.methods,document:w.document,calls,errors,access,get saved(){return saved;}};
}
test('Greeting type removes event requirements, saves sender/recipient and omits event fields from cards',async t=>{
 const h=await mount(t);h.d.form.contentType='greeting';h.m.changeContent();h.d.form.title='A personal greeting';h.d.form.sender='A sender';h.d.form.recipient='A recipient';h.d.pickerDates={start:'',end:'',rsvpDeadline:''};await settle();
 assert.equal(h.document.querySelector('input[type="datetime-local"]'),null);assert.equal(h.document.querySelector('input[type="url"]'),null);assert.ok(h.document.body.textContent.includes('Sender'));
 h.m.continueToDesign();assert.equal(h.d.error,'');assert.equal(h.d.editorStep,'design');
 const doc=h.w.app.cardDocument;assert.ok(doc.includes('A sender')&&doc.includes('A recipient'));assert.ok(!doc.includes('Your chosen venue')&&!doc.includes('live on your invitation'));
 await h.m.saveEvent();assert.equal(h.saved.contentType,'greeting');assert.equal(h.saved.sender,'A sender');assert.equal(h.saved.recipient,'A recipient');assert.ok(!Object.values(h.saved.modules).some(Boolean));assert.deepEqual(h.errors,[]);
});
test('Online and in-person require their own location fields and preserve inactive draft data',async t=>{
 const h=await mount(t);h.d.form.title='An event';h.d.form.venue='Saved hall';h.d.form.address='';h.m.continueToDesign();assert.match(h.d.error,/venue name and address/);
 h.d.form.attendanceMode='online';h.m.changeAttendance();h.d.form.joinUrl='javascript:alert(1)';h.m.continueToDesign();assert.match(h.d.error,/HTTPS/);
 h.d.form.joinUrl='https://user:pass@example.invalid';h.m.continueToDesign();assert.match(h.d.error,/credentials/);
 h.d.form.joinUrl='https://meeting.example.invalid/secret';h.d.form.joiningInstructions='private sentinel';h.m.continueToDesign();assert.equal(h.d.error,'');assert.equal(h.d.form.venue,'Saved hall');assert.equal(h.d.form.modules.seating,false);
 const doc=h.w.app.cardDocument;assert.ok(doc.includes('Online'));assert.ok(!doc.includes('Saved hall')&&!doc.includes('/secret')&&!doc.includes('private sentinel'));assert.deepEqual(h.errors,[]);
});
test('Only explicit unlock confirmation spends; dialog shows scope, price, balance and refreshes access',async t=>{
 const h=await mount(t);assert.equal(h.calls.filter(c=>c.name==='UnlockFeature').length,0);await h.m.showFeature('seating');await settle();
 const dialog=h.document.getElementById('de-feature-confirm');assert.ok(dialog);assert.equal(dialog.getAttribute('role'),'dialog');assert.equal(h.document.activeElement,dialog);assert.match(dialog.textContent,/25 credits/);assert.match(dialog.textContent,/100/);assert.match(dialog.textContent,/profile and tenant/);assert.equal(h.calls.filter(c=>c.name==='UnlockFeature').length,0);
 await h.m.confirmFeature();await settle();assert.equal(h.calls.filter(c=>c.name==='UnlockFeature').length,1);const purchase=h.calls.find(c=>c.name==='UnlockFeature').input;assert.equal(purchase.featureId,'seating');assert.equal(purchase.quote,'quote-1');assert.equal(purchase.price,25);assert.equal(h.d.pendingFeature,null);assert.ok(h.m.featureAllowed('seating'));assert.deepEqual(h.errors,[]);
});
test('Admin access form persists the policy and its revision independently of Google settings',async t=>{
 const h=await mount(t,'admin-settings');assert.match(h.document.body.textContent,/Access and feature credits/);assert.match(h.document.body.textContent,/Host tier assignments/);h.d.adminSettings.access.freeAllowed=false;h.d.adminSettings.access.features.seating.price=40;await h.m.saveAccess();
 const call=h.calls.find(c=>c.name==='SaveAdminSettings');assert.equal(call.input.section,'access');assert.equal(call.input.revision,7);assert.equal(call.input.access.freeAllowed,false);assert.equal(call.input.access.features.seating.price,40);assert.equal(call.input.google,undefined);assert.deepEqual(h.errors,[]);
});
