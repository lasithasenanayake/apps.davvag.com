const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path');
const {JSDOM,VirtualConsole}=require('jsdom');
const app=path.resolve(__dirname,'..');
const settle=async()=>{for(let i=0;i<14;i++)await new Promise(setImmediate);};
async function mount(t){
 const errors=[],calls=[];const dom=new JSDOM('<div id="app">'+fs.readFileSync(path.join(app,'ui.html'),'utf8')+'</div>',{url:'http://localhost/davvag-core/#/app/davvag-events/editor?eventId=greeting-fixture',runScripts:'outside-only',virtualConsole:new VirtualConsole().on('jsdomError',e=>errors.push(e.message))});
 const w=dom.window;w.confirm=()=>true;t.after(()=>{w.app?.$destroy();w.close();});
 w.eval(fs.readFileSync(path.join(process.cwd(),'davvag-core/localhost/apps/dock/shell/soss-routes-vue/vue.min.js'),'utf8'));w.Vue.config.errorHandler=e=>errors.push(e.message);w.eval(fs.readFileSync(path.join(app,'components/event-style/events-ui.js'),'utf8'));
 const design={accent:'#264b42',background:'#f4f9f6',font:'serif',sections:['message']};
 const template={id:'birthday-v1',version:1,name:'Greeting design',occasion:'birthday',heading:'Just for you',message:'Main wish',html:'<article><h1>{{recipient}}</h1><p>{{message}}</p><p>{{sender}}</p></article>',css:'',design};
 const draft={contentType:'greeting',title:'One card, many people',occasion:'birthday',sender:'Fictional sender',recipient:'Default person',message:'Main wish',heading:'Just for you',privacy:'public',admissionType:'free',attendanceMode:'in_person',start:'',end:'',rsvpDeadline:'',timezone:'UTC',venue:'',address:'',agenda:[],modules:{rsvp:false,seating:false,greetings:false,media:false,tickets:false},design,templateId:template.id,templateVersion:1,templateSnapshot:template};
 let event={id:'greeting-fixture',revision:3,publishedRevision:1,status:'published',draft,published:JSON.parse(JSON.stringify(draft)),summary:{title:draft.title},greetingRecipients:[{id:'alex',name:'Alex',email:'alex@example.invalid',emailConsent:true,useMainMessage:false,message:'Only Alex sees this',delivery:'not_sent'},{id:'jamie',name:'Jamie',email:'',emailConsent:false,useMainMessage:true,message:'',delivery:'not_sent'}]};
 const response=result=>({then(fn){fn({success:true,result:JSON.parse(JSON.stringify(result))});return {error(){}};}});
 const services=new Proxy({}, {get(_,name){return input=>{
  calls.push({name,input:JSON.parse(JSON.stringify(input))});
  if(name==='Session')return response({csrf:'fixture-csrf',actor:{id:'101',admin:false},templates:[template],timezones:['UTC'],occasions:[{id:'birthday',label:'Birthday',active:true}],fonts:[]});
  if(name==='Event')return response(event);
  if(name==='TemplateWallet')return response({available:true,balance:0,owned:[],usedTemplates:[]});
  if(name==='SaveGreetingRecipient'){
   assert.equal(input.revision,event.revision);assert.equal(input.csrf,'fixture-csrf');assert.equal(input.eventId,event.id);event.revision++;
   if(input.remove){event.greetingRecipients=event.greetingRecipients.filter(r=>r.id!==input.recipientId);return response({event,saved:{removed:true}});}
   const row={id:input.recipientId||'new-'+event.revision,name:input.name,email:input.email,emailConsent:input.emailConsent,useMainMessage:input.useMainMessage,message:input.useMainMessage?'':input.message,delivery:'not_sent'};
   const i=event.greetingRecipients.findIndex(r=>r.id===row.id);if(i<0)event.greetingRecipients.push(row);else event.greetingRecipients[i]=row;return response({event,saved:{recipient:row}});
  }
  if(name==='GreetingRecipientLink'){assert.equal(input.revision,event.revision);event.revision++;return response({revision:event.revision,url:input.revokeOnly?undefined:'https://cards.example.invalid/#/app/davvag-events/invitation?eventId='+event.id+'&credential=private-'+input.recipientId});}
  if(name==='QueueGreeting'){assert.equal(input.revision,event.revision);event.revision++;event.greetingRecipients.find(r=>r.id===input.recipientId).delivery='queued';return response({revision:event.revision,recipients:event.greetingRecipients});}
  return response({});
 };}});
 const e={getComponent:()=>({services}),getShellComponent:()=>({appNavigate(){}})};w.DavvagEventsUI(e,'editor');w.app=new w.Vue({...e.vue,el:'#app'});e.vue.onReady(w.app);await settle();
 const panel=()=>w.document.querySelector('.de-greeting-recipients');
 const button=(root,text)=>Array.from(root.querySelectorAll('button')).find(b=>b.textContent.trim()===text);
 return {w,d:e.vue.data,m:e.vue.methods,calls,errors,panel,button,get event(){return event;}};
}
test('A saved greeting reopens with its recipients and allows adding custom and inherited messages',async t=>{
 const h=await mount(t);assert.equal(h.d.editorStep,'review');assert.equal(h.panel().querySelectorAll('.de-recipient-card').length,2);
 h.d.recipientForm.name='Taylor';h.d.recipientForm.useMainMessage=false;h.d.recipientForm.message='A wish just for Taylor';await settle();
 h.panel().querySelector('form').dispatchEvent(new h.w.Event('submit',{bubbles:true,cancelable:true}));await settle();
 assert.equal(h.d.event.greetingRecipients.length,3);assert.equal(h.d.recipientForm.name,'');assert.equal(h.d.event.greetingRecipients[2].message,'A wish just for Taylor');
 h.d.recipientForm.name='Morgan';await h.m.saveGreetingRecipient();await settle();assert.equal(h.d.event.greetingRecipients.length,4);assert.equal(h.d.event.greetingRecipients[3].useMainMessage,true);assert.equal(h.d.event.greetingRecipients[3].message,'');
 const row=h.panel().querySelector('.de-recipient-card');h.button(row,'Edit').click();await settle();assert.equal(h.d.recipientForm.recipientId,'alex');
 h.d.recipientForm.useMainMessage=true;await h.m.saveGreetingRecipient();await settle();assert.equal(h.d.event.greetingRecipients[0].message,'');assert.deepEqual(h.errors,[]);
});
test('Recipient preview uses the published card; links, email queue and revocation stay recipient-specific',async t=>{
 const h=await mount(t);let row=h.panel().querySelector('.de-recipient-card');h.button(row,'Preview card').click();await settle();
 assert.ok(h.w.app.recipientCardDocument.includes('Only Alex sees this'));assert.ok(!h.w.app.recipientCardDocument.includes('Jamie'));
 h.d.form.message='Unsaved main edit';await h.m.previewGreetingRecipient(h.d.event.greetingRecipients[1]);await settle();assert.ok(h.w.app.recipientCardDocument.includes('Main wish'));assert.ok(!h.w.app.recipientCardDocument.includes('Unsaved main edit'));
 h.button(row,'Create personal link').click();await settle();assert.ok(h.d.link.includes('private-alex'));assert.ok(h.panel().textContent.includes('Jamie'));assert.ok(h.w.document.querySelector('.de-share input').value.includes('private-alex'));
 row=h.panel().querySelector('.de-recipient-card');assert.equal(h.d.busy,false);assert.equal(h.button(row,'Email greeting').disabled,false);h.button(row,'Email greeting').click();await settle();assert.equal(h.calls.filter(c=>c.name==='QueueGreeting').length,1,JSON.stringify({calls:h.calls,error:h.d.error,vue:h.errors}));assert.equal(h.calls.find(c=>c.name==='QueueGreeting').input.recipientId,'alex');assert.equal(h.d.event.greetingRecipients[0].delivery,'queued');
 row=h.panel().querySelector('.de-recipient-card');h.button(row,'Revoke links').click();await settle();assert.equal(h.d.link,'');assert.equal(h.calls.filter(c=>c.name==='GreetingRecipientLink').at(-1).input.revokeOnly,true);assert.deepEqual(h.errors,[]);
});
test('Unpublished greetings disable delivery and old unbound designs still show escaped personal messages',async t=>{
 const h=await mount(t);h.d.event.published=null;h.d.event.publishedRevision=0;await settle();
 assert.equal(h.button(h.panel(),'Create personal link').disabled,true);assert.equal(h.button(h.panel(),'Email greeting').disabled,true);
 const document=h.w.DavvagEventCards.document({html:'<article>Existing artwork</article>',css:''},{contentType:'greeting',personalizedGreeting:true,recipient:'Person <img src=x onerror=alert(1)>',message:'Private wish',sender:'Host'},{});
 assert.ok(document.includes('Existing artwork')&&document.includes('Private wish')&&document.includes('&lt;img'));assert.ok(!document.includes('<img src=x'));
 const bound=h.w.DavvagEventCards.document({html:'<p>{{recipient}}</p><p>{{message}}</p>',css:''},{personalizedGreeting:true,recipient:'Taylor',message:'Personal text'},{});assert.equal((bound.match(/Personal text/g)||[]).length,1);assert.deepEqual(h.errors,[]);
});
