WEBDOCK.component().register(function (exports) {
    var api;
    var data = { loading: true, loaded: false, saving: false, saved: false, error: '', agents: [], textAgentCode: '', imageAgentCode: '', defaultMode: 'text' };
    exports.vue = {
        data: data,
        computed: {
            textAgents: function () { return this.agents.filter(function (agent) { return !agent.referenceRequired; }); },
            imageAgents: function () { return this.agents.filter(function (agent) { return agent.imageInput; }); },
            invalidTextAgent: function () { var code = this.textAgentCode; return !!code && !this.agents.some(function (agent) { return agent.agentCode === code && !agent.referenceRequired; }); },
            invalidImageAgent: function () { var code = this.imageAgentCode; return !!code && !this.agents.some(function (agent) { return agent.agentCode === code && agent.imageInput; }); },
            imageVectorizing: function () { var code = this.imageAgentCode; return this.agents.some(function (agent) { return agent.agentCode === code && agent.referenceRequired; }); }
        },
        methods: { load: load, save: save },
        onReady: function () {
            if (!document.getElementById('image-editor-common-css')) {
                var link = document.createElement('link'); link.id = 'image-editor-common-css'; link.rel = 'stylesheet';
                link.href = 'components/image-editor/image-editor-style/file/image-editor.css?v=0.4.0'; document.head.appendChild(link);
            }
            api = exports.getComponent('api'); load();
        }
    };
    function unwrap(response) { return response && response.result !== undefined ? response.result : response; }
    function applySettings(settings) { data.textAgentCode = settings.textAgentCode || ''; data.imageAgentCode = settings.imageAgentCode || ''; data.defaultMode = settings.defaultMode || 'text'; }
    // Services can arrive uninitialized from webdock.onLoad. Adapt the raw
    // then/error contract here rather than relying on the service script running.
    function callService(name, payload) {
        return new Promise(function (resolve, reject) {
            function fail(error) {
                if (error instanceof Error) { reject(error); return; }
                var detail = error && (error.responseJSON || error);
                if (error && error.responseText && !error.responseJSON) {
                    try { detail = JSON.parse(error.responseText); } catch (ignored) {}
                }
                if (detail && detail.result && typeof detail.result === 'object') detail = detail.result;
                var message = typeof detail === 'string' ? detail : detail && (detail.message || detail.error || (typeof detail.result === 'string' ? detail.result : ''));
                reject(new Error(typeof message === 'string' && message ? message : 'The request could not be completed. Please try again.'));
            }
            try {
                var call = api.services[name](payload);
                call.then(function (response) {
                    if (response && response.success === false) fail(response);
                    else resolve(response);
                }, fail);
                if (typeof call.error === 'function') call.error(fail);
            } catch (error) { fail(error); }
        });
    }
    function load() {
        data.loading = true; data.error = ''; data.saved = false; data.loaded = false;
        callService('SvgSettings').then(function (response) {
            var result = unwrap(response); data.agents = result.agents || []; applySettings(result.settings); data.loaded = true;
        }).catch(function (error) { data.error = error.message || 'Settings could not be loaded. Administrator access is required.'; }).finally(function () { data.loading = false; });
    }
    function save() {
        if (data.saving) return;
        data.saving = true; data.error = ''; data.saved = false;
        callService('SaveSvgSettings', { textAgentCode: data.textAgentCode, imageAgentCode: data.imageAgentCode, defaultMode: data.defaultMode }).then(function (response) {
            applySettings(unwrap(response).settings); data.saved = true;
        }).catch(function (error) { data.error = error.message || 'The mappings could not be saved. Your selections have been retained.'; }).finally(function () { data.saving = false; });
    }
});
