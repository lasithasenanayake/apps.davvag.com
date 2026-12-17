WEBDOCK.component().register(function(exports) {
    var api, renderElement, vueInstance, initialized = false, requested = false;
    function connection() { return { enabled: false, accountId: '', agentCode: '', accessToken: '', appSecret: '', verifyToken: '', clearCredentials: false, hasAccessToken: false, hasAppSecret: false, hasVerifyToken: false, webhookUrl: '' }; }
    var state = {
        agents: [], csrf: '', ready: false, loading: false, saving: false, checking: '', snapshot: '',
        channels: [{ key: 'messenger', title: 'Facebook Messenger', accountLabel: 'Facebook Page ID', tokenLabel: 'Page access token', description: 'Reply to people who message your Facebook Page.' }, { key: 'whatsapp', title: 'WhatsApp Business', accountLabel: 'Phone Number ID', tokenLabel: 'WhatsApp access token', description: 'Connect a number registered with the WhatsApp Cloud API.' }],
        form: { defaultAgentCode: '', revision: 0, baseUrl: '', useCustomUrl: false, apiVersion: 'v26.0', workerToken: '', messenger: connection(), whatsapp: connection() },
        detectedBaseUrl: '',
        workerUrl: '', hasWorkerToken: false, checks: { messenger: '', whatsapp: '' },
        status: { message: 'Loading settings…', tone: 'muted' }
    };
    exports.vue = {
        data: state,
        computed: {
            busy: function() { return state.loading || state.saving || !!state.checking; },
            statusClass: function() { return 'is-' + state.status.tone; },
            dirty: function() { return JSON.stringify(payload()) !== state.snapshot; },
            effectiveBaseUrl: function() { return effectiveBaseUrl(); },
            workerEndpoint: function() { return effectiveBaseUrl() ? effectiveBaseUrl() + '/components/chat-agent/webhook/service/Run' : ''; }
        },
        methods: { loadSettings: loadSettings, saveSettings: saveSettings, checkConnection: checkConnection, agentLabel: agentLabel, generateSecret: generateSecret, webhookUrl: webhookUrl },
        onReady: function(data, element) { renderElement = element || renderElement; initialize(); }
    };
    exports.chatAgentSettingsOwnMount = true;
    exports.onReady = function(element) {
        renderElement = element || renderElement;
        var node = renderElement && renderElement.jquery ? renderElement[0] : renderElement;
        if (typeof Vue === 'undefined' || !node) { setStatus('The settings page requires the dock Vue runtime. Reload the app.', 'error'); return; }
        if (node.__vue__) { vueInstance = node.__vue__; initialize(); return; }
        if (!node.id) { node.id = 'chat_agent_settings_' + new Date().getTime(); }
        exports.vue.el = '#' + node.id;
        vueInstance = new Vue(exports.vue);
        initialize();
    };
    function initialize() {
        if (initialized) { return; }
        api = api || exports.getComponent('api');
        if (!api && exports.getAppComponent && !requested) {
            requested = true;
            exports.getAppComponent(exports.getAppId(), 'api', function(component) { api = component; requested = false; initialize(); });
        }
        if (!api) { window.setTimeout(initialize, 300); return; }
        initialized = true; loadSettings();
    }
    function call(method, body) {
        if (api && api.services && typeof api.services[method] === 'function') { return api.services[method](body); }
        var request = $.ajax({ url: 'components/chat-agent/api/service/' + method, type: 'POST', xhrFields: { withCredentials: true }, contentType: 'application/json', data: JSON.stringify(body) });
        return { then: function(callback) { request.done(callback); return this; }, error: function(callback) { request.fail(callback); return this; } };
    }
    function result(response) {
        if (response && response.success === true && response.result && response.result.success !== false) { return response.result; }
        throw new Error(response && response.result ? (typeof response.result === 'string' ? response.result : response.result.message || 'Settings request failed.') : 'Settings request failed.');
    }
    function failure(response, fallback) {
        try { result(response && response.responseJSON ? response.responseJSON : response); } catch (error) { return error.message; }
        return fallback;
    }
    function apply(data) {
        var saved = data.connections || {};
        state.csrf = data.csrf || ''; state.agents = data.agents || [];
        state.form.defaultAgentCode = data.defaultAgentCode || saved.defaultAgentCode || '';
        state.detectedBaseUrl = saved.detectedBaseUrl || detectedApplicationUrl();
        var override = typeof saved.baseUrlOverride === 'string' ? saved.baseUrlOverride : (saved.baseUrl || '');
        state.form.useCustomUrl = !!override;
        state.form.revision = saved.revision || 0; state.form.baseUrl = override || state.detectedBaseUrl; state.form.apiVersion = saved.apiVersion || 'v26.0'; state.form.workerToken = '';
        state.hasWorkerToken = !!saved.hasWorkerToken; state.workerUrl = saved.workerUrl || '';
        state.channels.forEach(function(channel) {
            var stored = saved[channel.key] || {}, clean = connection();
            ['enabled', 'accountId', 'agentCode', 'hasAccessToken', 'hasAppSecret', 'hasVerifyToken', 'webhookUrl'].forEach(function(key) { if (typeof stored[key] !== 'undefined') { clean[key] = stored[key]; } });
            state.form[channel.key] = clean; state.checks[channel.key] = '';
        });
        state.ready = !!state.csrf; state.snapshot = JSON.stringify(payload());
    }
    function payload() {
        var body = { csrf: state.csrf, defaultAgentCode: state.form.defaultAgentCode, revision: state.form.revision, baseUrl: state.form.useCustomUrl ? state.form.baseUrl : '', applicationUrl: state.detectedBaseUrl || detectedApplicationUrl(), apiVersion: state.form.apiVersion, workerToken: state.form.workerToken };
        state.channels.forEach(function(channel) {
            var c = state.form[channel.key];
            body[channel.key] = { enabled: c.enabled, accountId: c.accountId, agentCode: c.agentCode, accessToken: c.accessToken, appSecret: c.appSecret, verifyToken: c.verifyToken, clearCredentials: c.clearCredentials };
        });
        return body;
    }
    function detectedApplicationUrl() {
        try {
            var service = new URL('components/chat-agent/api/service/Settings', document.baseURI);
            return service.origin + service.pathname.slice(0, service.pathname.lastIndexOf('/components/chat-agent/'));
        } catch (error) { return ''; }
    }
    function effectiveBaseUrl() { return (state.form.useCustomUrl ? state.form.baseUrl : state.detectedBaseUrl).replace(/\/+$/, ''); }
    function webhookUrl(channel) { return effectiveBaseUrl() ? effectiveBaseUrl() + '/components/chat-agent/webhook/service/' + (channel === 'messenger' ? 'Messenger' : 'Whatsapp') : ''; }
    function loadSettings() {
        if (state.loading || state.saving || state.checking) { return; }
        if (state.ready && JSON.stringify(payload()) !== state.snapshot && !window.confirm('Discard unsaved settings and reload?')) { return; }
        state.loading = true; state.ready = false; setStatus('Loading settings…', 'muted');
        call('Settings', { applicationUrl: detectedApplicationUrl() }).then(function(response) {
            state.loading = false;
            try { var data = result(response); apply(data); setStatus(data.agentLoadMessage || 'Choose the AI agent and configure each channel below.', data.agentLoadMessage ? 'error' : 'success'); }
            catch (error) { setStatus(error.message, 'error'); }
        }).error(function(response) { state.loading = false; setStatus(failure(response, 'Unable to load settings.'), 'error'); });
    }
    function saveSettings() {
        if (!state.ready || state.loading || state.saving || state.checking) { return; }
        if (!state.form.defaultAgentCode) { setStatus('Select a saved default AI agent.', 'error'); return; }
        if (state.form.useCustomUrl && !state.form.baseUrl) { setStatus('Enter the custom public address or turn off the override.', 'error'); return; }
        state.saving = true; setStatus('Saving settings…', 'muted');
        call('SaveSettings', payload()).then(function(response) {
            state.saving = false;
            try { apply(result(response)); setStatus('Settings saved. Check credentials, then finish the webhook and worker setup.', 'success'); }
            catch (error) { setStatus(error.message, 'error'); }
        }).error(function(response) { state.saving = false; setStatus(failure(response, 'Unable to save settings.'), 'error'); });
    }
    function checkConnection(channel) {
        if (!state.ready || state.loading || state.saving || state.checking) { return; }
        if (JSON.stringify(payload()) !== state.snapshot) { setStatus('Save your changes before checking the connection.', 'error'); return; }
        state.checking = channel; state.checks[channel] = 'Checking saved credentials…';
        call('CheckConnection', { csrf: state.csrf, channel: channel }).then(function(response) {
            state.checking = '';
            try { var data = result(response); state.checks[channel] = (data.name ? data.name + ': ' : '') + data.message; }
            catch (error) { state.checks[channel] = error.message; setStatus(error.message, 'error'); }
        }).error(function(response) { state.checking = ''; state.checks[channel] = failure(response, 'Connection check failed.'); setStatus(state.checks[channel], 'error'); });
    }
    function generateSecret(channel, field) {
        if (!window.crypto || !window.crypto.getRandomValues) { setStatus('Secret generation requires a secure browser connection.', 'error'); return; }
        var bytes = new Uint8Array(32); window.crypto.getRandomValues(bytes);
        var token = Array.prototype.map.call(bytes, function(b) { return ('0' + b.toString(16)).slice(-2); }).join('');
        if (channel === 'worker') { state.form.workerToken = token; } else { state.form[channel][field] = token; }
        setStatus('Secret generated. Copy it to your Meta or scheduler configuration before saving; saved secrets are not displayed again.', 'muted');
    }
    function agentLabel(agent) { return (agent.name || agent.agentCode) + (agent.name && agent.name !== agent.agentCode ? ' (' + agent.agentCode + ')' : ''); }
    function setStatus(message, tone) { state.status.message = message; state.status.tone = tone; }
});
