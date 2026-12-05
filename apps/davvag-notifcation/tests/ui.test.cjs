/* Functional DOM tests for our own fixture; does not control any user browser. */
const {JSDOM,VirtualConsole,requestInterceptor,CookieJar}=require('jsdom');
const {spawn,execFileSync}=require('node:child_process');
const fs=require('node:fs');const path=require('node:path');const assert=require('node:assert/strict');
const root=process.env.DAVVAG_NOTIFICATION_FRAMEWORK_ROOT||process.cwd();
const php=process.env.DAVVAG_TEST_PHP||(process.platform==='win32'?'C:/xampp/php/php.exe':'php');
let checks=0;function check(value,message){assert.ok(value,message);checks++;console.log('PASS '+message);}
async function until(predicate,message,timeout=10000){let start=Date.now();while(!predicate()){if(Date.now()-start>timeout)throw Error(message);await new Promise(r=>setTimeout(r,30));}}
const initEnv={...process.env,XDEBUG_MODE:'off'};for(const key of ['DAVVAG_NOTIFICATION_TEST_DOMAIN','DAVVAG_NOTIFICATION_TEST_TENANT','DAVVAG_NOTIFICATION_KEY_FILE','DAVVAG_NOTIFICATION_IDENTITY_KEY_FILE'])delete initEnv[key];
const fixture=JSON.parse(execFileSync(php,[path.join(__dirname,'ui-init.php')],{cwd:root,env:initEnv,encoding:'utf8'}));
const env={...initEnv,DAVVAG_NOTIFICATION_TEST_DOMAIN:fixture.domain,DAVVAG_NOTIFICATION_TEST_TENANT:fixture.tenant,DAVVAG_NOTIFICATION_KEY_FILE:fixture.keyFile,DAVVAG_NOTIFICATION_IDENTITY_KEY_FILE:fixture.keyFile,DAVVAG_NOTIFICATION_PRIVATE_DIR:fixture.privateDirectory,DAVVAG_NOTIFICATION_UI_FIXTURE:'1'};
const server=spawn(php,['-S','127.0.0.1:8127',path.join(__dirname,'ui-server.php')],{cwd:root,env,stdio:['ignore','pipe','pipe'],windowsHide:true});
let serverLog='';server.stderr.on('data',s=>{serverLog+=s.toString();});let dom;
(async()=>{
  try{
    await until(()=>serverLog.includes('started')||server.exitCode!==null,'Fixture HTTP server did not start');
    assert.equal(server.exitCode,null,serverLog);const url='http://127.0.0.1:8127/';const jar=new CookieJar();
    async function fixtureFetch(input,options={}){
      const target=new URL(String(input),url);assert.equal(target.origin,'http://127.0.0.1:8127','UI test cannot make external requests');
      const headers=new Headers(options.headers);const cookie=await jar.getCookieString(target.href);if(cookie)headers.set('Cookie',cookie);if((options.method||'GET')==='POST')headers.set('Origin',target.origin);
      const response=await fetch(target,{...options,headers,signal:AbortSignal.timeout(10000)});for(const value of response.headers.getSetCookie())await jar.setCookie(value,target.href);return response;
    }
    const resources={interceptors:[requestInterceptor(request=>{assert.equal(new URL(request.url).origin,'http://127.0.0.1:8127');})]};
    const errors=[];const virtual=new VirtualConsole();virtual.on('jsdomError',e=>errors.push(e.message));virtual.on('error',e=>errors.push(String(e)));
    const html=await (await fixtureFetch(url)).text();assert.ok(!html.includes('Fatal error'),html.slice(0,1000));
    dom=new JSDOM(html,{url,runScripts:'dangerously',resources,cookieJar:jar,virtualConsole:virtual,beforeParse(window){window.fetch=fixtureFetch;}});
    await until(()=>dom.window.fixtureVm&&dom.window.fixtureVm.csrf&&!dom.window.fixtureVm.busy,'Console did not initialize').catch(e=>{throw Error(e.message+'; '+errors.join('; ')+'; '+serverLog);});
    const vm=dom.window.fixtureVm;await vm.$nextTick();check(dom.window.document.querySelector('h1').textContent==='Notifications'&&!vm.error,'Vue mounts actual console and authenticated session');
    check(dom.window.document.querySelectorAll('.dn-metrics article').length===6&&vm.health.counts.uncertain===1,'dashboard renders fixture health and evidence counts');
    await vm.loadHistory(0);vm.tab='History';await vm.$nextTick();check(vm.history.length===7&&dom.window.document.querySelectorAll('tbody tr').length===7,'server-filtered history renders masked rows');
    const held=vm.history.find(r=>r.state==='pending_review');await vm.showDetail(held.id);check(!JSON.stringify(vm.detail).includes('credential=')&&!('payload' in vm.detail.delivery),'detail shows safe timeline without sensitive payload');
    const uncertain=vm.history.find(r=>r.state==='uncertain');await vm.showDetail(uncertain.id);vm.reason='Fictional provider reconciliation reference';await vm.uncertainReview();check(!vm.error&&vm.detail.delivery.state==='uncertain'&&vm.notice.includes('preserved'),'uncertain review records evidence without authorizing blind replay');await vm.showDetail(held.id);
    vm.reason='Fictional reviewed consent evidence';await vm.review(true);check(vm.detail.delivery.state==='queued'&&!vm.error,'moderation approval workflow commits an audited state');await vm.cancel();check(vm.detail.delivery.state==='cancelled','cancel workflow blocks eligible unsent notification');
    vm.tab='Templates';vm.newTemplate();let template=JSON.parse(vm.templateJson);template.template='notification-ui-fixture';vm.templateJson=JSON.stringify(template);vm.previewJson=JSON.stringify({name:'<script>fictional</script>'});await vm.previewTemplate();await vm.$nextTick();check(vm.preview.html.includes('&lt;script&gt;')&&dom.window.document.querySelector('iframe').getAttribute('sandbox')==='','template preview escapes fixtures in an isolated iframe');
    await vm.saveTemplate();check(!vm.error&&vm.templates.some(t=>t.template==='notification-ui-fixture'),'template editor saves a new immutable version');let record=vm.templates.find(t=>t.template==='notification-ui-fixture');await vm.templateStatus(record,'published');check(record.status==='published'&&!vm.error,'published template state is persisted');
    vm.tab='Providers';vm.editProvider('email');let provider=JSON.parse(vm.providerJson);provider.host='smtp.example.invalid';provider.password='fictional-ui-secret';vm.providerJson=JSON.stringify(provider);await vm.saveProvider();check(!vm.error&&vm.settings.providers.email.passwordConfigured&&!JSON.stringify(vm.settings).includes('fictional-ui-secret'),'provider save returns masked secrets');
    vm.editProvider('email');provider=JSON.parse(vm.providerJson);provider.password='';vm.providerJson=JSON.stringify(provider);await vm.saveProvider();check(!vm.error&&vm.settings.providers.email.passwordConfigured,'blank secret keeps the stored secret through UI workflow');
    vm.tab='Policy';vm.policyForm.action='suppress';vm.policyJson=JSON.stringify({channel:'email',recipient:'blocked-fixture@example.invalid',purpose:'invitation',reason:'Fictional complaint evidence'});await vm.savePolicy();check(!vm.error&&vm.policy.suppressions.length===1,'policy workflow stores suppression and audit metadata');
    vm.tab='Providers';vm.testRecipient='verified-test@example.invalid';await vm.testSend();check(!vm.error&&vm.notice.includes('Durable request'),'verified test send only creates durable queued work');
    vm.tab='Operations';vm.limitsJson=JSON.stringify(vm.settings.limits);vm.recipientsJson=JSON.stringify(vm.settings.testRecipients);vm.readinessJson=JSON.stringify({spf:'Manual fixture only; DNS not verified'});await vm.saveOperations();check(!vm.error&&vm.settings.readiness.spf.includes('not verified'),'operations settings preserve explicit readiness evidence');
    const denied=await fixtureFetch('components/davvag-notifcation/admin/service/SaveSettings',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({revision:vm.settings.revision,paused:false})});const deniedBody=await denied.json();check(denied.status===403&&deniedBody.result.code==='csrf_failed','mutating endpoint denies a browser request without session CSRF');
    vm.select('Setup');await vm.$nextTick();const identity=vm.setup.identityKeyId;await vm.initializeKeys();check(!vm.error&&vm.setup.mode==='managed'&&vm.settings.providers.email.passwordConfigured,'Setup adopts existing server keys and keeps encrypted provider settings');
    vm.setupForm.publicUrl='https://public.example.invalid/tenant';await vm.saveSetup();check(!vm.error&&vm.setup.configuration.publicUrl==='https://public.example.invalid/tenant','Setup saves public URL independently of administration origin');
    const oldKey=vm.setup.encryptionKeyId;dom.window.confirm=()=>true;await vm.rotateKeys();check(!vm.error&&vm.setup.encryptionKeyId!==oldKey&&vm.setup.identityKeyId===identity&&vm.setup.oldKeyCount===1,'Setup rotates encryption files while preserving identity and old keys');
    await vm.reencrypt();check(!vm.error&&vm.reencryption.reencrypted>0&&vm.settings.providers.email.passwordConfigured,'Setup re-encrypts stored records in a bounded batch');
    await vm.configureCron('generate');const cronToken=vm.cronToken;check(!vm.error&&/^dncron_[a-f0-9]{64}$/.test(cronToken)&&vm.cron.enabled,'Setup generates cron access token without changing dispatch settings');
    const sessionStatus=await (await fixtureFetch('components/davvag-notifcation/admin/service/Session')).json();check(!JSON.stringify(sessionStatus).includes(cronToken)&&sessionStatus.result.cron.configured,'session returns cron status without redisplaying the secret');
    const cronUrl='components/davvag-notifcation/cron/service/Run';const cronCall=key=>{const url=new URL(cronUrl,dom.window.document.baseURI);url.searchParams.set('limit','1');url.searchParams.set('maxSeconds','1');if(key)url.searchParams.set('cronKey',key);return fixtureFetch(url.href);};
    await vm.$nextTick();const serviceField=Array.from(dom.window.document.querySelectorAll('label')).find(label=>label.textContent.startsWith('Service URL')).querySelector('input');check(serviceField.value===vm.cronUrl&&new URL(serviceField.value).searchParams.get('cronKey')===cronToken,'Service URL displays a complete authenticated GET URL after token generation');
    let cronResponse=await cronCall();check(cronResponse.status===401&&(await cronResponse.json()).result.code==='cron_authentication_failed','real HTTP cron route rejects a logged-in browser without machine credential');
    cronResponse=await cronCall(cronToken);let cronBody=await cronResponse.json();check(cronResponse.status===200&&cronBody.success&&cronBody.result.paused&&cronBody.result.processed===0,'real GET cron route accepts URL token and respects paused dispatch');
    await vm.configureCron('generate');cronResponse=await cronCall(cronToken);check(!vm.error&&vm.cronToken!==cronToken&&cronResponse.status===401,'replacing cron token invalidates previous scheduler credentials');
    const replacement=vm.cronToken;await vm.configureCron('disable');cronResponse=await cronCall(replacement);check(!vm.error&&!vm.cron.enabled&&!vm.cronToken&&cronResponse.status===401,'Setup disables subsequent HTTP cron access');
    check(!errors.length,'console workflows have no DOM runtime errors: '+errors.join('; '));
    console.log('Verified '+checks+' functional DOM/UI workflows; no user browser or real transport used.');
  }finally{
    if(dom)dom.window.close();server.kill();await new Promise(r=>{if(server.exitCode!==null)return r();server.once('exit',r);setTimeout(r,2000);});
    execFileSync(php,[path.join(__dirname,'ui-cleanup.php')],{cwd:root,env,stdio:['ignore','pipe','pipe']});
  }
})().catch(error=>{console.error(error.stack);process.exitCode=1;});
