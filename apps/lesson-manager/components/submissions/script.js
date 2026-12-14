WEBDOCK.component().register(function (exports) {
    var api,
        router,
        loadVersion = 0,
        subjectVersion = 0;
    var reviewSnapshot = '',
        attemptSnapshot = '';
    // Reactive state used by partial.html.
    var data = {
        loading: true,
        saving: false,
        courses: [],
        subjects: [],
        lessons: [],
        assignments: [],
        profiles: [],
        rows: [],
        attempts: [],
        filters: {
            course_id: '',
            subject_id: '',
            lesson_id: '',
            assignment_id: '',
            student_id: '',
            status: '',
            pass_status: '',
            date_from: '',
            date_to: '',
            search: ''
        },
        reviewError: '',
        attemptError: '',
        selected: null,
        selectedAttempt: null,
        reviewForm: { marks: 0, feedback: '', status: 'graded', approve: true },
        attemptReview: { manual_marks: 0, feedback: '' },
        errors: [],
        info: []
    };

    // Public methods referenced by the Vue template.
    exports.vue = {
        data: data,
        methods: {
            go: go,
            load: load,
            resetFilters: resetFilters,
            courseChanged: courseChanged,
            subjectChanged: subjectChanged,
            subjectsForCourse: subjectsForCourse,
            assignmentsForSubject: assignmentsForSubject,
            select: select,
            cancelReview: cancelReview,
            cancelAttemptReview: cancelAttemptReview,
            saveReview: saveReview,
            selectAttempt: selectAttempt,
            saveAttemptReview: saveAttemptReview,
            assignmentTitle: assignmentTitle,
            statusClass: statusClass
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
                data.assignments = x.assignments || [];
                data.profiles = x.profiles || [];
                load();
            })
            .catch(function (e) {
                data.loading = false;
                fail(e.message);
            });
    }

    // Filter reviews by course, subject, and assignment.
    function subjectsForCourse() {
        return data.subjects.filter(function (x) {
            return (
                !data.filters.course_id || String(x.course_id) === String(data.filters.course_id)
            );
        });
    }

    function assignmentsForSubject() {
        return data.assignments.filter(function (x) {
            return (
                !data.filters.subject_id || String(x.subject_id) === String(data.filters.subject_id)
            );
        });
    }

    function courseChanged() {
        subjectVersion++;
        data.filters.subject_id = '';
        data.filters.lesson_id = '';
        data.filters.assignment_id = '';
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
                ['SubmissionsReport', 'rows'],
                ['ListQuizAttempts', 'attempts']
            ].map(function (entry) {
                return call(entry[0], filters)
                    .then(function (rows) {
                        if (token !== loadVersion) return;
                        data[entry[1]] = rows || [];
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

    // Select and review assignment submissions.
    function select(x) {
        if (
            data.saving ||
            (data.selected &&
                JSON.stringify(data.reviewForm) !== reviewSnapshot &&
                !confirm('Discard the unsaved review changes?'))
        )
            return;
        data.errors = [];
        data.reviewError = '';
        data.selected = x;
        data.reviewForm = {
            marks: x.marks || 0,
            feedback: x.feedback || '',
            status: x.status === 'resubmission_requested' ? 'resubmission_requested' : 'graded',
            approve: true
        };
        reviewSnapshot = JSON.stringify(data.reviewForm);
        focusReview('lm-assignment-review');
    }
    function cancelReview() {
        if (
            data.saving ||
            (JSON.stringify(data.reviewForm) !== reviewSnapshot &&
                !confirm('Discard the unsaved review changes?'))
        )
            return;
        data.selected = null;
    }
    function focusReview(id) {
        setTimeout(function () {
            var heading = document.getElementById(id);
            if (heading) {
                heading.focus({ preventScroll: true });
                heading.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            }
        }, 0);
    }

    function saveReview() {
        if (!data.selected || data.saving) return;
        var maximum = data.selected.assignment ? Number(data.selected.assignment.max_mark) : 100;
        if (
            data.reviewForm.marks === '' ||
            !isFinite(Number(data.reviewForm.marks)) ||
            Number(data.reviewForm.marks) < 0 ||
            Number(data.reviewForm.marks) > maximum
        )
            return reviewFail('Enter marks from 0 to ' + maximum + '.');
        var payload = clone(data.reviewForm);
        payload.submission_id = data.selected.id;
        data.saving = true;
        return call('ReviewSubmission', payload)
            .then(function () {
                ok('Review saved and the gradebook updated.');
                data.selected = null;
                return load();
            })
            .catch(function (e) {
                reviewFail(e.message);
            })
            .finally(function () {
                data.saving = false;
            });
    }

    // Select and review quiz attempts.
    function selectAttempt(x) {
        if (
            data.saving ||
            (data.selectedAttempt &&
                JSON.stringify(data.attemptReview) !== attemptSnapshot &&
                !confirm('Discard the unsaved quiz review changes?'))
        )
            return;
        data.errors = [];
        data.attemptError = '';
        data.selectedAttempt = x;
        data.attemptReview = { manual_marks: x.manual_marks || 0, feedback: x.feedback || '' };
        attemptSnapshot = JSON.stringify(data.attemptReview);
        focusReview('lm-quiz-review');
    }
    function cancelAttemptReview() {
        if (
            data.saving ||
            (JSON.stringify(data.attemptReview) !== attemptSnapshot &&
                !confirm('Discard the unsaved quiz review changes?'))
        )
            return;
        data.selectedAttempt = null;
    }

    function saveAttemptReview() {
        if (!data.selectedAttempt || data.saving) return;
        var max = Number(
            data.selectedAttempt.manual_max_marks == null
                ? data.selectedAttempt.max_marks || 0
                : data.selectedAttempt.manual_max_marks
        );
        if (
            data.attemptReview.manual_marks === '' ||
            !isFinite(Number(data.attemptReview.manual_marks)) ||
            Number(data.attemptReview.manual_marks) < 0 ||
            Number(data.attemptReview.manual_marks) > max
        )
            return attemptFail('Enter manual marks from 0 to ' + max + '.');
        data.saving = true;
        return call('ReviewQuizAttempt', {
            attempt_id: data.selectedAttempt.id,
            manual_marks: data.attemptReview.manual_marks,
            feedback: data.attemptReview.feedback
        })
            .then(function () {
                ok('Quiz review saved and learner progress updated.');
                data.selectedAttempt = null;
                return load();
            })
            .catch(function (e) {
                attemptFail(e.message);
            })
            .finally(function () {
                data.saving = false;
            });
    }

    // Display labels, navigation, and messages.
    function assignmentTitle(id) {
        var t = 'Assignment #' + id;
        data.assignments.forEach(function (x) {
            if (String(x.id) === String(id)) t = x.title;
        });
        return t;
    }

    function statusClass(v) {
        return 'lm-badge ' + String(v || 'submitted').toLowerCase();
    }

    function go(p) {
        if (router && router.appNavigate) router.appNavigate('../' + p);
        else location.hash = '#/app/lesson-manager/' + p;
    }

    function clone(x) {
        return JSON.parse(JSON.stringify(x || {}));
    }

    function msg(r, d) {
        return r.result && r.result.message ? r.result.message : d;
    }

    function reviewFail(text) {
        data.reviewError = text;
        data.info = [];
    }
    function attemptFail(text) {
        data.attemptError = text;
        data.info = [];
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
