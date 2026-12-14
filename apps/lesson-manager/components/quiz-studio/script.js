WEBDOCK.component().register(function (exports) {
    function createController(exports, embedded) {
        var api,
            router,
            lessonVersion = 0,
            quizVersion = 0;
        var questionMount = null,
            questionView = null,
            questionTemplate = null,
            questionDialogVersion = 0,
            questionListVersion = 0;
        var questionReturnFocus = null,
            questionOverflow = null,
            questionBackground = [];
        // Reactive state used by partial.html.
        var data = {
            questionOpen: false,
            questionOpening: false,
            questionsLoading: false,
            questionError: '',
            loading: false,
            courses: [],
            subjects: [],
            lessons: [],
            quizzes: [],
            questions: [],
            quizAiConfigured: false,
            quizAiLoading: true,
            quizAiError: '',
            courseId: '',
            subjectId: '',
            lessonId: '',
            selectedQuiz: null,
            quizForm: newQuiz(),
            questionForm: newQuestion(),
            notes: '',
            questionCount: 5,
            generating: false,
            saving: false,
            embedded: !!embedded,
            preview: false,
            showDeleted: false,
            errors: [],
            info: []
        };

        var savedQuiz = JSON.stringify(data.quizForm),
            savedQuestion = JSON.stringify(data.questionForm);
        // Public methods referenced by the Vue template.
        exports.vue = {
            data: data,
            methods: {
                go: go,
                onCourseChange: onCourseChange,
                subjectsForCourse: subjectsForCourse,
                loadLessons: loadLessons,
                loadQuizzes: loadQuizzes,
                newQuiz: clearQuiz,
                selectQuiz: selectQuiz,
                saveQuiz: saveQuiz,
                removeQuiz: removeQuiz,
                restoreQuiz: restoreQuiz,
                generate: generate,
                editQuestion: editQuestion,
                saveQuestion: saveQuestion,
                removeQuestion: removeQuestion,
                restoreQuestion: restoreQuestion,
                newQuestion: openNewQuestion,
                closeQuestion: closeQuestion,
                questionDialogKeydown: questionDialogKeydown,
                togglePreview: togglePreview,
                options: options,
                statusClass: statusClass,
                isDeleted: isDeleted,
                hasUnsavedChanges: function () {
                    return (
                        JSON.stringify(data.quizForm) !== savedQuiz ||
                        JSON.stringify(data.questionForm) !== savedQuestion
                    );
                }
            },
            onReady: init,
            beforeDestroy: function () {
                closeQuestion(true);
                questionListVersion++;
            }
        };
        exports.onReady = function () {};

        // Connect framework services and load the initial page data.
        function init() {
            ensureStyles();
            api = embedded ? embedded.api : exports.getComponent('api');
            router = embedded ? null : exports.getShellComponent('soss-routes');
            if (embedded) {
                api = embedded.api;
                data.lessonId = embedded.lessonId;
                clearQuiz();
                if (embedded.quiz) selectQuiz(embedded.quiz);
                loadQuizConfiguration();
                return;
            }
            data.loading = true;
            request(api.services.Bootstrap({}))
                .then(function (r) {
                    if (!r.success) return fail(msg(r, 'Teacher access is required.'));
                    var x = r.result || {};
                    data.courses = x.courses || [];
                    data.subjects = x.subjects || [];
                    if (data.courses.length) {
                        data.courseId = data.courses[0].id;
                        return onCourseChange();
                    }
                })
                .catch(function () {
                    fail('The quiz workspace could not be loaded. Please try again.');
                })
                .finally(function () {
                    data.loading = false;
                });
            loadQuizConfiguration();
        }

        function loadQuizConfiguration() {
            data.quizAiLoading = true;
            data.quizAiError = '';
            return request(api.services.QuizConfiguration({}))
                .then(function (r) {
                    if (!r.success)
                        throw new Error(msg(r, 'Quiz agent settings could not be loaded.'));
                    data.quizAiConfigured = !!(r.result && r.result.configured);
                })
                .catch(function (error) {
                    data.quizAiConfigured = false;
                    data.quizAiError = error.message || 'Quiz agent settings could not be loaded.';
                })
                .finally(function () {
                    data.quizAiLoading = false;
                });
        }

        // Default values for quiz and question forms.
        function newQuiz() {
            return {
                lesson_id: '',
                title: '',
                instructions: 'Answer every question.',
                passing_percentage: 70,
                attempt_limit: 3,
                time_limit_minutes: 15,
                random_questions: true,
                random_answers: true,
                negative_marking: false,
                status: 'draft'
            };
        }

        function newQuestion() {
            return {
                quiz_id: '',
                question_type: 'multiple_choice',
                question_text: '',
                options_text: '',
                correct_text: '',
                explanation: '',
                difficulty: 'medium',
                marks: 1,
                negative_marks: 0,
                sort_order: 1,
                requires_manual_marking: false,
                status: 'active'
            };
        }

        // Course, subject, and lesson selection.
        function subjectsForCourse() {
            return data.subjects.filter(function (x) {
                return String(x.course_id) === String(data.courseId);
            });
        }

        function onCourseChange() {
            var available = subjectsForCourse();
            data.subjectId = available.length ? available[0].id : '';
            return loadLessons();
        }

        function loadLessons() {
            var token = ++lessonVersion;
            data.loading = true;
            if (!data.subjectId) {
                data.lessons = [];
                data.lessonId = '';
                data.quizzes = [];
                data.loading = false;
                return Promise.resolve();
            }
            return request(api.services.ListLessons({ subject_id: data.subjectId }))
                .then(function (r) {
                    if (token !== lessonVersion) return;
                    if (!r.success) return fail(msg(r, 'Lessons could not be loaded.'));
                    data.lessons = r.result || [];
                    data.lessons.sort(function (a, b) {
                        return Number(a.lesson_order) - Number(b.lesson_order);
                    });
                    data.lessonId = data.lessons.length ? data.lessons[0].id : '';
                    return loadQuizzes();
                })
                .catch(function () {
                    if (token === lessonVersion)
                        fail('Lessons could not be loaded. Please try again.');
                })
                .finally(function () {
                    if (token === lessonVersion) data.loading = false;
                });
        }

        function loadQuizzes() {
            var token = ++quizVersion;
            data.selectedQuiz = null;
            data.questions = [];
            data.quizzes = [];
            data.quizForm = newQuiz();
            data.quizForm.lesson_id = data.lessonId;
            savedQuiz = JSON.stringify(data.quizForm);
            clearQuestion();
            if (!data.lessonId) {
                data.loading = false;
                return Promise.resolve();
            }
            data.loading = true;
            return request(
                api.services.ListQuizzes({
                    lesson_id: data.lessonId,
                    include_deleted: data.showDeleted
                })
            )
                .then(function (r) {
                    if (token !== quizVersion) return;
                    if (!r.success) return fail(msg(r, 'Quizzes could not be loaded.'));
                    data.quizzes = r.result || [];
                })
                .catch(function () {
                    if (token === quizVersion)
                        fail('Quizzes could not be loaded. Please try again.');
                })
                .finally(function () {
                    if (token === quizVersion) data.loading = false;
                });
        }

        // Quiz selection, saving, deletion, and recovery.
        function clearQuiz() {
            if (data.questionOpen || data.questionOpening) return;
            data.selectedQuiz = null;
            data.questions = [];
            data.quizForm = newQuiz();
            data.quizForm.lesson_id = data.lessonId;
            data.preview = false;
            savedQuiz = JSON.stringify(data.quizForm);
            clearQuestion();
        }

        function selectQuiz(x) {
            if (data.questionOpen || data.questionOpening) return;
            data.selectedQuiz = x;
            data.questions = [];
            data.quizForm = quizCopy(x);
            data.preview = false;
            savedQuiz = JSON.stringify(data.quizForm);
            loadQuestions();
        }

        function loadQuestions() {
            var quizId = data.selectedQuiz.id,
                token = ++questionListVersion;
            data.questionsLoading = true;
            return request(
                api.services.ListQuestions({ quiz_id: quizId, include_deleted: data.showDeleted })
            )
                .then(function (r) {
                    if (
                        token !== questionListVersion ||
                        !data.selectedQuiz ||
                        String(data.selectedQuiz.id) !== String(quizId)
                    )
                        return;
                    if (!r.success) return fail(msg(r, 'Questions could not be loaded.'));
                    data.questions = r.result || [];
                    if (data.questionOpen) return;
                    data.questionForm = newQuestion();
                    data.questionForm.quiz_id = data.selectedQuiz.id;
                    data.questionForm.sort_order =
                        data.questions.filter(function (x) {
                            return !isDeleted(x);
                        }).length + 1;
                    savedQuestion = JSON.stringify(data.questionForm);
                })
                .catch(function () {
                    if (token === questionListVersion)
                        fail('Questions could not be loaded. Please reopen the quiz to try again.');
                })
                .finally(function () {
                    if (token === questionListVersion) data.questionsLoading = false;
                });
        }

        function saveQuiz() {
            if (!data.lessonId) return fail('Choose a lesson before saving a quiz.');
            var isNew = !data.selectedQuiz;
            data.quizForm.lesson_id = data.lessonId;
            if (!String(data.quizForm.title || '').trim()) return fail('Enter a quiz title.');
            return perform('SaveQuiz', clone(data.quizForm), function (r) {
                if (!r.success) return fail(msg(r, 'Quiz could not be saved.'));
                data.selectedQuiz = r.result;
                data.quizForm = quizCopy(r.result);
                savedQuiz = JSON.stringify(data.quizForm);
                ok('Quiz saved.');
                changed();
                return loadQuizList(r.result.id, isNew);
            });
        }

        function loadQuizList(id, refreshQuestions) {
            return request(
                api.services.ListQuizzes({
                    lesson_id: data.lessonId,
                    include_deleted: data.showDeleted
                })
            )
                .then(function (r) {
                    data.quizzes = r.result || [];
                    data.quizzes.forEach(function (x) {
                        if (String(x.id) === String(id)) {
                            data.selectedQuiz = x;
                            data.quizForm = quizCopy(x);
                            savedQuiz = JSON.stringify(data.quizForm);
                        }
                    });
                    if (refreshQuestions && data.selectedQuiz) return loadQuestions();
                })
                .catch(function () {
                    fail(
                        'The quiz was saved, but its list could not be refreshed. Reopen the editor to try again.'
                    );
                });
        }

        function removeQuiz(x) {
            if (
                !confirm(
                    'Delete this quiz? It will be hidden, marked deleted, and kept with its questions and attempts for recovery.'
                )
            )
                return;
            perform('DeleteQuiz', { id: x.id }, function (r) {
                if (r.success) {
                    ok('Quiz moved to deleted items.');
                    loadQuizzes();
                    changed();
                } else fail(msg(r, 'Quiz could not be deleted.'));
            });
        }

        function restoreQuiz(x) {
            perform('RestoreQuiz', { id: x.id }, function (r) {
                if (r.success) {
                    ok('Quiz restored as a draft.');
                    loadQuizzes();
                    changed();
                } else fail(msg(r, 'Quiz could not be restored.'));
            });
        }

        // Generate questions and edit individual question records.
        function generate() {
            if (data.questionOpen || data.questionOpening) return;
            if (!data.lessonId) return fail('Select a lesson first.');
            if (data.quizAiLoading || !data.quizAiConfigured)
                return fail('Map an AI quiz agent in Lesson Manager Settings first.');
            if (data.generating || data.saving) return;
            data.generating = true;
            request(
                api.services.GenerateQuiz({
                    lesson_id: data.lessonId,
                    title: data.quizForm.title,
                    passing_percentage: data.quizForm.passing_percentage,
                    question_count: data.questionCount,
                    notes: data.notes
                })
            )
                .then(function (r) {
                    data.generating = false;
                    if (!r.success) return fail(msg(r, 'Quiz draft could not be generated.'));
                    data.selectedQuiz = r.result.quiz;
                    data.quizForm = quizCopy(r.result.quiz);
                    savedQuiz = JSON.stringify(data.quizForm);
                    data.questions = r.result.questions || [];
                    ok('AI draft created. Review every answer before publishing.');
                    changed();
                    return loadQuizList(data.selectedQuiz.id, true);
                })
                .catch(function () {
                    data.generating = false;
                    fail('Quiz draft could not be generated.');
                });
        }

        function editQuestion(q) {
            if (
                data.saving ||
                data.generating ||
                data.questionsLoading ||
                data.questionOpening ||
                data.questionOpen ||
                isDeleted(q)
            )
                return;
            if (
                JSON.stringify(data.questionForm) !== savedQuestion &&
                !confirm('Discard the unsaved question changes?')
            )
                return;
            data.questionForm = Object.assign(newQuestion(), clone(q));
            data.questionForm.requires_manual_marking =
                [true, 1, '1', 'true', 'yes'].indexOf(q.requires_manual_marking) !== -1;
            data.questionForm.options_text = Array.isArray(q.options)
                ? q.options.join('\n')
                : String(q.options || '');
            data.questionForm.correct_text = Array.isArray(q.correct_answer)
                ? q.correct_answer.join('\n')
                : String(q.correct_answer || '');
            savedQuestion = JSON.stringify(data.questionForm);
            return openQuestion();
        }

        function openNewQuestion() {
            if (!data.selectedQuiz) return fail('Save the quiz before adding questions.');
            if (
                data.saving ||
                data.generating ||
                data.questionsLoading ||
                data.questionOpening ||
                data.questionOpen
            )
                return;
            clearQuestion();
            return openQuestion();
        }
        function openQuestion() {
            if (!data.selectedQuiz || isDeleted(data.selectedQuiz)) return;
            var token = ++questionDialogVersion;
            data.questionOpening = true;
            data.questionError = '';
            data.errors = [];
            questionReturnFocus = document.activeElement;
            if (!questionTemplate) {
                questionTemplate = fetch(
                    'components/lesson-manager/quiz-studio/file/question-form.html?v=2.10.2'
                )
                    .then(function (response) {
                        if (!response.ok)
                            throw new Error(
                                'The question form could not be opened. Please try again.'
                            );
                        return response.text();
                    })
                    .catch(function (error) {
                        questionTemplate = null;
                        throw error;
                    });
            }
            return questionTemplate
                .then(function (template) {
                    if (token !== questionDialogVersion) return;
                    var mount = document.createElement('div');
                    questionMount = mount;
                    document.body.appendChild(mount);
                    questionOverflow = document.body.style.overflow;
                    document.body.style.overflow = 'hidden';
                    questionBackground = Array.from(document.body.children)
                        .filter(function (node) {
                            return node !== mount && !/^(SCRIPT|STYLE|LINK)$/.test(node.tagName);
                        })
                        .map(function (node) {
                            var prior = node.inert;
                            node.inert = true;
                            return { node: node, inert: prior };
                        });
                    data.questionOpen = true;
                    questionView = new Vue({
                        el: mount,
                        template: template,
                        data: data,
                        methods: {
                            saveQuestion: saveQuestion,
                            closeQuestion: closeQuestion,
                            questionDialogKeydown: questionDialogKeydown
                        }
                    });
                    setTimeout(function () {
                        var dialog =
                            questionView && questionView.$el.querySelector('[role=dialog]');
                        if (dialog) dialog.focus({ preventScroll: true });
                    }, 0);
                })
                .catch(function (error) {
                    if (token !== questionDialogVersion) return;
                    closeQuestion(true);
                    fail(
                        error.message ||
                            'The question editor could not be opened. Please try again.'
                    );
                })
                .finally(function () {
                    if (token === questionDialogVersion) data.questionOpening = false;
                });
        }
        function closeQuestion(force) {
            if (force !== true) {
                if (data.saving) return;
                if (
                    JSON.stringify(data.questionForm) !== savedQuestion &&
                    !confirm('Discard the unsaved question changes?')
                )
                    return;
            }
            questionDialogVersion++;
            data.questionOpening = false;
            data.questionOpen = false;
            if (questionView) {
                var element = questionView.$el;
                questionView.$destroy();
                element.remove();
                questionView = null;
            }
            if (questionMount && questionMount.isConnected) questionMount.remove();
            questionMount = null;
            questionBackground.forEach(function (item) {
                if (item.node.isConnected) item.node.inert = item.inert;
            });
            questionBackground = [];
            if (questionOverflow !== null) {
                document.body.style.overflow = questionOverflow;
                questionOverflow = null;
            }
            clearQuestion();
            var target = questionReturnFocus;
            questionReturnFocus = null;
            setTimeout(function () {
                if (target && target.isConnected && !target.closest('[inert]'))
                    target.focus({ preventScroll: true });
            }, 0);
        }
        function questionDialogKeydown(event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                closeQuestion();
                return;
            }
            if (event.key !== 'Tab' || !questionView) return;
            var dialog = questionView.$el.querySelector('[role=dialog]');
            var targets = Array.from(
                dialog.querySelectorAll(
                    'button:not(:disabled),input:not(:disabled),select:not(:disabled),textarea:not(:disabled),[tabindex="0"]'
                )
            ).filter(function (node) {
                return node.getClientRects().length;
            });
            var first = targets[0],
                last = targets[targets.length - 1];
            if (!first) {
                event.preventDefault();
                dialog.focus({ preventScroll: true });
                return;
            }
            if (
                event.shiftKey &&
                (document.activeElement === first || document.activeElement === dialog)
            ) {
                event.preventDefault();
                last.focus();
            } else if (
                !event.shiftKey &&
                (document.activeElement === last || document.activeElement === dialog)
            ) {
                event.preventDefault();
                first.focus();
            }
        }

        function clearQuestion() {
            data.questionForm = newQuestion();
            data.questionForm.quiz_id = data.selectedQuiz ? data.selectedQuiz.id : '';
            data.questionForm.sort_order =
                data.questions.reduce(function (order, item) {
                    return Math.max(order, Number(item.sort_order) || 0);
                }, 0) + 1;
            savedQuestion = JSON.stringify(data.questionForm);
        }

        function saveQuestion() {
            if (!data.selectedQuiz) return fail('Save or select a quiz first.');
            if (!String(data.questionForm.question_text || '').trim())
                return fail('Enter the question text.');
            var x = clone(data.questionForm);
            x.quiz_id = data.selectedQuiz.id;
            x.options = split(x.options_text);
            x.correct_answer =
                x.question_type === 'multiple_answer' ? split(x.correct_text) : x.correct_text;
            delete x.options_text;
            delete x.correct_text;
            if (x.question_type === 'short_answer') x.requires_manual_marking = true;
            return perform('SaveQuestion', x, function (r) {
                if (r.success) {
                    closeQuestion(true);
                    ok('Question saved.');
                    changed();
                    return loadQuestions();
                } else fail(msg(r, 'Question could not be saved.'));
            });
        }

        function removeQuestion(x) {
            if (
                !confirm(
                    'Delete this question? It will be hidden, marked deleted, and kept for recovery.'
                )
            )
                return;
            perform('DeleteQuestion', { id: x.id }, function (r) {
                if (r.success) {
                    ok('Question moved to deleted items.');
                    loadQuestions();
                    changed();
                } else fail(msg(r, 'Question could not be deleted.'));
            });
        }

        function restoreQuestion(x) {
            perform('RestoreQuestion', { id: x.id }, function (r) {
                if (r.success) {
                    ok('Question restored.');
                    loadQuestions();
                    changed();
                } else fail(msg(r, 'Question could not be restored.'));
            });
        }

        // Question previews and shared helpers.
        function togglePreview() {
            data.preview = !data.preview;
        }

        function options(q) {
            return Array.isArray(q.options) ? q.options : split(String(q.options || ''));
        }

        function split(v) {
            return String(v || '')
                .split(/\r?\n|,/)
                .map(function (x) {
                    return x.trim();
                })
                .filter(function (x) {
                    return x;
                });
        }

        function statusClass(v) {
            return 'lm-badge ' + String(v || 'draft').toLowerCase();
        }

        function isDeleted(x) {
            return !!x && String(x.status || '').toLowerCase() === 'deleted';
        }

        function go(p) {
            if (
                (JSON.stringify(data.quizForm) !== savedQuiz ||
                    JSON.stringify(data.questionForm) !== savedQuestion) &&
                !confirm('Leave this editor and discard unsaved quiz or question changes?')
            )
                return;
            if (router && router.appNavigate) router.appNavigate('../' + p);
            else location.hash = '#/app/lesson-manager/' + p;
        }

        function quizCopy(value) {
            var result = Object.assign(newQuiz(), clone(value));
            ['random_questions', 'random_answers', 'negative_marking'].forEach(function (key) {
                result[key] = [true, 1, '1', 'true', 'yes'].indexOf(result[key]) !== -1;
            });
            return result;
        }
        function clone(x) {
            return JSON.parse(JSON.stringify(x || {}));
        }

        function msg(r, d) {
            return (
                (r &&
                    (r.message ||
                        (typeof r.result === 'string'
                            ? r.result
                            : r.result && r.result.message))) ||
                d
            );
        }

        function fail(x) {
            if (data.questionOpen) {
                data.questionError = x;
                data.info = [];
                return;
            }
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
        function perform(name, payload, done) {
            if (data.saving || data.generating) return;
            data.saving = true;
            if (data.questionOpen) data.questionError = '';
            return request(api.services[name](payload))
                .then(done)
                .catch(function () {
                    fail(
                        'The change could not be saved. Your edits are still here. Please try again.'
                    );
                })
                .finally(function () {
                    data.saving = false;
                });
        }
        function changed() {
            if (embedded && embedded.onChanged) embedded.onChanged();
        }
        return exports.vue;
    }
    createController(exports);
    exports.createEmbeddedEditor = function (options) {
        return createController({}, options);
    };
    function ensureStyles() {
        if (!document.getElementById('lesson-question-style')) {
            var dialogStyle = document.createElement('link');
            dialogStyle.id = 'lesson-question-style';
            dialogStyle.rel = 'stylesheet';
            dialogStyle.href =
                'components/lesson-manager/quiz-studio/file/question-editor.css?v=2.10.2';
            document.head.appendChild(dialogStyle);
        }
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
