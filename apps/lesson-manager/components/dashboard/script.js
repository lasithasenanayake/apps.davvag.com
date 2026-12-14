WEBDOCK.component().register(function (exports) {
    var api, router;
    // Reactive state used by partial.html.
    var data = {
        loading: false,
        seeding: false,
        role: '',
        stats: {},
        recentLessons: [],
        recentAttempts: [],
        studentCourses: [],
        errors: [],
        info: []
    };

    // Public methods referenced by the Vue template.
    exports.vue = {
        data: data,
        methods: { load: load, go: go, seed: seed, statusClass: statusClass },
        onReady: init
    };
    exports.onReady = function () {};

    // Connect framework services and load the initial page data.
    function init() {
        ensureStyles();
        api = exports.getComponent('api');
        router = exports.getShellComponent('soss-routes');
        load();
    }

    // Load overview statistics.
    function load() {
        messages();
        data.loading = true;
        return call('Dashboard', {})
            .then(function (x) {
                data.role = x.role || '';
                data.stats = x.stats || {};
                data.recentLessons = x.recentLessons || [];
                data.recentAttempts = x.recentAttempts || [];
                data.studentCourses = x.studentCourses || [];
            })
            .catch(function (e) {
                error(e.message);
            })
            .finally(function () {
                data.loading = false;
            });
    }

    // Create sample lesson data.
    function seed() {
        if (data.seeding) return;
        data.seeding = true;
        return call('SeedDemo', {})
            .then(function () {
                return load().then(function () {
                    info('Starter lesson created. Open Lesson Studio to make it your own.');
                });
            })
            .catch(function (e) {
                error(e.message);
            })
            .finally(function () {
                data.seeding = false;
            });
    }

    // Navigation, status labels, and messages.
    function go(path) {
        if (router && router.appNavigate) router.appNavigate('../' + path);
        else location.hash = '#/app/lesson-manager/' + path;
    }

    function statusClass(v) {
        return 'lm-badge ' + String(v || 'draft').toLowerCase();
    }

    function error(v) {
        data.errors = [v];
    }

    function info(v) {
        data.info = [v];
    }

    function messages() {
        data.errors = [];
        data.info = [];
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
