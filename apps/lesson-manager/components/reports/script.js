WEBDOCK.component().register(function (exports) {
    var api,
        router,
        loadVersion = 0,
        subjectVersion = 0;
    // Reactive state used by partial.html.
    var data = {
        loading: true,
        saving: false,
        courses: [],
        subjects: [],
        lessons: [],
        profiles: [],
        rows: [],
        results: [],
        attempts: [],
        filters: {
            course_id: '',
            subject_id: '',
            lesson_id: '',
            student_id: '',
            teacher_id: '',
            search: '',
            completion_status: '',
            date_from: '',
            date_to: ''
        },
        errors: [],
        info: []
    };

    // Public methods referenced by the Vue template.
    exports.vue = {
        data: data,
        methods: {
            go: go,
            courseChanged: courseChanged,
            subjectChanged: subjectChanged,
            subjectsForCourse: subjectsForCourse,
            load: load,
            resetFilters: resetFilters,
            override: override,
            courseTitle: courseTitle,
            subjectTitle: subjectTitle,
            statusClass: statusClass,
            stat: stat,
            quizRate: quizRate
        },
        onReady: init
    };
    exports.onReady = function () {};

    // Connect framework services and load the initial page data.
    function init() {
        ensureStyles();
        api = exports.getComponent('api');
        router = exports.getShellComponent('soss-routes');
        call('Bootstrap', {})
            .then(function (x) {
                data.courses = x.courses || [];
                data.subjects = x.subjects || [];
                data.profiles = x.profiles || [];
                load();
            })
            .catch(function (e) {
                data.loading = false;
                fail(e.message);
            });
    }

    // Course and subject filters for progress reports.
    function subjectsForCourse() {
        return data.subjects.filter(function (x) {
            return (
                !data.filters.course_id || String(x.course_id) === String(data.filters.course_id)
            );
        });
    }

    function courseChanged() {
        subjectVersion++;
        data.filters.subject_id = '';
        data.filters.lesson_id = '';
        data.lessons = [];
        load();
    }

    function subjectChanged() {
        var token = ++subjectVersion,
            id = data.filters.subject_id;
        data.filters.lesson_id = '';
        data.lessons = [];
        if (Object.prototype.hasOwnProperty.call(data.filters, 'assignment_id'))
            data.filters.assignment_id = '';
        if (!id) return load();
        return call('ListLessons', { subject_id: id })
            .then(function (rows) {
                if (token !== subjectVersion || String(id) !== String(data.filters.subject_id))
                    return;
                data.lessons = rows || [];
                data.lessons.sort(function (a, b) {
                    return Number(a.lesson_order) - Number(b.lesson_order);
                });
                return load();
            })
            .catch(function (e) {
                fail(e.message);
            });
    }

    function load() {
        if (
            data.filters.date_from &&
            data.filters.date_to &&
            data.filters.date_from > data.filters.date_to
        )
            return fail('The end date must be on or after the start date.');
        var token = ++loadVersion,
            filters = clone(data.filters);
        data.loading = true;
        data.errors = [];
        return Promise.all(
            [
                ['ProgressReport', 'rows'],
                ['ResultsReport', 'results'],
                ['ListQuizAttempts', 'attempts']
            ].map(function (entry) {
                return call(entry[0], filters)
                    .then(function (rows) {
                        if (token !== loadVersion) return;
                        data[entry[1]] = rows || [];
                        data.rows.forEach(function (x) {
                            ['quiz_passed', 'assignment_passed', 'lesson_completed'].forEach(
                                function (key) {
                                    x[key] = truthy(x[key]);
                                }
                            );
                        });
                    })
                    .catch(function (e) {
                        if (token === loadVersion) fail(e.message);
                    });
            })
        ).finally(function () {
            if (token === loadVersion) data.loading = false;
        });
    }
    function resetFilters() {
        Object.keys(data.filters).forEach(function (key) {
            data.filters[key] = '';
        });
        data.lessons = [];
        subjectVersion++;
        return load();
    }

    // Save manual progress overrides.
    function override(x) {
        if (
            data.saving ||
            !confirm('Mark this lesson complete and unlock progress for ' + x.student_name + '?')
        )
            return;
        data.saving = true;
        return call('OverrideLesson', { lesson_id: x.lesson_id, student_id: x.student_id })
            .then(function () {
                ok('Progress updated for ' + x.student_name + '.');
                return load();
            })
            .catch(function (e) {
                fail(e.message);
            })
            .finally(function () {
                data.saving = false;
            });
    }

    // Report summaries, display labels, and shared helpers.
    function stat(type) {
        var n = 0;
        data.rows.forEach(function (x) {
            if (type === 'completed' && truthy(x.lesson_completed)) n++;
            if (type === 'quiz' && truthy(x.quiz_passed)) n++;
            if (type === 'assignment' && truthy(x.assignment_passed)) n++;
            if (type === 'inactive' && !x.last_viewed_at) n++;
        });
        return n;
    }

    function quizRate() {
        if (!data.attempts.length) return 0;
        var passed = 0;
        data.attempts.forEach(function (x) {
            if (truthy(x.passed)) passed++;
        });
        return Math.round((passed / data.attempts.length) * 100);
    }

    function courseTitle(id) {
        var t = id;
        data.courses.forEach(function (x) {
            if (String(x.id) === String(id)) t = x.code;
        });
        return t;
    }

    function subjectTitle(id) {
        var t = '';
        data.subjects.forEach(function (x) {
            if (String(x.id) === String(id)) t = x.code || x.title;
        });
        return t;
    }

    function statusClass(v) {
        return 'lm-badge ' + String(v || 'in_progress').toLowerCase();
    }

    function truthy(v) {
        return v === true || v === 1 || v === '1' || v === 'true';
    }

    function go(p) {
        if (router && router.appNavigate) router.appNavigate('../' + p);
        else location.hash = '#/app/lesson-manager/' + p;
    }

    function clone(x) {
        return JSON.parse(JSON.stringify(x || {}));
    }

    function fail(x) {
        data.errors = [x];
        data.info = [];
    }

    function ok(x) {
        data.info = [x];
        data.errors = [];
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
