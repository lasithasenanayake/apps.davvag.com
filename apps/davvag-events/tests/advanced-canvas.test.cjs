const {test}=require('node:test'),assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path');
const {JSDOM,VirtualConsole}=require('jsdom');
const app=path.resolve(__dirname,'..'),copy=v=>JSON.parse(JSON.stringify(v));
const settle=async()=>{for(let i=0;i<15;i++)await new Promise(setImmediate);};
const base={id:'wedding-v1',version:1,occasion:'wedding',name:'Starter',custom:false,html:'<h1>{{title}}</h1>',css:'',design:{accent:'#743d60',background:'#fcf7ee',font:'serif',sections:[]}};
async function mount(t,saved=null){
    const errors=[],calls=[],files=[];const dom=new JSDOM('<!doctype html><div id="app">'+fs.readFileSync(path.join(app,'ui.html'),'utf8')+'</div>',{url:'http://localhost/davvag-core/#/app/davvag-events/template-editor'+(saved?'?templateId='+saved.id+'&templateVersion='+saved.version:''),runScripts:'outside-only',virtualConsole:new VirtualConsole().on('jsdomError',e=>errors.push(e.message))});
    const w=dom.window;t.after(()=>{if(w.app)w.app.$destroy();w.close();});w.confirm=()=>true;
    w.URL.createObjectURL=blob=>{files.push({blob});return 'blob:art';};w.URL.revokeObjectURL=()=>{};w.HTMLAnchorElement.prototype.click=function(){files.at(-1).name=this.download;};
    w.eval(fs.readFileSync(path.join(process.cwd(),'davvag-core/localhost/apps/dock/shell/soss-routes-vue/vue.min.js'),'utf8'));w.Vue.config.errorHandler=e=>errors.push(e.message);
    for(const file of ['card-art.js','card-art-presets.js','events-ui.js'])w.eval(fs.readFileSync(path.join(app,'components/event-style',file),'utf8'));
    const response=result=>({then(fn){fn({success:true,result});return {error(){}};}}),services={};
    for(const name of ['Session','TemplateWallet','SaveTemplate'])services[name]=input=>{calls.push({name,input:copy(input)});if(name==='Session')return response({actor:{id:'101',admin:false},csrf:'fixture',templates:[copy(base),...(saved?[copy(saved)]:[])],occasions:[],setup:{}});if(name==='TemplateWallet')return response({available:false,owned:[],usedTemplates:[]});return response({...copy(input),id:input.id||'custom-art',version:(input.version||0)+1,ownedByMe:true,custom:true});};
    const e={getComponent:()=>({services}),getShellComponent:()=>null};w.DavvagEventsUI(e,'template-editor');w.app=new w.Vue({...e.vue,el:'#app'});e.vue.onReady(w.app);await settle();
    return {w,d:e.vue.data,m:e.vue.methods,e,document:w.document,errors,calls,files,Art:w.DavvagCardArt};
}
function geometry(h){
    const w=h.w;
    w.SVGElement.prototype.getScreenCTM=function(){const z=h.d.artZoom;return {a:z,b:0,c:0,d:z,e:100,f:100,inverse(){return {a:1/z,b:0,c:0,d:1/z,e:-100/z,f:-100/z};}};};
    w.SVGElement.prototype.createSVGPoint=function(){return {x:0,y:0,matrixTransform(m){return {x:m.a*this.x+m.c*this.y+m.e,y:m.b*this.x+m.d*this.y+m.f};}};};
    w.SVGElement.prototype.getBBox=function(){return {x:0,y:0,width:100,height:60};};
    w.SVGElement.prototype.getBoundingClientRect=function(){const id=this.getAttribute('data-art-id'),row=h.Art.flatten(h.d.templateForm.builder.nodes).find(r=>r.node.id===id),m=row?row.node.motion:{x:0,y:0,sx:1,sy:1},z=h.d.artZoom;return {left:100+m.x*z,top:100+m.y*z,right:100+m.x*z+100*m.sx*z,bottom:100+m.y*z+60*m.sy*z,width:100*m.sx*z,height:60*m.sy*z};};
    const board=h.document.querySelector('.de-art-board');board.getBoundingClientRect=()=>({left:100,top:100,right:580,bottom:700,width:480,height:600});
}
function pointer(h,type,x,y){h.document.dispatchEvent(new h.w.MouseEvent(type,{clientX:x,clientY:y,bubbles:true}));}
test('reference starter opens with editable text, vector artwork, gradients and native inspector controls',async t=>{
    const h=await mount(t);h.m.artExample();await settle();assert.equal(h.d.designerMode,'art');assert.ok(h.document.querySelector('.de-art-board svg'));const all=h.Art.flatten(h.d.templateForm.builder.nodes,true),texts=all.filter(r=>r.node.tag==='text');assert.equal(texts.length,8);assert.ok(h.document.querySelector('linearGradient'));assert.ok(h.document.querySelector('radialGradient'));assert.match(h.document.querySelector('.de-art-board').textContent,/Merry Christmas/);
    const title=texts.find(r=>r.node.text==='Merry Christmas').node;h.m.artSelect(title);await settle();assert.equal(h.document.getElementById('de-art-text').value,'Merry Christmas');assert.equal(h.m.artValue('fill',''),'#743d60');title.text='Peace and joy, Maya';h.m.artSetProp('font-style','italic');await settle();assert.match(h.document.querySelector('.de-art-board').textContent,/Peace and joy, Maya/);const symbol=all.find(r=>r.node.tag==='use').node;h.m.artSelect(symbol);h.m.artExpandSymbol();await settle();assert.equal(h.e.vue.computed.artPrimary().tag,'g');assert.ok(h.Art.flatten(h.e.vue.computed.artPrimary().children).some(r=>r.node.tag==='path'));assert.deepEqual(h.errors,[]);
});
test('canvas drag continues across SVG redraws, resize uses proportions, and drawing supports multiple points',async t=>{
    const h=await mount(t);h.m.startArtCanvas();h.d.templateForm.builder.nodes=[];h.m.artAdd('rect');await settle();geometry(h);const node=h.d.templateForm.builder.nodes[0],target=h.document.querySelector('[data-art-id] rect');h.m.artPointerDown({button:0,clientX:110,clientY:110,target,preventDefault(){}});
    pointer(h,'pointermove',150,150);await settle();pointer(h,'pointermove',190,170);await settle();pointer(h,'pointerup',190,170);assert.equal(node.motion.x,200);assert.equal(node.motion.y,150);assert.equal(h.d.artDragging,false);
    h.m.artResize({clientX:200,clientY:200,preventDefault(){},stopPropagation(){}});h.document.dispatchEvent(new h.w.MouseEvent('pointermove',{clientX:220,clientY:220,shiftKey:true}));await settle();pointer(h,'pointerup',220,220);assert.equal(node.motion.sx,node.motion.sy);assert.ok(node.motion.sx>1);
    h.d.artTool='draw';h.m.artPointerDown({button:0,clientX:120,clientY:120,target:h.document.querySelector('svg'),preventDefault(){}});pointer(h,'pointermove',140,150);await settle();pointer(h,'pointermove',160,180);await settle();pointer(h,'pointerup',160,180);assert.equal((h.d.templateForm.builder.nodes.at(-1).props.d.match(/L/g)||[]).length,2);assert.equal(h.d.artTool,'select');assert.deepEqual(h.errors,[]);
});
test('layers group, duplicate, reorder, hide, lock, ungroup and undo without flattening artwork',async t=>{
    const h=await mount(t);h.m.startArtCanvas();h.d.templateForm.builder.nodes=[];h.m.artAdd('rect');const one=h.d.templateForm.builder.nodes[0];h.m.artAdd('ellipse');const two=h.d.templateForm.builder.nodes[1];h.m.artSelect(one);h.m.artSelect(two,{shiftKey:true});h.m.artGroup();const group=h.d.templateForm.builder.nodes[0];assert.equal(group.tag,'g');assert.equal(group.children.length,2);
    h.m.artDuplicate();assert.equal(h.d.templateForm.builder.nodes.length,2);assert.notEqual(h.d.templateForm.builder.nodes[0].id,h.d.templateForm.builder.nodes[1].id);h.m.artOrder('back');assert.equal(h.d.templateForm.builder.nodes[0].id,h.d.artSelection[0]);h.m.artToggle(h.d.templateForm.builder.nodes[0],'hidden');assert.ok(h.Art.compile(h.d.templateForm.builder).html.includes('display="none"'));
    h.m.artToggle(h.d.templateForm.builder.nodes[0],'hidden');h.m.artUngroup();assert.equal(h.d.templateForm.builder.nodes.length,3);h.m.undoDesign();assert.equal(h.d.templateForm.builder.nodes.length,2);await settle();assert.deepEqual(h.errors,[]);
});
test('gradient colours, text typography and canvas dimensions persist through save and direct reopen',async t=>{
    const h=await mount(t);h.m.startArtCanvas();h.d.templateForm.builder.nodes=[];h.m.artAdd('rect');h.m.artSetPaint('linear');h.m.artSetGradient(0,'stop-color','#112233');h.m.artGradientDirection('horizontal');h.m.artAdd('text');let text=h.d.templateForm.builder.nodes.at(-1);text.text='Made just for you';h.m.artSetProp('letter-spacing',4);h.d.templateForm.builder.canvas.width=1500;h.d.templateForm.builder.canvas.height=1200;
    await h.m.saveTemplate();const payload=h.calls.find(c=>c.name==='SaveTemplate').input;assert.equal(payload.builder.version,2);assert.ok(payload.html.includes('<svg'));assert.ok(payload.html.includes('#112233'));assert.ok(payload.html.includes('Made just for you'));const reopened=await mount(t,copy(h.d.templateForm));assert.equal(reopened.d.designerMode,'art');assert.equal(reopened.d.templateForm.builder.canvas.width,1500);assert.ok(reopened.document.querySelector('.de-art-board svg'));assert.deepEqual(h.errors,[]);assert.deepEqual(reopened.errors,[]);
});

test('fractional image and text measurements remain valid for native form submission after resizing',async t=>{
    const h=await mount(t);h.m.startArtCanvas();h.d.templateForm.builder.nodes=[];h.m.artAdd('image');
    const image=h.d.templateForm.builder.nodes[0];image.props.href='data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lS8AAAAASUVORK5CYII=';
    image.props.width=401.25;image.props.height=299.75;Object.assign(image.motion,{x:10.125,y:250.375,rotation:12.25,sx:1.845957946,sy:1.984321567});await settle();
    const form=h.document.querySelector('form.de-visual-editor');
    assert.equal(form.checkValidity(),true,Array.from(form.querySelectorAll('input:invalid')).map(i=>i.parentElement.textContent.trim()).join(', '));
    image.motion.sx=0.01;await settle();assert.equal(form.checkValidity(),false,'The minimum scale is still enforced');image.motion.sx=1.845957946;
    h.d.templateForm.builder.canvas.width=1200.5;await settle();assert.equal(form.checkValidity(),false,'Canvas pixels still require whole numbers');h.d.templateForm.builder.canvas.width=1200;
    h.m.artAdd('text');const text=h.d.templateForm.builder.nodes[1];Object.assign(text.motion,{x:23.125,y:59.75,sx:0.825713,sy:1.135794});text.props['font-size']=42.375;text.props['letter-spacing']=1.125;text.props['stroke-width']=0.375;text.leading=1.325;await settle();
    assert.equal(form.checkValidity(),true,Array.from(form.querySelectorAll('input:invalid')).map(i=>i.parentElement.textContent.trim()).join(', '));
    form.requestSubmit();await settle();assert.equal(h.calls.filter(c=>c.name==='SaveTemplate').length,1);
    const reopened=await mount(t,copy(h.d.templateForm));assert.equal(reopened.d.templateForm.builder.nodes[0].motion.sx,1.845957946);assert.equal(reopened.d.templateForm.builder.nodes[1].props['font-size'],42.375);assert.deepEqual(h.errors,[]);assert.deepEqual(reopened.errors,[]);
});
test('SVG/HTML import resolves local CSS and rejects executable or network-dependent artwork',async t=>{
    const h=await mount(t);const html='<html><head><link rel="stylesheet" href="card.css"></head><body><svg width="1200" height="1500"><defs><linearGradient id="sky"><stop class="top"/><stop offset="1" class="bottom"/></linearGradient></defs><rect width="1200" height="1500" fill="#ffffff"/><rect x="50" y="50" width="1100" height="400" class="art"/><text x="600" y="700" class="words">A special greeting</text></svg></body></html>',css='.top{stop-color:#eee2df}.bottom{stop-color:#f5eddf}.art{fill:url("#sky")}.words{fill:#743d60;font-family:Georgia,serif;font-size:80px;text-anchor:middle}';
    await h.m.artImport({target:{files:[new h.w.File([html],'card.html'),new h.w.File([css],'card.css')],value:''}});await settle();assert.equal(h.d.designerMode,'art');assert.match(h.document.querySelector('.de-art-board').textContent,/A special greeting/);assert.equal(h.d.templateForm.builder.nodes.filter(n=>n.tag==='text')[0].props['font-size'],80);
    for(const unsafe of ['<svg><script>alert(1)</script></svg>','<svg><rect onload="bad()"/></svg>','<svg><foreignObject><div>bad</div></foreignObject></svg>','<svg><image href="https://untrusted.example/x.png"/></svg>'])assert.throws(()=>h.Art.parse(unsafe,''));assert.throws(()=>h.Art.parse('<svg/>','@import "https://untrusted.example/style.css";'));assert.deepEqual(h.errors,[]);
});
test('HTML and SVG downloads retain vector layers and do not include editor handles',async t=>{
    const h=await mount(t);h.m.artExample();await settle();h.m.artExportSvg();h.m.exportCard();
    const outputs=await Promise.all(h.files.map(f=>new Promise(resolve=>{const r=new h.w.FileReader();r.onload=()=>resolve(r.result);r.readAsText(f.blob);})));
    assert.match(h.files[0].name,/\.svg$/);assert.match(h.files[1].name,/\.html$/);for(const output of outputs){assert.ok(output.includes('<svg'));assert.ok(output.includes('Merry Christmas'));assert.ok(output.includes('<linearGradient'));assert.equal(output.includes('data-art-id'),false);assert.equal(output.includes('de-art-resize'),false);}assert.deepEqual(h.errors,[]);
});
test('additional SVG illustrations are added as independent groups without replacing existing artwork',async t=>{
    const h=await mount(t);h.m.startArtCanvas();const initial=h.d.templateForm.builder.nodes.length,source='<svg viewBox="0 0 24 24"><defs><linearGradient id="gold"><stop stop-color="#aa6600"/><stop offset="1" stop-color="#ffdd88"/></linearGradient></defs><path d="M0 0L24 0L12 24Z" fill="url(#gold)"/></svg>';
    for(let i=0;i<2;i++)await h.m.artImport({target:{files:[new h.w.File([source],'small-illustration.svg')],value:''}},true);
    await settle();assert.equal(h.d.templateForm.builder.nodes.length,initial+2);const first=h.d.templateForm.builder.nodes.at(-2),second=h.d.templateForm.builder.nodes.at(-1);assert.equal(first.tag,'g');assert.notEqual(first.id,second.id);assert.doesNotThrow(()=>h.Art.normalise(h.d.templateForm.builder));assert.deepEqual(h.errors,[]);
});
test('typed scene rendering rejects property injection, cycles and missing gradient references',async t=>{
    const h=await mount(t),b=h.Art.blank(),n=h.Art.create('rect',b.canvas);b.nodes=[n];n.props.onload='bad()';assert.throws(()=>h.Art.render(b,true));delete n.props.onload;n.props.fill='url(https://untrusted.example)';assert.throws(()=>h.Art.compile(b));n.props.fill='url(#art-missing)';assert.throws(()=>h.Art.compile(b));n.tag='use';n.props={id:'art-loop',href:'#art-loop'};assert.throws(()=>h.Art.compile(b));assert.deepEqual(h.errors,[]);
});


test('fixed message boxes expose width, height and wrapping, and persist in saved templates',async t=>{
    const h=await mount(t);h.m.artExample();const text=h.Art.flatten(h.d.templateForm.builder.nodes).find(r=>r.node.tag==='text').node;h.m.artSelect(text);h.m.artToggleTextBox(true);text.binding='message';h.d.templateForm.message='A blessed Christmas. '+('A long message with Sinhala සිංහල and new lines. '.repeat(8))+'\nA final line.';await settle();
    function input(label){return [...h.document.querySelectorAll('label')].find(l=>l.textContent.startsWith(label)).querySelector('input');}
    const width=input('Text box width'),height=input('Text box height');width.value='960.5';width.dispatchEvent(new h.w.Event('input',{bubbles:true}));height.value='220.25';height.dispatchEvent(new h.w.Event('input',{bubbles:true}));await settle();
    assert.equal(text.textBox.width,960.5);assert.equal(text.textBox.height,220.25);let object=h.document.querySelector('.de-art-board foreignObject');assert.equal(object.getAttribute('width'),'960.5');assert.equal(object.getAttribute('height'),'220.25');assert.equal(object.firstElementChild.firstElementChild.style.whiteSpace,'pre-wrap');assert.match(object.textContent,/A final line/);
    await h.m.saveTemplate();const payload=h.calls.find(c=>c.name==='SaveTemplate').input;assert.equal(h.Art.flatten(payload.builder.nodes).find(r=>r.node.id===text.id).node.textBox.width,960.5);const reopened=await mount(t,copy(h.d.templateForm));const saved=reopened.Art.flatten(reopened.d.templateForm.builder.nodes).find(r=>r.node.id===text.id).node;assert.equal(saved.textBox.height,220.25);
    const message='<img src=x onerror=alert(1)> {{venue}} [media]\n'+('ContinuousText'.repeat(40));const document=h.w.DavvagEventCards.document(h.d.templateForm,{message},h.d.templateForm.design,true);assert.match(document,/foreignObject/);assert.match(document,/overflow-wrap:anywhere/);assert.match(document,/&lt;img/);assert(!document.includes('<img src=x'));assert(!document.includes('needs valid card HTML'));
    h.m.artToggleTextBox(false);await settle();assert.equal(h.document.querySelector('.de-art-board foreignObject'),null);assert.deepEqual(h.errors,[]);assert.deepEqual(reopened.errors,[]);
});

test('text box resize changes wrapping dimensions without scaling the font, and SVG export imports safely',async t=>{
    const h=await mount(t);h.m.startArtCanvas();h.d.templateForm.builder.nodes=[];h.m.artAdd('text');await settle();geometry(h);const text=h.d.templateForm.builder.nodes[0],before=copy(text.textBox),font=text.props['font-size'];
    h.m.artResize({clientX:250,clientY:250,preventDefault(){},stopPropagation(){}});pointer(h,'pointermove',270,280);pointer(h,'pointerup',270,280);await settle();assert(text.textBox.width>before.width);assert(text.textBox.height>before.height);assert.equal(text.props['font-size'],font);assert.equal(text.motion.sx,1);assert.equal(text.motion.sy,1);
    text.text='Literal <script> text and සිංහල';const markup=h.Art.render(h.d.templateForm.builder,false,{}),roundtrip=h.Art.parse(markup,'');const imported=h.Art.flatten(roundtrip.nodes).find(r=>r.node.tag==='text').node;assert.equal(imported.textBox.width,text.textBox.width);assert.equal(imported.textBox.height,text.textBox.height);assert.equal(imported.text,text.text);
    for(const box of [{width:0},{height:-1},{wrap:'false'},{overflow:'scroll;position:fixed'}]){const bad=copy(h.d.templateForm.builder);bad.nodes[0].textBox=box;assert.throws(()=>h.Art.render(bad,true));}
    assert.throws(()=>h.Art.parse(markup.replace('<div xmlns=','<script>alert(1)</script><div xmlns='),''));assert.deepEqual(h.errors,[]);
});
