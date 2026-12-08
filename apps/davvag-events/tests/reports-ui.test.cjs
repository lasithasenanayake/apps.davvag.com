const {test}=require('node:test'),assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path');
const {JSDOM,VirtualConsole}=require('jsdom');
const app=path.resolve(__dirname,'..');
const settle=()=>new Promise(setImmediate);
async function mount(t){
    const errors=[],dom=new JSDOM('<div id="app">'+fs.readFileSync(path.join(app,'ui.html'),'utf8')+'</div>',{url:'http://localhost/davvag-core/#/app/davvag-events/reports?eventId=fixture',runScripts:'outside-only',virtualConsole:new VirtualConsole().on('jsdomError',e=>errors.push(e.message))}),w=dom.window;
    t.after(()=>{w.app?.$destroy();w.close();});
    w.eval(fs.readFileSync(path.join(process.cwd(),'davvag-core/localhost/apps/dock/shell/soss-routes-vue/vue.min.js'),'utf8'));
    w.Vue.config.errorHandler=e=>errors.push(e.message);
    w.eval(fs.readFileSync(path.join(app,'components/event-style/events-ui.js'),'utf8'));
    const exports={};w.DavvagEventsUI(exports,'reports');const data=exports.vue.data;
    Object.assign(data,{loading:false,session:{actor:{id:'101'}},event:{id:'fixture',role:'owner',summary:{title:'Fixture'},draft:{contentType:'greeting'}},form:{contentType:'greeting'},report:{jobs:[],audit:[],engagement:{cards:{recipients:2,opened:1,unopened:1,opens:3,openRate:50},email:{total:2,sent:1,queued:1},emailAvailable:true,recipients:[{id:'a',name:'=Alex <script>bad()</script>',guests:[],email:'alex@example.invalid',opened:true,openCount:3,firstOpenedAt:'2026-12-08T10:00:00Z',lastOpenedAt:'2026-12-08T10:15:00Z',emailCount:1,emailStatus:'sent',emailAt:'2026-12-08T09:00:00Z',emailReason:''},{id:'b',name:'Jamie',guests:['Jamie One','Jamie Two'],email:'jamie@example.invalid',opened:false,openCount:0,firstOpenedAt:null,lastOpenedAt:null,emailCount:1,emailStatus:'queued',emailAt:null,emailReason:''}]}}});
    w.app=new w.Vue(exports.vue).$mount('#app');await settle();return {w,data,errors};
}
test('reports show totals, recipients and distinct acceptance/delivery labels; filters select the matching rows',async t=>{
    const {w,data,errors}=await mount(t);const text=w.document.body.textContent;
    assert.match(text,/Who opened the card/);assert.match(text,/50%/);assert.match(text,/Sent \(provider accepted\)/);assert.match(text,/Email inbox opens are unavailable/);
    assert.equal(w.document.querySelectorAll('.de-report-table tbody tr').length,2);assert.equal(w.document.querySelectorAll('.de-report-table script').length,0);
    data.reportOpenFilter='opened';await settle();assert.equal(w.document.querySelectorAll('.de-report-table tbody tr').length,1);assert.match(w.document.querySelector('.de-report-table').textContent,/Alex/);
    data.reportOpenFilter='unopened';await settle();assert.match(w.document.querySelector('.de-report-table').textContent,/Jamie One, Jamie Two/);
    data.reportSearch='missing';await settle();assert.match(w.document.body.textContent,/No recipients match/);
    assert.deepEqual(errors,[]);
});
test('CSV exports all recipients, protects formulas and preserves UTC timestamps',async t=>{
    const {w,data,errors}=await mount(t);let blob;
    w.URL.createObjectURL=value=>{blob=value;return 'blob:fixture';};w.URL.revokeObjectURL=()=>{};w.HTMLAnchorElement.prototype.click=function(){};
    data.reportSearch='Jamie';w.app.exportEngagement();
    const csv=await new Promise((resolve,reject)=>{const reader=new w.FileReader();reader.onload=()=>resolve(reader.result);reader.onerror=reject;reader.readAsText(blob);});
    assert.match(csv,/"'=Alex/);assert.match(csv,/"Jamie"/);assert.match(csv,/2026-12-08T10:00:00Z/);assert.equal(csv.split('\r\n').length,3);assert.deepEqual(errors,[]);
});
test('empty recipients and unavailable email evidence have clear states',async t=>{
    const {w,data,errors}=await mount(t);data.report.engagement.recipients=[];data.report.engagement.emailAvailable=false;await settle();
    assert.match(w.document.body.textContent,/Add invitation guests or greeting recipients/);assert.match(w.document.body.textContent,/Live email evidence is temporarily unavailable/);
    assert.equal([...w.document.querySelectorAll('button')].find(b=>b.textContent.includes('Export recipient report')).disabled,true);assert.deepEqual(errors,[]);
});
