const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const framework = path.resolve(process.argv[2] || path.join(__dirname, '../../../../../..'));
const { JSDOM } = require(path.join(framework, 'davvag-core/localhost/apps/davvag-events/tests/node_modules/jsdom'));
const app = path.resolve(__dirname, '..');
const html = fs.readFileSync(path.join(app, 'components/settings-console/partial.html'), 'utf8');
const js = fs.readFileSync(path.join(app, 'components/settings-console/script.js'), 'utf8');
const vue = fs.readFileSync(path.join(framework, 'davvag-core/localhost/apps/dock/shell/soss-routes-vue/vue.min.js'), 'utf8');

async function main() {
    const dom = new JSDOM('<main id="settings">' + html + '</main>', { url: 'https://example.test/', runScripts: 'outside-only' });
    const w = dom.window, requests = [], errors = [];
    w.console.error = (...args) => errors.push(args.join(' '));
    w.eval(vue);
    const services = {};
    ['Settings', 'SaveSettings', 'CheckConnection'].forEach(method => {
        services[method] = body => {
            const request = { method, body: JSON.parse(JSON.stringify(body)) };
            requests.push(request);
            return { then(callback) { request.resolve = callback; return this; }, error(callback) { request.reject = callback; return this; } };
        };
    });
    const component = { getComponent: () => ({ services }), getAppId: () => 'chat-agent' };
    w.WEBDOCK = { component: () => ({ register: callback => callback(component) }) };
    w.confirm = () => true;
    w.eval(js);
    component.onReady(w.document.querySelector('#settings'));
    const state = component.vue.data;
    const tick = () => new Promise(resolve => w.Vue.nextTick(resolve));
    const response = (revision = 0) => ({ success: true, result: {
        success: true, csrf: 'test-csrf', defaultAgentCode: 'web-agent',
        agents: [{ agentCode: 'web-agent', name: 'Website agent' }, { agentCode: 'sales-agent', name: '<Sales agent>' }],
        connections: { revision, baseUrl: 'https://example.test', apiVersion: 'v26.0', hasWorkerToken: true, workerUrl: 'https://example.test/components/chat-agent/webhook/service/Run',
            messenger: { enabled: true, accountId: '100', agentCode: 'sales-agent', hasAccessToken: true, hasAppSecret: true, hasVerifyToken: true, webhookUrl: 'https://example.test/components/chat-agent/webhook/service/Messenger' },
            whatsapp: { enabled: false, accountId: '', agentCode: '', hasAccessToken: false, hasAppSecret: false, hasVerifyToken: false, webhookUrl: 'https://example.test/components/chat-agent/webhook/service/Whatsapp' } }
    } });
    await tick();
    assert.equal(requests.length, 1);
    assert.equal(w.document.querySelector('fieldset').disabled, true, 'form disabled while settings load');
    requests.shift().resolve(response());
    await tick();
    assert.equal(state.ready, true);
    assert.equal(w.document.querySelector('fieldset').disabled, false);
    assert.equal(w.document.querySelectorAll('select').length, 3, 'default plus per-channel agent selectors render');
    assert.equal(w.document.querySelectorAll('.chat-agent__channel-grid .chat-agent__settings-card').length, 2);
    assert.equal(state.form.messenger.agentCode, 'sales-agent');
    assert.equal(state.form.messenger.accessToken, '', 'saved credentials not populated');
    assert.equal(w.document.querySelector('sales'), null, 'agent labels are escaped');
    assert.equal(component.vue.computed.dirty(), false);
    component.vue.methods.generateSecret('whatsapp', 'verifyToken');
    assert.equal(state.form.whatsapp.verifyToken.length, 64, 'secure token generation');
    component.vue.methods.checkConnection('messenger');
    assert.equal(requests.length, 0, 'unsaved credentials are not tested');
    state.form.whatsapp.accountId = '300'; state.form.whatsapp.agentCode = 'sales-agent';
    state.form.whatsapp.accessToken = 'new-fictional-token'; state.form.whatsapp.appSecret = 'fictional-app-secret';
    await tick();
    w.document.querySelector('form').dispatchEvent(new w.Event('submit', { bubbles: true, cancelable: true }));
    assert.equal(requests.length, 1);
    const save = requests.shift();
    assert.equal(save.method, 'SaveSettings');
    assert.equal(save.body.csrf, 'test-csrf');
    assert.equal(save.body.revision, 0);
    assert.equal(save.body.whatsapp.agentCode, 'sales-agent');
    assert.equal(save.body.messenger.accessToken, '', 'blank saved secret retained in save request');
    assert.equal(save.body.whatsapp.accessToken, 'new-fictional-token');
    const saved = response(1);
    saved.result.connections.whatsapp = { enabled: false, accountId: '300', agentCode: 'sales-agent', hasAccessToken: true, hasAppSecret: true, hasVerifyToken: true };
    save.resolve(saved);
    await tick();
    assert.equal(state.form.whatsapp.accessToken, '', 'entered secrets cleared after save');
    assert.equal(state.form.whatsapp.verifyToken, '');
    assert.equal(state.form.revision, 1);
    assert.equal(component.vue.computed.dirty(), false);
    component.vue.methods.checkConnection('messenger');
    const check = requests.shift();
    assert.equal(check.method, 'CheckConnection');
    assert.equal(check.body.channel, 'messenger');
    assert.equal(check.body.csrf, 'test-csrf');
    check.resolve({ success: true, result: { success: true, name: 'Demo Page', message: 'Credentials accepted.' } });
    await tick();
    assert.match(w.document.body.textContent, /Demo Page: Credentials accepted/);
    state.form.messenger.clearCredentials = true;
    component.vue.methods.saveSettings();
    assert.equal(requests[0].body.messenger.clearCredentials, true, 'explicit disconnect reaches server');
    requests.shift().reject({ responseJSON: { success: false, result: 'Settings changed. Refresh before saving again.' } });
    await tick();
    assert.match(w.document.querySelector('[role="status"]').textContent, /Settings changed/);
    assert.equal(state.form.messenger.clearCredentials, true, 'failed save preserves pending edit');
    component.vue.methods.loadSettings();
    requests.shift().reject({ responseJSON: { success: false, result: 'Administrator access is required.' } });
    await tick();
    assert.equal(state.ready, false);
    assert.equal(w.document.querySelector('fieldset').disabled, true, 'access error leaves form disabled');
    assert.match(w.document.body.textContent, /Administrator access is required/);
    assert.deepEqual(errors, [], 'Vue compiles and renders without errors');
    dom.window.close();
    console.log('PASS: Vue settings rendering, channel agents, save/CSRF, secret handling, checks, disconnect and access errors.');
}
main().catch(error => { console.error(error); process.exitCode = 1; });
