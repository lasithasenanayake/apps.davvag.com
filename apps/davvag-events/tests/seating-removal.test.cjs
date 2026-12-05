const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path');
const {JSDOM,VirtualConsole}=require('jsdom');
const app=path.resolve(__dirname,'..'),id='11111111111111111111111111111111';
const settle=async()=>{for(let i=0;i<10;i++)await new Promise(setImmediate);await new Promise(r=>setTimeout(r,5));};
async function mount(t){
 const errors=[],calls=[];let rejectSave=false;
 const dom=new JSDOM('<div id="app">'+fs.readFileSync(path.join(app,'ui.html'),'utf8')+'</div>',{url:'http://localhost/davvag-core/admin#/app/davvag-events/seating?eventId='+id,runScripts:'outside-only',virtualConsole:new VirtualConsole().on('jsdomError',e=>errors.push(e.message))});
 const w=dom.window;t.after(()=>{w.app?.$destroy();w.close();});w.eval(fs.readFileSync(path.join(process.cwd(),'davvag-core/localhost/apps/dock/shell/soss-routes-vue/vue.min.js'),'utf8'));w.Vue.config.errorHandler=e=>errors.push(e.message);w.eval(fs.readFileSync(path.join(app,'components/event-style/events-ui.js'),'utf8'));
 const table=(id,number)=>({id,number,label:'Table '+number,shape:'round',capacity:2,sectionId:'',x:number*250,y:250,rotation:0,seatStart:1,seatPrefix:'',seats:[{id:id+'-1',label:'1',accessible:true},{id:id+'-2',label:'2',accessible:false}]});
 const plan={tables:[table('t1',1),table('t2',2)],assignments:[{guestId:'g1',seatId:'t1-1',locked:true}],guests:[{id:'g1',name:'Alex Guest',rsvp:'Attending',partyId:'p1',group:'',vip:false}],sections:[],groups:[],revision:7,layoutRevision:3,nextTableNumber:3};
 const event={id,role:'owner',revision:7,status:'published',draft:{title:'Fictional seating plan',contentType:'event',attendanceMode:'in_person',occasion:'wedding',timezone:'UTC',modules:{seating:true},design:{sections:[]}},summary:{title:'Fictional seating plan',rsvp:{Attending:1},parties:1,remaining:10,seated:1,checkins:0,pendingGreetings:0}};
 const response=(result,success=true)=>({then(fn){fn({success,result});return {error(){}};}});
 const services=new Proxy({}, {get(_,name){return input=>{calls.push({name,input:JSON.parse(JSON.stringify(input))});
  if(name==='Session')return response({actor:{id:'101'},csrf:'fixture',templates:[],setup:{},timezones:['UTC']});
  if(name==='Event')return response(event);
  if(name==='Plan')return response(JSON.parse(JSON.stringify(plan)));
  if(name==='SaveTable'){
   if(rejectSave)return response({message:'The seating plan changed. Refresh before removing.'},false);
   const index=plan.tables.findIndex(t=>t.id===input.tableId),target=plan.tables[index],removed=input.action==='removeSeat'?[input.seatId]:target.seats.map(s=>s.id);
   plan.assignments=plan.assignments.filter(a=>!removed.includes(a.seatId));if(input.action==='removeTable')plan.tables.splice(index,1);else {target.seats=target.seats.filter(s=>s.id!==input.seatId);target.capacity=target.seats.length;if(!target.capacity)plan.tables.splice(index,1);}plan.revision++;plan.layoutRevision++;return response({table:{deleted:true},revision:plan.revision,layoutRevision:plan.layoutRevision});
  }return response({});
 };}});
 const e={getComponent:()=>({services}),getShellComponent:()=>({appNavigate(){}})};w.DavvagEventsUI(e,'seating');w.app=new w.Vue({...e.vue,el:'#app'});e.vue.onReady(w.app);await settle();return {w,d:e.vue.data,m:e.vue.methods,document:w.document,calls,errors,plan,rejectSave(){rejectSave=true;}};
}
test('map has visible table removal controls even while expanded; cancelling sends no mutation',async t=>{
 const h=await mount(t);h.d.planExpanded=true;await settle();const toolbar=h.document.querySelector('.de-plan-expanded .de-map-selection-controls');assert.ok(toolbar);const remove=[...toolbar.querySelectorAll('button')].find(b=>b.textContent.includes('Remove'));remove.click();await settle();assert.equal(h.d.seatingModal,'remove');assert.match(h.document.getElementById('de-seating-dialog').textContent,/Table 1/);assert.equal(h.calls.some(c=>c.name==='SaveTable'),false);h.m.closeSeatingModal();await settle();assert.equal(h.d.planExpanded,true);assert.equal(h.d.seatingModal,'');assert.equal(h.plan.tables.length,2);assert.deepEqual(h.errors,[]);
});
test('occupied-table removal requires release confirmation and returns guests to the waiting list',async t=>{
 const h=await mount(t);h.m.requestTableRemoval(h.d.tables[0]);await settle();assert.equal(h.d.seatingRemoval.occupied,1);await h.m.confirmSeatingRemoval();assert.equal(h.calls.some(c=>c.name==='SaveTable'),false);h.d.seatingRemoval.releaseOccupied=true;await h.m.confirmSeatingRemoval();await settle();const input=h.calls.find(c=>c.name==='SaveTable').input;assert.equal(input.action,'removeTable');assert.equal(input.tableId,'t1');assert.equal(input.releaseOccupied,true);assert.equal(input.revision,7);assert.equal(input.layoutRevision,3);assert.equal(h.d.tables.length,1);assert.equal(h.d.assignments.length,0);assert.equal(h.d.guests.length,1);assert.equal(h.d.seatingModal,'');assert.deepEqual(h.errors,[]);
});
test('an empty map seat can be removed without choosing a guest; other seats retain labels',async t=>{
 const h=await mount(t);h.document.querySelectorAll('.de-map-table')[0].querySelectorAll('.de-map-seat')[1].dispatchEvent(new h.w.MouseEvent('click',{bubbles:true}));await settle();assert.equal(h.d.seatingModal,'assign');const remove=[...h.document.querySelectorAll('#de-seating-dialog button')].find(b=>b.textContent.includes('Remove this seat'));assert.ok(remove);assert.equal(remove.type,'button');remove.click();await settle();assert.equal(h.d.seatingModal,'remove');assert.equal(h.d.seatingRemoval.occupied,0);await h.m.confirmSeatingRemoval();await settle();const input=h.calls.find(c=>c.name==='SaveTable').input;assert.equal(input.action,'removeSeat');assert.equal(input.seatId,'t1-2');assert.deepEqual(Array.from(h.d.tables[0].seats,s=>s.label),['1']);assert.equal(h.d.assignments.length,1);assert.deepEqual(h.errors,[]);
});
test('last-seat removal explains removal of the table; Delete on a seat opens its own confirmation',async t=>{
 const h=await mount(t);h.d.tables[1].seats.splice(1);h.d.tables[1].capacity=1;await settle();const seat=h.document.querySelectorAll('.de-map-table')[1].querySelector('.de-map-seat');seat.dispatchEvent(new h.w.KeyboardEvent('keydown',{key:'Delete',keyCode:46,bubbles:true}));await settle();assert.equal(h.d.seatingModal,'remove');assert.equal(h.d.seatingRemoval.action,'removeSeat');assert.equal(h.d.seatingRemoval.seatId,'t2-1');assert.match(h.document.getElementById('de-seating-dialog').textContent,/last seat/);assert.equal(h.calls.some(c=>c.name==='SaveTable'),false);assert.deepEqual(h.errors,[]);
});
test('removal keeps the confirmation revision and does not send invalid table edit fields',async t=>{
 const h=await mount(t);h.m.editTable(h.d.tables[1]);h.d.tableForm.capacity=0;h.d.tableForm.accessibleText='bad';h.m.deleteTable();await settle();h.d.revision=99;h.d.layoutRevision=99;await h.m.confirmSeatingRemoval();const input=h.calls.find(c=>c.name==='SaveTable').input;assert.equal(input.revision,7);assert.equal(input.layoutRevision,3);assert.equal(input.capacity,undefined);assert.equal(input.accessibleSeats,undefined);assert.equal(input.action,'removeTable');assert.deepEqual(h.errors,[]);
});
test('failed removal leaves the map intact and keeps the confirmation error visible',async t=>{
 const h=await mount(t);h.m.requestTableRemoval(h.d.tables[1]);h.rejectSave();await h.m.confirmSeatingRemoval();await settle();assert.equal(h.d.tables.length,2);assert.equal(h.d.seatingModal,'remove');assert.match(h.document.getElementById('de-seating-dialog').textContent,/plan changed/);assert.equal(h.d.busy,false);assert.deepEqual(h.errors,[]);
});
