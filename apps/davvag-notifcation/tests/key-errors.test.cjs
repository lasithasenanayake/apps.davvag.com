const assert=require('node:assert/strict');
const fs=require('node:fs');const vm=require('node:vm');const path=require('node:path');
const app=process.env.NOTIFICATION_REVIEW_APP||path.join(process.cwd(),'davvag-core/localhost/apps/davvag-notifcation');
let exportsObject;let failPolicy=false;const requests=[];
const sandbox={URL,Promise,console,document:{baseURI:'https://fixture.example.invalid/'},window:{},WEBDOCK:{component(){return{register(fn){exportsObject={};fn(exportsObject);}}}},fetch:async(url,options)=>{
 const endpoint=new URL(url).pathname.split('/').pop();requests.push({endpoint,payload:options.body?JSON.parse(options.body):null});
 if(endpoint==='PolicyAction'&&failPolicy)return{ok:false,json:async()=>({success:false,result:{code:'invalid_private_key_configuration',message:'The saved notification keys belong to a different website tenant. In Setup, restore the original private key folder for this website.',setupRequired:true}})};
 const result=endpoint==='Setup'?{mode:'managed',keysReady:false,configurationIssue:'locator_tenant_mismatch',message:'Restore the original private key folder for this website.',configuration:{}}:{};
 return{ok:true,json:async()=>({success:true,result})};
}};
vm.createContext(sandbox);vm.runInContext(fs.readFileSync(path.join(app,'components/console/script.js'),'utf8'),sandbox);
(async()=>{
 const data=exportsObject.vue.data;const methods=exportsObject.vue.methods;
 data.policyForm.action='organizer';data.organizerForm={owner:'128',status:'verified',reason:'Fixture evidence'};
 await methods.savePolicy();let request=requests.find(r=>r.endpoint==='PolicyAction');assert.equal(request.payload.verified,true);assert.equal(request.payload.revoked,false);
 data.organizerForm.status='revoked';requests.length=0;await methods.savePolicy();request=requests.find(r=>r.endpoint==='PolicyAction');assert.equal(request.payload.verified,false);assert.equal(request.payload.revoked,true);
 failPolicy=true;data.tab='Policy';await methods.savePolicy();assert.equal(data.tab,'Setup');assert.equal(data.settingsLocked,true);assert.equal(data.setup.configurationIssue,'locator_tenant_mismatch');assert.match(data.error,/original private key folder/);assert(!data.error.includes('invalid_private_key_configuration'));
 console.log('3 key-error and organizer-status UI workflows passed; no network requests made.');
})().catch(error=>{console.error(error);process.exitCode=1;});
