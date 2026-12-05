const {test}=require('node:test'),assert=require('node:assert/strict');
const fs=require('node:fs'),vm=require('node:vm'),crypto=require('node:crypto'),path=require('node:path');
async function failedSave(error){
    const box={window:{},location:{hash:'#/app/davvag-events/editor'},URLSearchParams,Uint8Array,crypto:crypto.webcrypto,Intl,setTimeout,clearTimeout,console};vm.createContext(box);vm.runInContext(fs.readFileSync(path.join(__dirname,'../components/event-style/events-ui.js'),'utf8'),box);
    const e={getComponent(){return {services:{SaveEvent(){return {then(){return {error(reject){reject(error);}};}}}}};}};
    box.window.DavvagEventsUI(e,'editor');await e.vue.methods.saveEvent();return e.vue.data;
}
test('PHP memory exhaustion is distinguished from a connection failure without exposing server HTML',async()=>{
    const d=await failedSave({status:500,responseText:'<b>Fatal error</b>: Allowed memory size of 1077936128 bytes exhausted in <b>/private/server/secret.php</b>'});assert.match(d.error,/server ran out of memory/);assert.match(d.error,/database procedures/);assert.equal(d.error.includes('/private/'),false);assert.equal(d.busy,false);
});
test('PHP warnings in place of JSON explain that a write may have succeeded before retrying',async()=>{
    const d=await failedSave({status:200,responseText:'<b>Deprecated</b>: Creation of dynamic property CReq::$method is deprecated\n{"success":true,"result":{"id":"fixture"}}'});assert.match(d.error,/PHP errors instead of valid JSON/);assert.match(d.error,/changes may already be saved/);assert.equal(d.error.includes('CReq'),false);
});
test('structured validation failures and ordinary connection errors keep their existing messages',async()=>{
    assert.equal((await failedSave({responseJSON:{success:false,result:{code:'CSRF',message:'Your session changed. Refresh and try again.'}}})).error,'Your session changed. Refresh and try again.');
    assert.match((await failedSave({status:0,responseText:''})).error,/Check your connection/);
});
