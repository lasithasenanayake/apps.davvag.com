const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path');
const {JSDOM,VirtualConsole}=require('jsdom');
const root=path.resolve(__dirname,'..'),eventId='11111111111111111111111111111111';
const settle=async()=>{for(let i=0;i<12;i++)await new Promise(setImmediate);await new Promise(r=>setTimeout(r,5));};
async function mount(t){
 const errors=[],calls=[];const dom=new JSDOM('<div id="app">'+fs.readFileSync(path.join(root,'ui.html'),'utf8')+'</div>',{url:'http://localhost/davvag-core/admin#/app/davvag-events/guests?eventId='+eventId,runScripts:'outside-only',virtualConsole:new VirtualConsole().on('jsdomError',e=>errors.push(e.message))});const w=dom.window;t.after(()=>{w.app?.$destroy();w.close();});
 w.eval(fs.readFileSync(path.join(process.cwd(),'davvag-core/localhost/apps/dock/shell/soss-routes-vue/vue.min.js'),'utf8'));w.Vue.config.errorHandler=e=>errors.push(e.message);w.eval(fs.readFileSync(path.join(root,'components/event-style/events-ui.js'),'utf8'));
 const parties=[{id:'p1',label:'Morgan family',email:'alex@example.invalid',whatsapp:'+0094771234567',group:'Family',plusOnes:1,maxAttendees:3,emailConsent:true,delivery:'sent'},{id:'p2',label:'Jamie Lee',email:'jamie@example.invalid',whatsapp:'',group:'Friends',plusOnes:0,maxAttendees:1,emailConsent:false,delivery:'not_sent'}];
 const guests=[{id:'g1',partyId:'p1',name:'Alex Morgan',group:'Family',vip:true,rsvp:'Attending',dietary:'No nuts',accessibility:'Step-free access',accessible:true,respondedAt:'2027-01-01T10:00:00Z',history:[{from:'Pending',to:'Attending',at:'2027-01-01T10:00:00Z'}]},{id:'g2',partyId:'p1',name:'Taylor Morgan',group:'Family',vip:false,rsvp:'Pending',dietary:'',accessibility:'',accessible:false,respondedAt:null,history:[]},{id:'g3',partyId:'p2',name:'Jamie <script>unsafe</script>',group:'Friends',vip:false,rsvp:'Declined',dietary:'',accessibility:'',accessible:false,history:[]}];
 const event={id:eventId,role:'owner',revision:2,status:'published',draft:{title:'Fictional event',contentType:'event',occasion:'wedding',timezone:'UTC',modules:{tickets:false},design:{sections:[]}},parties,guests,tables:[{id:'t1',number:1,label:'Family table',shape:'round',seats:[{id:'s1',label:'3',accessible:true}]}],assignments:[{guestId:'g1',seatId:'s1'}],tickets:[],checkins:[{guestId:'g1',at:'2027-06-12T10:00:00Z',reversedAt:null}],summary:{title:'Fictional event',rsvp:{Attending:1},parties:2,remaining:5,seated:1,checkins:1,pendingGreetings:0}};
 const success=result=>({then(fn){fn({success:true,result});return {error(){}};}});let failAdd=false;
 const services=new Proxy({}, {get(_,name){return input=>{calls.push({name,input:JSON.parse(JSON.stringify(input))});
  if(name==='Session')return success({actor:{id:'101'},csrf:'fixture',templates:[],setup:{},timezones:['UTC']});
  if(name==='Event')return success(event);
  if(name==='Guests')return success({...event,admissions:[{guestId:'g1',status:'issued'}]});
  if(name==='AddParty'){
   if(failAdd)return {then(fn){fn({success:false,result:{message:'This guest form could not be saved.'}});return {error(){}};}};
   const party={id:'new-party',label:input.label,email:input.email,whatsapp:input.whatsapp,group:input.group,maxAttendees:input.names.length+input.plusOnes,plusOnes:input.plusOnes,emailConsent:input.emailConsent,delivery:'not_sent'};parties.push(party);input.names.forEach((name,i)=>guests.push({id:'new-'+i,partyId:party.id,name,group:input.group,vip:input.vip,rsvp:'Pending',dietary:'',accessibility:'',history:[]}));event.revision++;return success({party,revision:event.revision});
  }
  if(name==='Respond'){input.attendees.forEach(row=>Object.assign(guests.find(g=>g.id===row.id),row));event.revision++;return success({});}
  if(name==='PreviewImport')return success({rows:[{line:2,data:{label:'Imported guest',email:'imported@example.invalid',group:'Friends'},errors:[],skip:false}],valid:true});
  if(name==='ApplyImport')return success({imported:1});
  return success({});
 };}});
 const e={getComponent:()=>({services}),getShellComponent:()=>({appNavigate(){}})};w.DavvagEventsUI(e,'guests');w.app=new w.Vue({...e.vue,el:'#app'});e.vue.onReady(w.app);await settle();return {w,d:e.vue.data,m:e.vue.methods,document:w.document,calls,errors,failAdd(){failAdd=true;}};
}
test('guest cards show statuses, contacts, personal notes, seating, admission, check-in and response history safely',async t=>{
 const h=await mount(t);const cards=h.document.querySelectorAll('.de-guest-card');assert.equal(cards.length,3);const first=cards[0].textContent;
 for(const value of ['Alex Morgan','Attending','alex@example.invalid','+0094771234567','No nuts','Step-free access','Seat 3','Admission issued','Checked in','Pending to Attending'])assert.ok(first.includes(value),value);
 assert.equal(h.document.querySelector('.de-guests-workspace script'),null);assert.ok(cards[2].textContent.includes('<script>unsafe</script>'));assert.equal(h.document.getElementById('de-guest-dialog'),null);assert.deepEqual(h.errors,[]);
});
test('search filters names, RSVP statuses, contact details and seats and exposes an empty state',async t=>{
 const h=await mount(t);for(const [query,count] of [['attending',1],['alex@example.invalid',2],['seat 3',1],['family table',1],['no match',0]]){h.d.guestSearch=query;await settle();assert.equal(h.document.querySelectorAll('.de-guest-card').length,count,query);}
 assert.match(h.document.querySelector('.de-guests-workspace').textContent,/No matching guests/);assert.deepEqual(h.errors,[]);
});
test('Add Guest is a focused popup, sends existing party fields and refreshes searchable cards after saving',async t=>{
 const h=await mount(t),button=h.document.querySelector('.de-guest-toolbar-actions button');button.focus();button.click();await settle();assert.equal(h.document.activeElement.id,'de-guest-names');
 h.d.partyForm={names:'New Guest\nGuest Two',email:'new@example.invalid',whatsapp:'+94770000000',group:'Friends',plusOnes:1,vip:true,emailConsent:true};await h.m.addParty();await settle();const input=h.calls.find(c=>c.name==='AddParty').input;
 assert.deepEqual(input.names,['New Guest','Guest Two']);assert.equal(input.revision,2);assert.equal(input.eventId,eventId);assert.equal(input.emailConsent,true);assert.equal(h.d.guestModal,'');assert.equal(h.document.querySelectorAll('.de-guest-card').length,5);assert.equal(h.document.activeElement,button);assert.deepEqual(h.errors,[]);
});
test('failed creation retains the popup and entered data; Escape restores focus and Tab stays in the popup',async t=>{
 const h=await mount(t),button=h.document.querySelector('.de-guest-toolbar-actions button');button.focus();button.click();await settle();h.d.partyForm.names='Keep this name';h.failAdd();await h.m.addParty();await settle();assert.equal(h.d.guestModal,'add');assert.equal(h.d.partyForm.names,'Keep this name');assert.match(h.document.getElementById('de-guest-dialog').textContent,/could not be saved/);
 const buttons=h.document.getElementById('de-guest-dialog').querySelectorAll('button');buttons[buttons.length-1].focus();h.m.guestModalKeys({key:'Tab',shiftKey:false,preventDefault(){}});assert.equal(h.document.activeElement,buttons[0]);h.m.guestModalKeys({key:'Escape',preventDefault(){}});await settle();assert.equal(h.d.guestModal,'');assert.equal(h.document.activeElement,button);
});
test('response popup edits the whole invited party and updates card status after a save',async t=>{
 const h=await mount(t);h.m.openGuestResponse('p1');await settle();assert.equal(h.d.guestModal,'response');assert.equal(h.d.party.attendees.length,2);h.d.party.attendees[1].rsvp='Attending';h.d.party.attendees[1].dietary='Vegetarian';await h.m.respondParty();await settle();assert.equal(h.d.guestModal,'');assert.match(h.document.querySelectorAll('.de-guest-card')[1].textContent,/Attending/);assert.match(h.document.querySelectorAll('.de-guest-card')[1].textContent,/Vegetarian/);assert.deepEqual(h.errors,[]);
});
test('import popup explains all seven columns before selection and requires preview before confirmation',async t=>{
 const h=await mount(t);h.m.openGuestImport();await settle();const dialog=h.document.getElementById('de-guest-dialog');for(const value of ['name','email','whatsapp','group','vip','plusOnes','emailConsent','first worksheet','500','Download sample CSV'])assert.ok(dialog.textContent.includes(value),value);assert.equal(h.document.activeElement,dialog);
 await h.m.applyImport();assert.equal(h.calls.some(c=>c.name==='ApplyImport'),false);h.d.csv='name,email,whatsapp,group,vip,plusOnes,emailConsent\nImported guest,imported@example.invalid,,Friends,0,0,0';await h.m.previewImport();await settle();assert.match(dialog.textContent,/Imported guest/);assert.equal(h.calls.some(c=>c.name==='ApplyImport'),false);await h.m.applyImport();await settle();assert.equal(h.calls.find(c=>c.name==='ApplyImport').input.confirmed,true);assert.equal(h.d.guestModal,'');assert.deepEqual(h.errors,[]);
});
test('file selection supports CSV and Excel conversion; unsupported or oversized files clear stale previews',async t=>{
 const h=await mount(t);h.m.openGuestImport();await h.m.readCsv({target:{files:[new h.w.File(['header\nrow'],'guests.csv',{type:'text/csv'})],value:'file'}});assert.equal(h.d.csv,'header\nrow');assert.equal(h.d.importFileName,'guests.csv');
 let bytes=0;h.w.DavvagGuestImport={fromXlsx:async buffer=>{bytes=buffer.byteLength;return 'converted workbook';}};await h.m.readCsv({target:{files:[new h.w.File(['fake-xlsx'],'guests.xlsx')],value:'file'}});assert.equal(bytes,9);assert.equal(h.d.csv,'converted workbook');assert.equal(h.d.importReading,false);
 h.d.importPreview={valid:true,rows:[{}]};await h.m.readCsv({target:{files:[new h.w.File(['bad'],'guests.xls')],value:'file'}});assert.match(h.d.error,/older .xls/);assert.equal(h.d.csv,'');assert.equal(h.d.importPreview,null);
 await h.m.readCsv({target:{files:[new h.w.File(['x'.repeat(250001)],'large.csv')],value:'file'}});assert.match(h.d.error,/250 KB/);assert.deepEqual(h.errors,[]);
});
