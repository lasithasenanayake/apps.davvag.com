WEBDOCK.component().register(function (exports) {
    var api,
        router,
        metadataTimer,
        richEditorReady = false;
    var videoDirty = { title: false, thumbnail_url: false, transcript: false };
    var lessonRequest = 0,
        childRequest = 0,
        modalRequest = 0,
        metadataRequest = 0;
    var returnFocus,
        previousOverflow,
        formSnapshot = '',
        quizView = null;
    var data = {
        courses: [],
        subjects: [],
        assignments: [],
        lessons: [],
        content: [],
        videos: [],
        rules: [],
        quizzes: [],
        courseId: '',
        subjectId: '',
        selected: null,
        showDeleted: false,
        errors: [],
        info: [],
        loading: true,
        lessonsLoading: false,
        childrenLoading: false,
        saving: false,
        lessonDetailsOpen: true,
        editorType: '',
        editorTitle: '',
        editorLoading: false,
        modalError: '',
        modalInfo: '',
        quizState: null,
        metadataLoading: false,
        assetUploading: false,
        metadataMessages: [],
        lessonForm: newLesson(),
        contentForm: newContent(),
        videoForm: newVideo(),
        ruleForm: newRule()
    };
    exports.vue = {
        data: data,
        methods: {
            go: go,
            onCourseChange: onCourseChange,
            loadLessons: loadLessons,
            subjectsForCourse: subjectsForCourse,
            newLesson: clearLesson,
            selectLesson: selectLesson,
            saveLesson: saveLesson,
            removeLesson: removeLesson,
            restoreLesson: restoreLesson,
            move: move,
            newContent: openNewContent,
            editContent: editContent,
            saveContent: saveContent,
            removeContent: removeContent,
            restoreContent: restoreContent,
            newVideo: openNewVideo,
            editVideo: editVideo,
            saveVideo: saveVideo,
            removeVideo: removeVideo,
            restoreVideo: restoreVideo,
            newRule: openNewRule,
            editRule: editRule,
            saveRule: saveRule,
            removeRule: removeRule,
            restoreRule: restoreRule,
            newQuiz: function () {
                return openQuiz();
            },
            editQuiz: openQuiz,
            removeQuiz: removeQuiz,
            restoreQuiz: restoreQuiz,
            closeEditor: closeEditor,
            modalKeydown: modalKeydown,
            modalBusy: modalBusy,
            saveEditor: saveEditor,
            canEdit: canEdit,
            activeCount: activeCount,
            activeLessonCount: activeLessonCount,
            assignmentTitle: assignmentTitle,
            assignmentsForSubject: assignmentsForSubject,
            selectAssignment: selectAssignment,
            courseTitle: courseTitle,
            subjectTitle: subjectTitle,
            statusClass: statusClass,
            lessonAccessLabel: lessonAccessLabel,
            richCommand: richCommand,
            syncRichText: syncRichText,
            uploadContentFile: uploadContentFile,
            uploadRichImage: uploadRichImage,
            uploadLocalVideo: uploadLocalVideo,
            uploadAssignmentSupport: uploadAssignmentSupport,
            scheduleMetadata: scheduleMetadata,
            fetchVideoMetadata: fetchVideoMetadata,
            markVideoField: markVideoField,
            onProviderChange: onProviderChange,
            isDeleted: isDeleted
        },
        onReady: init,
        beforeDestroy: function () {
            closeEditor(true);
            clearTimeout(metadataTimer);
        }
    };
    exports.onReady = function () {};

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
            .then(function (r) {
                if (!r || !r.success)
                    throw new Error(
                        message(r, 'The request could not be completed. Please try again.')
                    );
                return r.result;
            });
    }
    function init() {
        api = exports.getComponent('api');
        router = exports.getShellComponent('soss-routes');
        ensureStyles();
        call('Bootstrap', {})
            .then(function (x) {
                data.courses = x.courses || [];
                data.subjects = x.subjects || [];
                data.assignments = x.assignments || [];
                if (data.courses.length) {
                    data.courseId = data.courses[0].id;
                    onCourseChange();
                }
            })
            .catch(function (e) {
                fail(e.message);
            })
            .finally(function () {
                data.loading = false;
            });
    }
    function ensureStyles() {
        [
            ['lesson-studio-base-css', 'lesson-style', 'lesson-manager.css'],
            ['lesson-ui-css', 'lesson-style', 'lesson-ui.css'],
            ['lesson-studio-css', 'studio', 'studio.css']
        ].forEach(function (item) {
            if (document.getElementById(item[0])) return;
            var link = document.createElement('link');
            link.id = item[0];
            link.rel = 'stylesheet';
            link.href = 'components/lesson-manager/' + item[1] + '/file/' + item[2] + '?v=2.10.0';
            document.head.appendChild(link);
        });
    }
    function activeCount(items) {
        return items.filter(function (x) {
            return !isDeleted(x);
        }).length;
    }
    function activeLessonCount() {
        return activeCount(data.lessons);
    }
    function canEdit() {
        return (
            !!data.selected && !isDeleted(data.selected) && !data.childrenLoading && !data.saving
        );
    }
    function resetChildren() {
        childRequest++;
        data.content = [];
        data.videos = [];
        data.rules = [];
        data.quizzes = [];
        data.childrenLoading = false;
    }
    function subjectsForCourse() {
        return data.subjects.filter(function (x) {
            return String(x.course_id) === String(data.courseId);
        });
    }
    function onCourseChange() {
        var available = subjectsForCourse();
        data.subjectId = available.length ? available[0].id : '';
        loadLessons();
    }
    function loadLessons() {
        var id = ++lessonRequest,
            selectedId = data.selected && data.selected.id;
        data.selected = null;
        resetChildren();
        data.lessonForm = newLesson();
        data.lessonForm.subject_id = data.subjectId;
        if (!data.subjectId) {
            data.lessons = [];
            data.lessonsLoading = false;
            return Promise.resolve();
        }
        data.lessonsLoading = true;
        return call('ListLessons', {
            subject_id: data.subjectId,
            include_deleted: data.showDeleted
        })
            .then(function (rows) {
                if (id !== lessonRequest) return;
                data.lessons = rows || [];
                data.lessons.sort(function (a, b) {
                    return Number(a.lesson_order) - Number(b.lesson_order);
                });
                var selected =
                    data.lessons.find(function (x) {
                        return String(x.id) === String(selectedId);
                    }) || data.lessons[0];
                if (selected) selectLesson(selected);
                else clearLesson();
            })
            .catch(function (e) {
                if (id === lessonRequest) {
                    data.lessons = [];
                    fail(e.message);
                }
            })
            .finally(function () {
                if (id === lessonRequest) data.lessonsLoading = false;
            });
    }
    function clearLesson() {
        resetChildren();
        data.selected = null;
        data.lessonDetailsOpen = true;
        data.lessonForm = newLesson();
        data.lessonForm.subject_id = data.subjectId;
        data.lessonForm.lesson_order = activeLessonCount() + 1;
    }
    function selectLesson(x) {
        data.selected = x;
        data.lessonForm = clone(x);
        data.lessonForm.is_free = x.is_free == null ? true : truthy(x.is_free);
        [
            'progression_enabled',
            'require_reading',
            'require_video',
            'require_quiz',
            'require_assignment',
            'require_teacher_approval'
        ].forEach(function (key) {
            data.lessonForm[key] = truthy(x[key]);
        });
        data.lessonForm.required_credit_points = Number(x.required_credit_points || 0);
        data.lessonDetailsOpen = false;
        resetChildren();
        loadChildren(x.id);
    }
    function loadChildren(id) {
        var token = ++childRequest;
        data.childrenLoading = true;
        var payload = { lesson_id: id, include_deleted: data.showDeleted };
        return Promise.all(
            [
                ['ListContent', 'content'],
                ['ListVideos', 'videos'],
                ['ListAssignmentRules', 'rules'],
                ['ListQuizzes', 'quizzes']
            ].map(function (item) {
                return call(item[0], payload)
                    .then(function (rows) {
                        if (
                            token !== childRequest ||
                            !data.selected ||
                            String(data.selected.id) !== String(id)
                        )
                            return;
                        data[item[1]] = rows || [];
                        data[item[1]].sort(function (a, b) {
                            return Number(a.sort_order || a.id) - Number(b.sort_order || b.id);
                        });
                    })
                    .catch(function (e) {
                        if (token === childRequest) fail(e.message);
                    });
            })
        ).finally(function () {
            if (token === childRequest) data.childrenLoading = false;
        });
    }
    function refreshQuizzes() {
        if (!data.selected) return;
        var id = data.selected.id;
        return call('ListQuizzes', { lesson_id: id, include_deleted: data.showDeleted })
            .then(function (rows) {
                if (data.selected && String(data.selected.id) === String(id))
                    data.quizzes = rows || [];
            })
            .catch(function (e) {
                fail(e.message);
            });
    }
    function saveLesson() {
        if (data.saving || !data.subjectId) return;
        if (!String(data.lessonForm.title || '').trim()) return fail('Give the lesson a title.');
        data.lessonForm.subject_id = data.subjectId;
        delete data.lessonForm.course_id;
        data.saving = true;
        return call('SaveLesson', clone(data.lessonForm))
            .then(function (lesson) {
                data.selected = lesson;
                ok('Lesson saved. You can add or update its content below.');
                return loadLessons();
            })
            .catch(function (e) {
                fail(e.message);
            })
            .finally(function () {
                data.saving = false;
            });
    }
    function mutate(name, item, text, refresh) {
        if (data.saving) return;
        data.saving = true;
        return call(name, { id: item.id })
            .then(function () {
                ok(text);
                return refresh();
            })
            .catch(function (e) {
                fail(e.message);
            })
            .finally(function () {
                data.saving = false;
            });
    }
    function removeLesson(x) {
        if (confirm('Delete “' + x.title + '”? Its content will be kept for recovery.'))
            return mutate('DeleteLesson', x, 'Lesson moved to deleted items.', loadLessons);
    }
    function restoreLesson(x) {
        return mutate('RestoreLesson', x, 'Lesson restored as a draft.', loadLessons);
    }
    function move(x, offset) {
        if (data.saving) return;
        var index = data.lessons.indexOf(x),
            target = index + offset;
        if (target < 0 || target >= data.lessons.length) return;
        var rows = data.lessons.slice();
        rows.splice(index, 1);
        rows.splice(target, 0, x);
        data.saving = true;
        return call('ReorderLessons', { lessons: rows })
            .then(loadLessons)
            .catch(function (e) {
                fail(e.message);
            })
            .finally(function () {
                data.saving = false;
            });
    }
    function refreshChildren() {
        return data.selected ? loadChildren(data.selected.id) : Promise.resolve();
    }
    function removeChild(name, x, label) {
        if (confirm('Delete this ' + label + '? It will be hidden and kept for recovery.'))
            return mutate(name, x, label + ' moved to deleted items.', refreshChildren);
    }
    function removeContent(x) {
        return removeChild('DeleteContent', x, 'material');
    }
    function restoreContent(x) {
        return mutate('RestoreContent', x, 'Material restored.', refreshChildren);
    }
    function removeVideo(x) {
        return removeChild('DeleteVideo', x, 'video');
    }
    function restoreVideo(x) {
        return mutate('RestoreVideo', x, 'Video restored.', refreshChildren);
    }
    function removeRule(x) {
        return removeChild('DeleteAssignmentRule', x, 'assignment link');
    }
    function restoreRule(x) {
        return mutate('RestoreAssignmentRule', x, 'Assignment link restored.', refreshChildren);
    }
    function removeQuiz(x) {
        return removeChild('DeleteQuiz', x, 'quiz');
    }
    function restoreQuiz(x) {
        return mutate('RestoreQuiz', x, 'Quiz restored as a draft.', refreshChildren);
    }

    // One locked dialog hosts every editor. Outside clicks cannot dismiss a draft.
    function modalBusy() {
        return (
            data.saving ||
            data.assetUploading ||
            data.metadataLoading ||
            !!(
                data.quizState &&
                (data.quizState.saving || data.quizState.generating || data.quizState.questionOpen)
            )
        );
    }
    function currentForm() {
        return data.editorType === 'material'
            ? data.contentForm
            : data.editorType === 'video'
              ? data.videoForm
              : data.editorType === 'assignment'
                ? data.ruleForm
                : {};
    }
    function openEditor(type, title) {
        if (!canEdit() || data.editorType) return false;
        returnFocus = document.activeElement;
        previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        data.modalError = '';
        data.modalInfo = '';
        data.editorType = type;
        data.editorTitle = title;
        formSnapshot = JSON.stringify(currentForm());
        setTimeout(function () {
            if (type === 'material') initializeRichEditor(data.contentForm.body || '');
            var dialog = document.getElementById('lessonStudioDialog');
            if (dialog) dialog.focus({ preventScroll: true });
        }, 0);
        return true;
    }
    function closeEditor(force) {
        if (!data.editorType) return;
        if (force !== true) {
            if (modalBusy()) return;
            if (data.editorType === 'material') syncRichText();
            if (
                data.editorType !== 'quiz' &&
                JSON.stringify(currentForm()) !== formSnapshot &&
                !confirm('Discard the unsaved changes in this editor?')
            )
                return;
            if (
                data.editorType === 'quiz' &&
                quizView &&
                quizView.hasUnsavedChanges() &&
                !confirm('Discard the unsaved quiz or question changes?')
            )
                return;
        }
        modalRequest++;
        metadataRequest++;
        clearTimeout(metadataTimer);
        richEditorReady = false;
        if (quizView) {
            quizView.$destroy();
            quizView = null;
        }
        data.quizState = null;
        data.editorType = '';
        data.editorLoading = false;
        data.metadataLoading = false;
        document.body.style.overflow = previousOverflow || '';
        setTimeout(function () {
            if (returnFocus && returnFocus.isConnected) returnFocus.focus({ preventScroll: true });
        }, 0);
    }
    function modalKeydown(event) {
        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            closeEditor();
            return;
        }
        if (event.key !== 'Tab') return;
        var dialog = document.getElementById('lessonStudioDialog');
        var targets = Array.from(
            dialog.querySelectorAll(
                'button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea:not([disabled]),[contenteditable=true],[tabindex="0"]'
            )
        ).filter(function (el) {
            return el.getClientRects().length;
        });
        var first = targets[0],
            last = targets[targets.length - 1];
        if (!first) {
            event.preventDefault();
            dialog.focus();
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
    function nextOrder(rows) {
        return (
            rows.reduce(function (n, x) {
                return Math.max(n, Number(x.sort_order) || 0);
            }, 0) + 1
        );
    }
    function openNewContent() {
        if (!canEdit()) return;
        data.contentForm = newContent();
        data.contentForm.lesson_id = data.selected.id;
        data.contentForm.sort_order = nextOrder(data.content);
        openEditor('material', 'Add material');
    }
    function editContent(x) {
        if (!canEdit() || isDeleted(x)) return;
        data.contentForm = clone(x);
        data.contentForm.is_required = x.is_required == null ? true : truthy(x.is_required);
        openEditor('material', 'Edit material');
    }
    function openNewVideo() {
        if (!canEdit()) return;
        data.videoForm = newVideo();
        data.videoForm.sort_order = nextOrder(data.videos);
        videoDirty = { title: false, thumbnail_url: false, transcript: false };
        data.metadataMessages = [];
        openEditor('video', 'Add video');
    }
    function editVideo(x) {
        if (!canEdit() || isDeleted(x)) return;
        data.videoForm = clone(x);
        data.videoForm.is_required = x.is_required == null ? true : truthy(x.is_required);
        videoDirty = { title: true, thumbnail_url: true, transcript: true };
        data.metadataMessages = [];
        openEditor('video', 'Edit video');
    }
    function assignmentsForSubject() {
        return data.assignments.filter(function (x) {
            return String(x.subject_id) === String(data.subjectId) && !isDeleted(x);
        });
    }
    function assignmentTitle(rule) {
        var a = data.assignments.find(function (x) {
            return String(x.id) === String(rule.assignment_id);
        });
        return a ? a.title : 'Assignment #' + rule.assignment_id;
    }
    function openNewRule() {
        if (!canEdit()) return;
        data.ruleForm = newRule();
        openEditor('assignment', 'Add assignment');
    }
    function selectAssignment() {
        var a = data.assignments.find(function (x) {
            return String(x.id) === String(data.ruleForm.assignment_id);
        });
        data.ruleForm.assignment = a ? clone(a) : newRule().assignment;
        if (data.ruleForm.assignment.due_at)
            data.ruleForm.assignment.due_at = String(data.ruleForm.assignment.due_at)
                .replace(' ', 'T')
                .slice(0, 16);
    }
    function editRule(x) {
        if (!canEdit() || isDeleted(x)) return;
        data.ruleForm = clone(x);
        ['allow_resubmission', 'allow_late', 'requires_approval'].forEach(function (key) {
            data.ruleForm[key] = x[key] == null ? true : truthy(x[key]);
        });
        selectAssignment();
        openEditor('assignment', 'Edit assignment');
    }
    function saveEditor() {
        if (data.editorType === 'material') return saveContent();
        if (data.editorType === 'video') return saveVideo();
        if (data.editorType === 'assignment') return saveRule();
    }
    function saveItem(name, form, label) {
        if (!canEdit() || modalBusy()) return;
        form.lesson_id = data.selected.id;
        data.saving = true;
        data.modalError = '';
        return call(name, clone(form))
            .then(function () {
                closeEditor(true);
                ok(label + ' saved.');
                if (name === 'SaveAssignmentRule')
                    call('Bootstrap', {})
                        .then(function (x) {
                            data.assignments = x.assignments || [];
                        })
                        .catch(function (e) {
                            fail(e.message);
                        });
                return refreshChildren();
            })
            .catch(function (e) {
                fail(e.message);
            })
            .finally(function () {
                data.saving = false;
            });
    }
    function saveContent() {
        syncRichText();
        if (!String(data.contentForm.title || '').trim()) return fail('Give the material a title.');
        return saveItem('SaveContent', data.contentForm, 'Material');
    }
    function saveVideo() {
        if (!String(data.videoForm.title || '').trim()) return fail('Give the video a title.');
        if (!data.videoForm.video_url && !data.videoForm.media_reference)
            return fail('Paste a video URL or upload a video.');
        return saveItem('SaveVideo', data.videoForm, 'Video');
    }
    function saveRule() {
        if (!String(data.ruleForm.assignment.title || '').trim())
            return fail('Give the assignment a title.');
        return saveItem('SaveAssignmentRule', data.ruleForm, 'Assignment');
    }
    function openQuiz(quiz) {
        if (!openEditor('quiz', quiz ? 'Edit quiz' : 'Add quiz')) return;
        var token = ++modalRequest,
            lessonId = data.selected.id;
        data.editorLoading = true;
        var component = new Promise(function (resolve, reject) {
            exports.getAppComponent('lesson-manager', 'quiz-studio', function (value) {
                if (!value || typeof value.createEmbeddedEditor !== 'function')
                    return reject(
                        new Error(
                            'The quiz editor could not be loaded. Please close and try again.'
                        )
                    );
                resolve(value);
            });
        });
        return Promise.all([
            component,
            fetch('components/lesson-manager/quiz-studio/file/partial.html?v=2.10.2').then(
                function (r) {
                    if (!r.ok) throw new Error('The quiz form could not be loaded.');
                    return r.text();
                }
            )
        ])
            .then(function (parts) {
                if (token !== modalRequest || data.editorType !== 'quiz') return;
                var template = document.createElement('template');
                template.innerHTML = parts[1];
                var editor = template.content.querySelector('[data-quiz-editor]');
                if (!editor)
                    throw new Error('The quiz editor is unavailable. Refresh and try again.');
                var config = parts[0].createEmbeddedEditor({
                    api: api,
                    lessonId: lessonId,
                    quiz: quiz ? clone(quiz) : null,
                    onChanged: refreshQuizzes
                });
                data.quizState = config.data;
                var mount = document.getElementById('lessonQuizEditor');
                quizView = new Vue({
                    el: mount,
                    template:
                        '<div id="lessonQuizEditor" class="lm-embedded-quiz"><div class="lm-alert error" role="alert" v-for="e in errors">{{e}}</div><div class="lm-alert info" role="status" v-for="m in info">{{m}}</div><fieldset :disabled="saving||generating">' +
                        editor.innerHTML +
                        '</fieldset></div>',
                    data: config.data,
                    methods: config.methods,
                    beforeDestroy: config.beforeDestroy
                });
                config.onReady();
            })
            .catch(function (e) {
                if (token === modalRequest) fail(e.message);
            })
            .finally(function () {
                if (token === modalRequest) data.editorLoading = false;
            });
    }

    // Existing form defaults, rich-text, uploader, and provider integrations follow.
    function newLesson() {
        return {
            subject_id: '',
            title: '',
            description: '',
            lesson_order: 1,
            passing_mark: 70,
            status: 'draft',
            available_at: '',
            progression_enabled: true,
            is_free: true,
            required_credit_points: 0,
            require_reading: true,
            require_video: false,
            require_quiz: false,
            require_assignment: false,
            require_teacher_approval: false
        };
    }

    function newContent() {
        return {
            lesson_id: '',
            content_type: 'article',
            title: '',
            body: '',
            url: '',
            embed_url: '',
            file_name: '',
            sort_order: 1,
            is_required: true,
            status: 'published'
        };
    }

    function newVideo() {
        return {
            lesson_id: '',
            title: '',
            provider: 'youtube',
            video_url: '',
            media_reference: '',
            thumbnail_url: '',
            duration_seconds: 0,
            transcript: '',
            caption_url: '',
            sort_order: 1,
            is_required: true,
            status: 'published'
        };
    }

    function newRule() {
        return {
            lesson_id: '',
            assignment_id: '',
            submission_type: 'file_and_text',
            passing_mark: 50,
            allowed_formats: 'pdf,doc,docx,jpg,png,mp4,mp3,zip',
            max_file_size_mb: 50,
            max_submissions: 3,
            allow_resubmission: true,
            allow_late: true,
            requires_approval: true,
            supporting_files: [],
            status: 'active',
            assignment: {
                title: '',
                description: '',
                due_at: '',
                max_mark: 100,
                late_penalty_per_day: 0,
                status: 'published'
            }
        };
    }

    function initializeRichEditor(value) {
        var editor = document.getElementById('lessonRichTextEditor');
        if (!editor) return;
        richEditorReady = true;
        editor.innerHTML = value || '';
        syncRichText();
    }

    function syncRichText() {
        var editor = document.getElementById('lessonRichTextEditor');
        if (editor && richEditorReady) data.contentForm.body = editor.innerHTML;
    }

    function richCommand(command, value) {
        var editor = document.getElementById('lessonRichTextEditor');
        if (!editor) return;
        editor.focus();
        if (command === 'createLink') {
            value = window.prompt('Link URL', 'https://');
            if (!value) return;
        }
        if (command === 'insertImage') {
            value = window.prompt('Image URL', 'https://');
            if (!value) return;
        }
        document.execCommand(command, false, value || null);
        syncRichText();
    }

    // Upload files and store the returned references in the current form.
    function uploadContentFile(event) {
        var file = event.target.files && event.target.files[0];
        if (!file) return;
        if (data.contentForm.content_type === 'pdf_embed') {
            if (String(file.type || '') !== 'application/pdf' && !/\.pdf$/i.test(file.name))
                return fail('Select a PDF file.');
            uploadAsset(file, 'lesson_manager_assets', function (reference) {
                data.assetUploading = true;
                request(
                    api.services.RegisterReusableAsset({
                        asset_kind: 'pdf',
                        file_name: file.name,
                        media_reference: reference,
                        source_name: file.name
                    })
                )
                    .then(function (r) {
                        data.assetUploading = false;
                        if (!r.success)
                            return fail(message(r, 'The reusable PDF could not be registered.'));
                        var asset = r.result || {};
                        data.contentForm.url = asset.media_reference || reference;
                        data.contentForm.embed_url = data.contentForm.url;
                        data.contentForm.file_name = file.name;
                        data.contentForm.mime_type = 'application/pdf';
                        if (!data.contentForm.title) data.contentForm.title = file.name;
                        ok('Reusable PDF uploaded and verified. Save the material to publish it.');
                    })
                    .catch(function () {
                        data.assetUploading = false;
                        fail('The reusable PDF could not be registered.');
                    });
            });
            return;
        }
        uploadAsset(file, 'lesson_content_resource', function (reference) {
            data.contentForm.url = reference;
            data.contentForm.file_name = file.name;
            if (!data.contentForm.title) data.contentForm.title = file.name;
            ok('Resource uploaded. Save the material to publish it.');
        });
    }

    function uploadRichImage(event) {
        var file = event.target.files && event.target.files[0];
        if (!file) return;
        if (String(file.type || '').indexOf('image/') !== 0) return fail('Select an image file.');
        uploadAsset(file, 'lesson_content_image', function (reference) {
            var editor = document.getElementById('lessonRichTextEditor');
            if (editor) {
                editor.focus();
                document.execCommand('insertImage', false, reference);
                syncRichText();
                ok('Image inserted. Save the material to publish it.');
            }
        });
    }

    function uploadLocalVideo(event) {
        var file = event.target.files && event.target.files[0];
        if (!file) return;
        if (String(file.type || '').indexOf('video/') !== 0) return fail('Select a video file.');
        uploadAsset(file, 'lesson_video', function (reference) {
            metadataRequest++;
            clearTimeout(metadataTimer);
            data.metadataLoading = false;
            data.videoForm.provider = 'local';
            data.videoForm.video_url = '';
            data.videoForm.media_reference = reference;
            if (!data.videoForm.title) data.videoForm.title = file.name;
            ok('Video uploaded. Add its details and save it.');
        });
    }

    function uploadAssignmentSupport(event) {
        var file = event.target.files && event.target.files[0];
        if (!file) return;
        uploadAsset(file, 'lesson_assignment_support', function (reference) {
            var files = Array.isArray(data.ruleForm.supporting_files)
                ? data.ruleForm.supporting_files.slice()
                : [];
            files.push({ name: file.name, media_reference: reference });
            data.ruleForm.supporting_files = files;
            ok('Supporting file uploaded. Save the assignment rule to publish it.');
        });
    }

    function uploadAsset(file, namespace, done) {
        if (data.assetUploading) return;
        data.assetUploading = true;
        file.uploadName = 'lm-' + Date.now() + '-' + file.name.replace(/[^A-Za-z0-9._-]/g, '_');
        exports.getAppComponent('davvag-tools', 'davvag-file-uploader', function (uploader) {
            if (!uploader || typeof uploader.upload_uncompressed !== 'function') {
                data.assetUploading = false;
                return fail('The uploader could not be opened. Please try again.');
            }
            uploader.initialize();
            var uploadModal = document.getElementById('davvagfileupload');
            if (uploadModal) uploadModal.classList.add('lm-studio-upload');
            uploader.upload_uncompressed([file], namespace, null, function () {
                if (typeof uploader.close === 'function') uploader.close();
                data.assetUploading = false;
                setTimeout(function () {
                    var dialog = document.getElementById('lessonStudioDialog');
                    if (dialog) dialog.focus({ preventScroll: true });
                }, 350);
                if (file.status !== true) return fail('The file upload failed.');
                done(
                    'components/dock/soss-uploader/service/get/' + namespace + '/' + file.uploadName
                );
            });
            var backdrop = document.querySelector('.modal-backdrop:last-of-type');
            if (backdrop && uploadModal) backdrop.classList.add('lm-studio-upload-backdrop');
        });
    }

    // Track manual edits so automatic metadata does not overwrite them.
    function markVideoField(field) {
        videoDirty[field] = true;
    }

    function onProviderChange() {
        data.metadataMessages = [];
        if (data.videoForm.video_url) scheduleMetadata();
    }

    function scheduleMetadata() {
        if (metadataTimer) clearTimeout(metadataTimer);
        if (
            ['youtube', 'facebook'].indexOf(String(data.videoForm.provider).toLowerCase()) < 0 ||
            !data.videoForm.video_url ||
            data.editorType !== 'video'
        )
            return;
        metadataTimer = setTimeout(function () {
            fetchVideoMetadata(false);
        }, 800);
    }

    function fetchVideoMetadata(force) {
        if (data.metadataLoading || data.editorType !== 'video') return;
        var provider = String(data.videoForm.provider || '').toLowerCase(),
            url = String(data.videoForm.video_url || '').trim();
        if (['youtube', 'facebook'].indexOf(provider) < 0)
            return fail('Automatic metadata is available for YouTube and Facebook only.');
        if (!url) return fail('Enter a video URL first.');
        if (
            force &&
            (videoDirty.title || videoDirty.thumbnail_url || videoDirty.transcript) &&
            !confirm(
                'Refresh metadata and replace fields you have edited where provider data is available?'
            )
        )
            return;
        var token = ++metadataRequest;
        data.metadataLoading = true;
        data.metadataMessages = [];
        request(api.services.FetchVideoMetadata({ provider: provider, video_url: url }))
            .then(function (r) {
                if (
                    token !== metadataRequest ||
                    data.editorType !== 'video' ||
                    url !== String(data.videoForm.video_url || '').trim()
                ) {
                    if (token === metadataRequest) data.metadataLoading = false;
                    return;
                }
                data.metadataLoading = false;
                if (!r.success) return fail(message(r, 'Video metadata could not be fetched.'));
                var x = r.result || {};
                if (x.title && (force || !videoDirty.title || !data.videoForm.title))
                    data.videoForm.title = x.title;
                if (
                    x.thumbnail_url &&
                    (force || !videoDirty.thumbnail_url || !data.videoForm.thumbnail_url)
                )
                    data.videoForm.thumbnail_url = x.thumbnail_url;
                if (x.transcript && (force || !videoDirty.transcript || !data.videoForm.transcript))
                    data.videoForm.transcript = x.transcript;
                if (x.duration_seconds && (!data.videoForm.duration_seconds || force))
                    data.videoForm.duration_seconds = x.duration_seconds;
                data.metadataMessages = x.messages || [];
                ok(
                    'Available ' +
                        (provider === 'youtube' ? 'YouTube' : 'Facebook') +
                        ' metadata loaded. Review it before saving.'
                );
            })
            .catch(function () {
                if (
                    token !== metadataRequest ||
                    data.editorType !== 'video' ||
                    url !== String(data.videoForm.video_url || '').trim()
                ) {
                    if (token === metadataRequest) data.metadataLoading = false;
                    return;
                }
                data.metadataLoading = false;
                fail('Video metadata could not be fetched.');
            });
    }

    function courseTitle(id) {
        var t = id;
        data.courses.forEach(function (x) {
            if (String(x.id) === String(id)) t = x.code + ' · ' + x.title;
        });
        return t;
    }

    function subjectTitle(id) {
        var t = '';
        data.subjects.forEach(function (x) {
            if (String(x.id) === String(id)) t = x.code + ' · ' + x.title;
        });
        return t || 'selected subject';
    }

    function statusClass(v) {
        return 'lm-badge ' + String(v || 'draft').toLowerCase();
    }

    function lessonAccessLabel(lesson) {
        return lesson.is_free === undefined || lesson.is_free === null || truthy(lesson.is_free)
            ? 'Free'
            : String(Number(lesson.required_credit_points || 0)) + ' credit points';
    }

    function go(p) {
        if (router && router.appNavigate) router.appNavigate('../' + p);
        else location.hash = '#/app/lesson-manager/' + p;
    }

    function clone(x) {
        return JSON.parse(JSON.stringify(x || {}));
    }

    function truthy(v) {
        return (
            v === true ||
            v === 1 ||
            v === '1' ||
            String(v).toLowerCase() === 'true' ||
            String(v).toLowerCase() === 'yes'
        );
    }

    function message(r, d) {
        return (
            (r &&
                (r.message ||
                    (typeof r.result === 'string' ? r.result : r.result && r.result.message))) ||
            d
        );
    }

    function fail(x) {
        if (data.editorType) {
            data.modalError = x;
            data.modalInfo = '';
            return;
        }
        data.errors = [x];
        data.info = [];
    }

    function ok(x) {
        if (data.editorType) {
            data.modalInfo = x;
            data.modalError = '';
            return;
        }
        data.info = [x];
        data.errors = [];
    }

    function isDeleted(x) {
        return !!x && String(x.status || '').toLowerCase() === 'deleted';
    }
});
