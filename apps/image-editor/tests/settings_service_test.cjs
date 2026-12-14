'use strict';
const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const vm=require('node:vm');
const app=path.resolve(__dirname,'..');
const settle=()=>new Promise(resolve=>setImmediate(resolve));
function raw(value, failed=false) {
    // The dock's service object deliberately has no catch/finally methods.
    return { then(callback) { if (!failed) callback(value); return this; }, error(callback) { if (failed) callback(value); return this; } };
}
function harness() {
    let options, settings={textAgentCode:'svg-text',imageAgentCode:'svg-image',defaultMode:'image'}, error=null, semanticFailure=false, lastBody;
    const agents=[{agentCode:'svg-text',name:'Text fixture',model:'text-model',imageInput:false,referenceRequired:false},{agentCode:'svg-image',name:'Image fixture',model:'unlimited-svg',imageInput:true,referenceRequired:true}];
    const api={services:{
        SvgSettings() { return error?raw(error,true):raw({success:true,result:{settings,agents}}); },
        SaveSvgSettings(body) { lastBody=body;if(error)return raw(error,true);if(semanticFailure)return raw({success:false,result:{message:'Invalid agent'}});settings={...body};return raw({success:true,result:{settings}}); }
    }};
    const sandbox={Promise,Error,document:{getElementById(){return true;}},WEBDOCK:{component:()=>({register(factory){const component={getComponent:()=>api};factory(component);options=component.vue;}})}};
    vm.runInNewContext(fs.readFileSync(path.join(app,'components/settings/script.js'),'utf8'),sandbox);
    return { get options(){return options;},setError(value){error=value;},setSemanticFailure(){semanticFailure=true;},get settings(){return settings;},get lastBody(){return lastBody;} };
}
test('both mappings and default load, save and reload with raw Webdock services',async()=>{
    const h=harness(),screen=h.options;
    assert.doesNotThrow(()=>screen.onReady());await settle();
    assert.equal(screen.data.loaded,true);assert.equal(screen.data.loading,false);assert.equal(screen.data.textAgentCode,'svg-text');assert.equal(screen.data.imageAgentCode,'svg-image');assert.equal(screen.data.defaultMode,'image');
    screen.data.textAgentCode='';assert.doesNotThrow(()=>screen.methods.save());await settle();
    assert.equal(screen.data.saved,true);assert.equal(screen.data.saving,false);assert.equal(h.settings.imageAgentCode,'svg-image');assert.equal(h.settings.textAgentCode,'');
    assert.equal(Object.keys(h.lastBody).sort().join(','),'defaultMode,imageAgentCode,textAgentCode');
    screen.methods.load();await settle();assert.equal(screen.data.textAgentCode,'');assert.equal(screen.data.imageAgentCode,'svg-image');
});
test('raw HTTP errors retain both mappings and default mode',async()=>{
    const h=harness(),screen=h.options;screen.onReady();await settle();
    screen.data.textAgentCode='';screen.data.defaultMode='text';h.setError({responseJSON:{success:false,result:{message:'Administrator access is required.'}}});
    screen.methods.save();await settle();assert.equal(screen.data.textAgentCode,'');assert.equal(screen.data.imageAgentCode,'svg-image');assert.equal(screen.data.defaultMode,'text');assert.match(screen.data.error,/Administrator access/);assert.equal(screen.data.saving,false);
    h.setError({responseText:JSON.stringify({result:'Settings temporarily unavailable'})});screen.methods.load();await settle();assert.match(screen.data.error,/temporarily unavailable/);assert.equal(screen.data.loading,false);
});
test('incompatible and missing agents are identified separately for each mode',async()=>{
    const h=harness(),screen=h.options;screen.onReady();await settle();
    assert.equal(screen.computed.textAgents.call(screen.data).map(a=>a.agentCode).join(','),'svg-text');assert.equal(screen.computed.imageAgents.call(screen.data).map(a=>a.agentCode).join(','),'svg-image');
    screen.data.textAgentCode='svg-image';assert.equal(screen.computed.invalidTextAgent.call(screen.data),true);screen.data.textAgentCode='svg-text';screen.data.imageAgentCode='missing';assert.equal(screen.computed.invalidImageAgent.call(screen.data),true);
});
test('semantic failures do not report saved mappings',async()=>{
    const h=harness(),screen=h.options;screen.onReady();await settle();h.setSemanticFailure();screen.methods.save();await settle();
    assert.equal(screen.data.saved,false);assert.equal(screen.data.saving,false);assert.match(screen.data.error,/Invalid agent/);
});
test('Settings is a child route and uses the Image Editor API',()=>{
    const descriptor=JSON.parse(fs.readFileSync(path.join(app,'app.json'),'utf8'));
    assert.equal(descriptor.configuration.webdock.routes.partials['/settings'],'settings');
    assert.ok(descriptor.components.settings);
    assert.ok(descriptor.configuration.dock.subapps.some(item=>item.name==='Settings'&&item.path==='#/app/image-editor/settings'));
    const api=JSON.parse(fs.readFileSync(path.join(app,'services/api/component.json'),'utf8'));
    assert.equal(api.serviceHandler.methods.SvgSettings.method,'GET');assert.equal(api.serviceHandler.methods.SaveSvgSettings.method,'POST');
    assert.ok(fs.readFileSync(path.join(app,'components/editor/partial.html'),'utf8').includes('href="#/app/image-editor/settings"'));
});
test('legacy URL redirects to the integrated Settings screen',()=>{
    let redirected;
    const legacy=path.resolve(app,'../image-editor-settings');
    const descriptor=JSON.parse(fs.readFileSync(path.join(legacy,'app.json'),'utf8'));assert.ok(!descriptor.tags.includes('showindock'));
    const sandbox={window:{location:{replace(value){redirected=value;}}},WEBDOCK:{component:()=>({register(factory){const component={};factory(component);component.vue.onReady();}})}};
    vm.runInNewContext(fs.readFileSync(path.join(legacy,'components/settings/script.js'),'utf8'),sandbox);
    assert.equal(redirected,'#/app/image-editor/settings');
});
