WEBDOCK.component().register(function (exports) {
    var api, router;
    var data = {
        quizLoading: true,
        quizLoaded: false,
        quizSaving: false,
        quizAgentCode: '',
        savedQuizAgentCode: '',
        quizAgents: [],
        quizConfigured: false,
        quizError: '',
        quizNotice: '',
        loading: true,
        loaded: false,
        encryptionReady: false,
        requiredEnvironmentVariable: 'DAVVAG_PROVIDER_SECRET',
        saving: { youtube: false, facebook: false },
        testing: { youtube: false, facebook: false },
        connecting: { youtube: false, facebook: false },
        disconnecting: { youtube: false, facebook: false },
        providerErrors: { youtube: '', facebook: '' },
        providerInfo: { youtube: '', facebook: '' },
        providers: { youtube: providerForm('youtube'), facebook: providerForm('facebook') },
        snapshots: { youtube: '', facebook: '' },
        errors: [],
        info: []
    };
    exports.vue = {
        data: data,
        methods: {
            go: go,
            load: load,
            reloadAll: reloadAll,
            loadQuizSettings: loadQuizSettings,
            saveQuizSettings: saveQuizSettings,
            isQuizDirty: isQuizDirty,
            savedQuizAgentAvailable: savedQuizAgentAvailable,
            save: save,
            test: test,
            connect: connect,
            disconnect: disconnect,
            busy: busy,
            isDirty: isDirty,
            statusClass: statusClass
        },
        onReady: init
    };
    exports.onReady = function () {};
    function init() {
        ensureStyles();
        api = exports.getComponent('api');
        router = exports.getShellComponent('soss-routes');
        return reloadAll();
    }
    function savedQuizAgentAvailable() {
        return data.quizAgents.some(function (agent) {
            return agent.agentCode === data.savedQuizAgentCode;
        });
    }
    function isQuizDirty() {
        return data.quizLoaded && data.quizAgentCode !== data.savedQuizAgentCode;
    }
    function loadQuizSettings() {
        data.quizLoading = true;
        data.quizError = '';
        return call('GetQuizSettings', {})
            .then(function (result) {
                data.quizAgents = result.agents || [];
                data.quizAgentCode = result.agentCode || '';
                data.savedQuizAgentCode = data.quizAgentCode;
                data.quizConfigured = !!result.configured;
                data.quizLoaded = true;
            })
            .catch(function (error) {
                data.quizError = error.message;
            })
            .finally(function () {
                data.quizLoading = false;
            });
    }
    function saveQuizSettings() {
        if (data.quizLoading || data.quizSaving || !data.quizLoaded) return;
        data.quizSaving = true;
        data.quizError = '';
        data.quizNotice = '';
        return call('SaveQuizSettings', { agentCode: data.quizAgentCode })
            .then(function (result) {
                data.quizAgentCode = result.agentCode || '';
                data.savedQuizAgentCode = data.quizAgentCode;
                data.quizConfigured = !!result.configured;
                data.quizNotice = result.configured
                    ? 'Quiz agent mapping saved.'
                    : 'AI quiz generation disabled. Manual question editing is still available.';
            })
            .catch(function (error) {
                data.quizError = error.message;
            })
            .finally(function () {
                data.quizSaving = false;
            });
    }
    function reloadAll() {
        if (
            data.quizSaving ||
            ['youtube', 'facebook'].some(function (p) {
                return (
                    data.saving[p] || data.testing[p] || data.connecting[p] || data.disconnecting[p]
                );
            })
        )
            return;
        if (
            (isDirty('youtube') || isDirty('facebook') || isQuizDirty()) &&
            !confirm('Reload settings and discard unsaved changes?')
        )
            return;
        return Promise.all([load(true), loadQuizSettings()]);
    }

    function providerForm(provider) {
        return {
            provider: provider,
            account_name: '',
            account_id: '',
            page_id: '',
            client_id: '',
            client_secret: '',
            api_key: '',
            access_token: '',
            refresh_token: '',
            status: 'disconnected',
            has_client_secret: false,
            has_api_key: false,
            has_access_token: false,
            has_refresh_token: false,
            last_tested_at: '',
            last_error: ''
        };
    }
    function payload(provider) {
        var form = data.providers[provider],
            result = { provider: provider };
        [
            'account_name',
            'account_id',
            'page_id',
            'client_id',
            'client_secret',
            'api_key',
            'access_token',
            'refresh_token'
        ].forEach(function (key) {
            result[key] = form[key];
        });
        return result;
    }
    function merge(provider, row) {
        data.providers[provider] = Object.assign(providerForm(provider), row || {});
        data.snapshots[provider] = JSON.stringify(payload(provider));
    }
    function isDirty(provider) {
        return (
            !!data.snapshots[provider] &&
            data.snapshots[provider] !== JSON.stringify(payload(provider))
        );
    }
    function busy(provider) {
        return (
            data.loading ||
            data.saving[provider] ||
            data.testing[provider] ||
            data.connecting[provider] ||
            data.disconnecting[provider]
        );
    }
    function load(force) {
        if (
            ['youtube', 'facebook'].some(function (provider) {
                return (
                    data.saving[provider] ||
                    data.testing[provider] ||
                    data.connecting[provider] ||
                    data.disconnecting[provider]
                );
            })
        )
            return;
        if (
            force !== true &&
            data.loaded &&
            (isDirty('youtube') || isDirty('facebook') || isQuizDirty()) &&
            !confirm('Reload settings and discard unsaved configuration changes?')
        )
            return;
        data.loading = true;
        data.errors = [];
        return call('GetProviderSettings', {})
            .then(function (result) {
                data.encryptionReady = !!result.encryption_ready;
                data.requiredEnvironmentVariable =
                    result.required_environment_variable || 'DAVVAG_PROVIDER_SECRET';
                merge('youtube', result.providers && result.providers.youtube);
                merge('facebook', result.providers && result.providers.facebook);
                data.loaded = true;
            })
            .catch(function (error) {
                data.errors = [error.message];
            })
            .finally(function () {
                data.loading = false;
            });
    }
    function announce(provider, text, error) {
        data.providerErrors[provider] = error ? text : '';
        data.providerInfo[provider] = error ? '' : text;
    }
    function persist(provider) {
        return call('SaveProviderSettings', payload(provider)).then(function (row) {
            merge(provider, row);
            announce(provider, label(provider) + ' configuration saved.', false);
        });
    }
    function save(provider) {
        if (busy(provider) || !data.encryptionReady) return;
        data.saving[provider] = true;
        announce(provider, '', false);
        return persist(provider)
            .catch(function (error) {
                announce(provider, error.message, true);
            })
            .finally(function () {
                data.saving[provider] = false;
            });
    }
    function test(provider) {
        if (busy(provider)) return;
        data.testing[provider] = true;
        announce(provider, '', false);
        return call('TestProvider', { provider: provider })
            .then(function (result) {
                // Testing saved credentials must not replace either provider's unsaved form values.
                data.providers[provider].status = result.status || 'connected';
                data.providers[provider].last_error = '';
                announce(
                    provider,
                    result.message || label(provider) + ' connection succeeded.',
                    false
                );
            })
            .catch(function (error) {
                announce(provider, error.message, true);
            })
            .finally(function () {
                data.testing[provider] = false;
            });
    }
    function connect(provider) {
        if (busy(provider) || !data.encryptionReady) return;
        var other = provider === 'youtube' ? 'facebook' : 'youtube';
        if (
            (isDirty(other) || isQuizDirty()) &&
            !confirm(
                'Connecting opens the provider sign-in page. Continue and discard other unsaved settings?'
            )
        )
            return;
        data.connecting[provider] = true;
        announce(provider, '', false);
        return persist(provider)
            .then(function () {
                return call('StartProviderOAuth', { provider: provider });
            })
            .then(function (result) {
                if (!result || !result.authorize_url)
                    throw new Error('The connection could not be started. Please try again.');
                window.location.href = result.authorize_url;
            })
            .catch(function (error) {
                announce(provider, error.message, true);
            })
            .finally(function () {
                data.connecting[provider] = false;
            });
    }
    function disconnect(provider) {
        if (
            busy(provider) ||
            !confirm('Disconnect ' + label(provider) + ' and remove its stored tokens?')
        )
            return;
        data.disconnecting[provider] = true;
        announce(provider, '', false);
        return call('DisconnectProvider', { provider: provider })
            .then(function (row) {
                merge(provider, row);
                announce(provider, label(provider) + ' disconnected.', false);
            })
            .catch(function (error) {
                announce(provider, error.message, true);
            })
            .finally(function () {
                data.disconnecting[provider] = false;
            });
    }
    function label(provider) {
        return provider === 'youtube' ? 'YouTube' : 'Facebook';
    }
    function statusClass(value) {
        return 'lm-badge ' + String(value || 'disconnected').toLowerCase();
    }
    function go(path) {
        if (
            (isDirty('youtube') || isDirty('facebook') || isQuizDirty()) &&
            !confirm('Leave settings and discard unsaved changes?')
        )
            return;
        if (router && router.appNavigate) router.appNavigate('../' + path);
        else location.hash = '#/app/lesson-manager/' + path;
    }
    function request(task) {
        return new Promise(function (resolve, reject) {
            task.then(resolve, reject);
            if (typeof task.error === 'function') task.error(reject);
            else if (typeof task.catch === 'function') task.catch(reject);
        });
    }
    function call(name, payload) {
        return Promise.resolve()
            .then(function () {
                return request(api.services[name](payload));
            })
            .then(function (response) {
                if (!response || !response.success)
                    throw new Error(
                        (response &&
                            (response.message ||
                                (typeof response.result === 'string'
                                    ? response.result
                                    : response.result && response.result.message))) ||
                            'The request could not be completed. Please try again.'
                    );
                return response.result;
            });
    }
    function ensureStyles() {
        ['lesson-manager.css', 'lesson-ui.css'].forEach(function (name) {
            var id = 'lesson-manager-' + name.replace('.css', '');
            if (document.getElementById(id)) return;
            var link = document.createElement('link');
            link.id = id;
            link.rel = 'stylesheet';
            link.href = 'components/lesson-manager/lesson-style/file/' + name + '?v=2.10.0';
            document.head.appendChild(link);
        });
    }
});
