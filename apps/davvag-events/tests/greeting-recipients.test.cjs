const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path');
const {JSDOM,VirtualConsole}=require('jsdom');
const app=path.resolve(__dirname,'..');
const settle=async()=>{for(let i=0;i<14;i++)await new Promise(setImmediate);};
async function mount(t,options={}){
 const errors=[],calls=[];const dom=new JSDOM('<div id="app">'+fs.readFileSync(path.join(app,'ui.html'),'utf8')+'</div>',{url:'http://localhost/davvag-core/#/app/davvag-events/editor?eventId=greeting-fixture',runScripts:'outside-only',virtualConsole:new VirtualConsole().on('jsdomError',e=>errors.push(e.message))});
 const w=dom.window;w.confirm=()=>true;t.after(()=>{w.app?.$destroy();w.close();});
 w.eval(fs.readFileSync(path.join(process.cwd(),'davvag-core/localhost/apps/dock/shell/soss-routes-vue/vue.min.js'),'utf8'));w.Vue.config.errorHandler=e=>errors.push(e.message);w.eval(fs.readFileSync(path.join(app,'components/event-style/events-ui.js'),'utf8'));
 const design={accent:'#264b42',background:'#f4f9f6',font:'serif',sections:['message']};
 const template={id:'birthday-v1',version:1,name:'Greeting design',occasion:'birthday',heading:'Just for you',message:'Main wish',html:'<article><h1>{{recipient}}</h1><p>{{message}}</p><p>{{sender}}</p></article>',css:'',design};
 const draft={contentType:'greeting',title:'One card, many people',occasion:'birthday',sender:'Fictional sender',recipient:'Default person',message:'Main wish',heading:'Just for you',privacy:'public',admissionType:'free',attendanceMode:'in_person',start:'',end:'',rsvpDeadline:'',timezone:'UTC',venue:'',address:'',agenda:[],modules:{rsvp:false,seating:false,greetings:false,media:false,tickets:false},design,templateId:template.id,templateVersion:1,templateSnapshot:template};
 let event={id:'greeting-fixture',revision:3,publishedRevision:1,status:'published',draft,published:JSON.parse(JSON.stringify(draft)),summary:{title:draft.title},greetingRecipients:[{id:'alex',name:'Alex',email:'alex@example.invalid',emailConsent:true,useMainMessage:false,message:'Only Alex sees this',delivery:'not_sent'},{id:'jamie',name:'Jamie',email:'',emailConsent:false,useMainMessage:true,message:'',delivery:'not_sent'}]};
 if(options.event){event.summary.rsvp={Attending:0,Pending:2,Declined:0};event.summary.remaining=100;event.draft.contentType='event';event.published.contentType='event';event.parties=event.greetingRecipients.map(r=>({...r,label:r.name}));event.guests=[];event.tables=[];event.assignments=[];event.jobs=[];}
 const failures=new Set(options.failIds||[]);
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
  if(name==='QueueGreeting'||name==='QueueInvitation'){
   assert.equal(input.revision,event.revision,'Queue calls use the latest revision');assert.equal(input.csrf,'fixture-csrf');
   const id=input.recipientId||input.partyId;
   if(failures.delete(id))return {then(fn){fn({success:false,result:{code:'RESEND_REQUIRED',message:'Review the previous send before trying again.'}});return {error(){}};}};
   event.revision++;const rows=options.event?event.parties:event.greetingRecipients;rows.find(r=>r.id===id).delivery='queued';
   const result=JSON.parse(JSON.stringify({revision:event.revision,recipients:event.greetingRecipients}));
   if(options.delay)return {then(fn){setTimeout(()=>fn({success:true,result}),15);return {error(){}};}};
   return response(result);
  }
  if(name==='RotateInvitation'){event.revision++;return response({revision:event.revision,url:'https://cards.example.invalid/#private-party-'+input.partyId});}
  return response({});
 };}});
 const e={getComponent:()=>({services}),getShellComponent:()=>({appNavigate(){}})};w.DavvagEventsUI(e,'editor');w.app=new w.Vue({...e.vue,el:'#app'});e.vue.onReady(w.app);await settle();
 const panel=()=>w.document.querySelector('.de-greeting-recipients');
 const button=(root,text)=>Array.from(root.querySelectorAll('button')).find(b=>b.textContent.trim()===text);
 return {w,d:e.vue.data,m:e.vue.methods,calls,errors,panel,button,get event(){return event;}};
}
test('A saved greeting reopens with its recipients and allows adding custom and inherited messages',async t=>{
 const h=await mount(t);assert.equal(h.d.editorStep,'review');assert.equal(h.panel().querySelectorAll('.de-recipient-card').length,2);
 assert.equal(h.panel().querySelector('form'),null);h.button(h.panel(),'Add invite').click();await settle();assert.equal(h.d.inviteModal,'add');h.d.recipientForm.name='Taylor';h.d.recipientForm.useMainMessage=false;h.d.recipientForm.message='A wish just for Taylor';await settle();
 h.w.document.querySelector('#de-invite-dialog form').dispatchEvent(new h.w.Event('submit',{bubbles:true,cancelable:true}));await settle();
 assert.equal(h.d.event.greetingRecipients.length,3);assert.equal(h.d.recipientForm.name,'');assert.equal(h.d.event.greetingRecipients[2].message,'A wish just for Taylor');
 assert.equal(h.d.inviteModal,'');h.m.openInvite(null);h.d.recipientForm.name='Morgan';await h.m.saveGreetingRecipient();await settle();assert.equal(h.d.event.greetingRecipients.length,4);assert.equal(h.d.event.greetingRecipients[3].useMainMessage,true);assert.equal(h.d.event.greetingRecipients[3].message,'');
 const row=h.panel().querySelector('.de-recipient-card');h.button(row,'Edit').click();await settle();assert.equal(h.d.recipientForm.recipientId,'alex');
 h.d.recipientForm.useMainMessage=true;await h.m.saveGreetingRecipient();await settle();assert.equal(h.d.event.greetingRecipients[0].message,'');assert.deepEqual(h.errors,[]);
});
test('Recipient preview uses the published card; links, email queue and revocation stay recipient-specific',async t=>{
 const h=await mount(t);let row=h.panel().querySelector('.de-recipient-card');h.button(row,'Preview card').click();await settle();
 assert.ok(h.w.app.recipientCardDocument.includes('Only Alex sees this'));assert.ok(!h.w.app.recipientCardDocument.includes('Jamie'));
 h.d.form.message='Unsaved main edit';await h.m.previewGreetingRecipient(h.d.event.greetingRecipients[1]);await settle();assert.ok(h.w.app.recipientCardDocument.includes('Main wish'));assert.ok(!h.w.app.recipientCardDocument.includes('Unsaved main edit'));
 h.m.closeInviteModal();h.button(row,'Private link').click();await settle();assert.ok(h.d.link.includes('private-alex'));assert.ok(h.panel().textContent.includes('Jamie'));assert.ok(h.w.document.querySelector('.de-share input').value.includes('private-alex'));
 const emailedLink=h.d.link;assert.equal(h.d.shareOpen,true);h.m.closeShare();row=h.panel().querySelector('.de-recipient-card');assert.equal(h.d.busy,false);assert.equal(h.button(row,'Send email').disabled,false);h.button(row,'Send email').click();await settle();assert.equal(h.calls.filter(c=>c.name==='QueueGreeting').length,1,JSON.stringify({calls:h.calls,error:h.d.error,vue:h.errors}));assert.equal(h.calls.find(c=>c.name==='QueueGreeting').input.recipientId,'alex');assert.equal(h.d.event.greetingRecipients[0].delivery,'queued');await h.m.greetingRecipientLink(h.d.event.greetingRecipients[0],false);await settle();assert.equal(h.d.link,emailedLink);assert.match(h.w.document.querySelector('.de-share').textContent,/same URL/);h.m.closeShare();
 row=h.panel().querySelector('.de-recipient-card');h.button(row,'Revoke links').click();await settle();assert.equal(h.d.link,'');assert.equal(h.calls.filter(c=>c.name==='GreetingRecipientLink').at(-1).input.revokeOnly,true);assert.deepEqual(h.errors,[]);
});
test('Unpublished greetings disable delivery and old unbound designs still show escaped personal messages',async t=>{
 const h=await mount(t);h.d.event.published=null;h.d.event.publishedRevision=0;await settle();
 assert.equal(h.button(h.panel(),'Private link').disabled,true);assert.equal(h.button(h.panel(),'Send email').disabled,true);
 const document=h.w.DavvagEventCards.document({html:'<article>Existing artwork</article>',css:''},{contentType:'greeting',personalizedGreeting:true,recipient:'Person <img src=x onerror=alert(1)>',message:'Private wish',sender:'Host'},{});
 assert.ok(document.includes('Existing artwork')&&document.includes('Private wish')&&document.includes('&lt;img'));assert.ok(!document.includes('<img src=x'));
 const bound=h.w.DavvagEventCards.document({html:'<p>{{recipient}}</p><p>{{message}}</p>',css:''},{personalizedGreeting:true,recipient:'Taylor',message:'Personal text'},{});assert.equal((bound.match(/Personal text/g)||[]).length,1);assert.deepEqual(h.errors,[]);
});


test('Send all confirms unsent eligible recipients, queues sequentially and reports partial failure without authorizing resends',async t=>{
 const h=await mount(t,{failIds:['charlie'],delay:true});
 const make=(id,delivery='not_sent',consent=true)=>({id,name:id,email:id+'@example.invalid',emailConsent:consent,useMainMessage:true,message:'',delivery});
 h.d.event.greetingRecipients.push(make('charlie'),make('dana'),make('sent','sent'),make('pending','queued'),make('unknown','uncertain'),make('failed','failed'),make('no-permission','not_sent',false));h.event.greetingRecipients=JSON.parse(JSON.stringify(h.d.event.greetingRecipients));await settle();
 assert.equal(h.w.app.readyInvites.length,3);h.button(h.panel(),'Send all').click();await settle();assert.equal(h.d.inviteModal,'send');assert.equal(h.calls.filter(c=>c.name==='QueueGreeting').length,0,'Opening the popup does not send');
 const promise=h.m.sendAllInvites();h.m.sendAllInvites();h.m.closeInviteModal();assert.equal(h.d.inviteModal,'send','Busy batches stay open');await promise;await settle();
 const sends=h.calls.filter(c=>c.name==='QueueGreeting');assert.deepEqual(sends.map(c=>c.input.recipientId),['alex','charlie','dana']);assert.equal(new Set(sends.map(c=>c.input.operation)).size,3);assert.ok(sends.every(c=>!c.input.resend&&!c.input.acknowledgePriorSubmission));assert.deepEqual(JSON.parse(JSON.stringify(h.d.batchResult)),{queued:2,failed:1});assert.equal(h.d.batchProgress,3);assert.match(h.d.inviteErrors.charlie,/previous send/);assert.equal(h.w.app.readyInvites.length,1);assert.equal(h.d.revision,h.event.revision);assert.deepEqual(h.errors,[]);
});

test('Unpublished and cancelled invitations cannot send; cancelling Send all queues nothing',async t=>{
 const h=await mount(t);h.m.openSendAll();h.m.closeInviteModal();assert.equal(h.calls.filter(c=>c.name==='QueueGreeting').length,0);
 for(const status of ['draft','cancelled','archived']){h.d.event.status=status;await settle();assert.equal(h.button(h.panel(),'Send all').disabled,true);h.m.openSendAll();assert.equal(h.d.inviteModal,'');}
 assert.deepEqual(h.errors,[]);
});

test('Event review uses party cards, the existing add-guest popup and sequential Send all revision updates',async t=>{
 const h=await mount(t,{event:true});const make=id=>({id,label:id,email:id+'@example.invalid',emailConsent:true,delivery:'not_sent'});h.d.event.parties.push(make('party-two'),make('party-three'));h.event.parties=JSON.parse(JSON.stringify(h.d.event.parties));await settle();assert.ok(h.panel(),JSON.stringify({errors:h.errors,error:h.d.error}));
 assert.equal(h.d.editorStep,'review');assert.equal(h.panel().querySelectorAll('.de-invite-card').length,4);h.button(h.panel(),'Add invite').click();await settle();assert.equal(h.d.guestModal,'add');assert.ok(h.w.document.querySelector('#de-guest-dialog textarea'));h.m.closeGuestModal();
 const row=h.panel().querySelector('.de-invite-card');h.button(row,'Private link').click();await settle();assert.equal(h.d.shareOpen,true);assert.match(h.w.document.querySelector('.de-share input').value,/private-party-alex/);assert.equal(h.d.revision,h.event.revision);h.m.closeShare();
 h.m.openSendAll();await h.m.sendAllInvites();await settle();assert.equal(h.calls.filter(c=>c.name==='QueueInvitation').length,3);assert.equal(h.d.batchResult.queued,3);assert.equal(h.d.revision,h.event.revision);assert.equal(h.w.app.readyInvites.length,0);assert.deepEqual(h.errors,[]);
});

test('Invite dialogs restore focus, trap Tab, and search cards by name or delivery status',async t=>{
 const h=await mount(t);const add=h.button(h.panel(),'Add invite');add.focus();add.click();await new Promise(r=>setTimeout(r,20));const dialog=h.w.document.querySelector('#de-invite-dialog'),buttons=dialog.querySelectorAll('button'),last=buttons[buttons.length-1];assert.equal(h.w.document.activeElement,dialog.querySelector('input'));last.focus();dialog.dispatchEvent(new h.w.KeyboardEvent('keydown',{key:'Tab',bubbles:true,cancelable:true}));assert.equal(h.w.document.activeElement,buttons[0]);dialog.dispatchEvent(new h.w.KeyboardEvent('keydown',{key:'Escape',bubbles:true,cancelable:true}));await new Promise(r=>setTimeout(r,20));assert.equal(h.d.inviteModal,'');assert.equal(h.w.document.activeElement,add);
 h.d.inviteSearch='Jamie';await settle();assert.equal(h.panel().querySelectorAll('.de-invite-card').length,1);h.d.inviteSearch='not sent';await settle();assert.equal(h.panel().querySelectorAll('.de-invite-card').length,2);assert.deepEqual(h.errors,[]);
});


test('Completed relay jobs are shown as submitted and excluded from Send all',async t=>{
 const h=await mount(t);h.w.app.$set(h.d.event,'jobs',[{type:'greeting_email',reference:'alex',status:'done'}]);await settle();assert.equal(h.w.app.inviteCards[0].delivery,'submitted');assert.equal(h.w.app.readyInvites.length,0);assert.equal(h.button(h.panel(),'Send all').disabled,true);assert.match(h.panel().textContent,/Submitted/);assert.deepEqual(h.errors,[]);
});
