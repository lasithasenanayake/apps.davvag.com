const {test}=require('node:test'),assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path');
const {JSDOM,VirtualConsole}=require('jsdom');
const app=path.resolve(__dirname,'..');
const settle=async()=>{for(let i=0;i<8;i++)await new Promise(setImmediate);};
async function mount(t){
    const errors=[],dom=new JSDOM('<style>'+fs.readFileSync(path.join(app,'components/event-style/events.css'),'utf8')+'</style><div id="app">'+fs.readFileSync(path.join(app,'ui.html'),'utf8')+'</div>',{url:'http://localhost/davvag-core/#/app/davvag-events/invitation?eventId=fixture',runScripts:'outside-only',virtualConsole:new VirtualConsole().on('jsdomError',e=>errors.push(e.message))}),w=dom.window;
    t.after(()=>{w.app?.$destroy();w.close();});w.eval(fs.readFileSync(path.join(process.cwd(),'davvag-core/localhost/apps/dock/shell/soss-routes-vue/vue.min.js'),'utf8'));w.Vue.config.errorHandler=e=>errors.push(e.message);
    for(const file of ['card-art.js','events-ui.js'])w.eval(fs.readFileSync(path.join(app,'components/event-style',file),'utf8'));
    const e={getComponent(){throw Error('Rendering a public card must not call a service');}};w.DavvagEventsUI(e,'invitation');const d=e.vue.data;
    const builder=w.DavvagCardArt.blank();builder.canvas.width=1200;builder.canvas.height=1500;
    const snapshot={id:'custom-saved',version:1,builder,...w.DavvagCardArt.compile(builder)};
    d.loading=false;d.event={id:'fixture'};d.form={title:'Our day',message:'Welcome to our celebration',contentType:'event',attendanceMode:'in_person',design:{accent:'#743d60',background:'#fcf7ee',font:'serif',sections:['message','rsvp']},modules:{rsvp:true,greetings:false,media:false},agenda:[],templateSnapshot:snapshot};
    w.app=new w.Vue({...e.vue,el:'#app'});await settle();return {w,d,e,errors,frame:()=>w.document.querySelector('.de-public-card')};
}

test('published portrait canvas uses its saved proportions and leaves activities in the page',async t=>{
    const h=await mount(t),frame=h.frame();assert.ok(frame);assert.equal(frame.style.height,'auto');assert.equal(frame.style.aspectRatio,'1200 / 1500');
    assert.match(frame.srcdoc,/viewBox="0 0 1200 1500"/);assert.match(frame.srcdoc,/script-src &#39;none&#39;/);assert.equal(frame.getAttribute('sandbox'),'');assert.equal(frame.getAttribute('referrerpolicy'),'no-referrer');
    assert.match(h.w.document.getElementById('de-activity-message').textContent,/Welcome to our celebration/);assert.match(h.w.document.getElementById('de-activity-rsvp').textContent,/Will you join us/);assert.deepEqual(h.errors,[]);
});

test('frame proportions react to landscape snapshots and ignore newer library dimensions',async t=>{
    const h=await mount(t);h.d.templates=[{...h.d.form.templateSnapshot,builder:{version:2,canvas:{width:400,height:300}}}];await settle();assert.equal(h.frame().style.aspectRatio,'1200 / 1500');
    h.d.form.templateSnapshot.builder.canvas.width=1600;h.d.form.templateSnapshot.builder.canvas.height=900;await settle();assert.equal(h.frame().style.aspectRatio,'1600 / 900');assert.match(h.frame().srcdoc,/viewBox="0 0 1600 900"/);assert.deepEqual(h.errors,[]);
});

test('legacy HTML and invalid dimensions retain the existing scrollable frame fallback',async t=>{
    const h=await mount(t);h.d.form.templateSnapshot.builder.canvas.height=0;await settle();assert.equal(h.frame().style.aspectRatio,'');assert.equal(h.frame().style.height,'');
    h.d.form.templateSnapshot={id:'legacy',version:1,html:'<article><h1>{{title}}</h1></article>',css:''};await settle();assert.equal(h.frame().style.aspectRatio,'');assert.equal(h.w.getComputedStyle(h.frame()).height,'720px');assert.match(h.frame().srcdoc,/Our day/);assert.equal(h.frame().getAttribute('sandbox'),'');assert.deepEqual(h.errors,[]);
});
