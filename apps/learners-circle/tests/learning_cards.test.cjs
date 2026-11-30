const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {JSDOM, VirtualConsole} = require('jsdom');
const apps = path.resolve(__dirname, '../..');
const source = name => fs.readFileSync(path.join(apps, 'lesson-manager/components/learn', name), 'utf8');
const settle = async () => {for (let i = 0; i < 15; i++) await new Promise(setImmediate);};
const courses = [{id: 4, code: 'MATH', title: 'Mathematics', total_lessons: 2, completed_lessons: 1, completion_percentage: 50}];
const lessons = [
    {id: 56, course_id: 4, subject_id: 5, title: 'Fractions', lesson_order: 1, subject: {id: 5, code: 'NUM', title: 'Numbers'}, unlocked: true, progress: {lesson_completed: 'true'}, content: [{id: 1, title: 'Let’s learn fractions', body: '<p>Lesson material</p>'}], videos: [], quizzes: [], assignmentRules: [], require_reading: true},
    {id: 57, course_id: 4, subject_id: 6, title: 'Triangles', lesson_order: 1, subject: {id: 6, code: 'GEO', title: 'Geometry'}, unlocked: true, progress: {}, content: [], videos: [], quizzes: [], assignmentRules: []}
];

function mount(t, query = '') {
    const errors = [], requests = [];
    const dom = new JSDOM('<!doctype html><html><body><div id="learn">' + source('partial.html') + '</div></body></html>', {
        url: 'http://localhost/davvag-core/#/app/learners-circle/learn' + query,
        runScripts: 'outside-only', virtualConsole: new VirtualConsole().on('jsdomError', error => errors.push(error))
    });
    t.after(() => dom.window.close());
    const w = dom.window;
    w.setInterval = () => 1;
    w.matchMedia = () => ({matches: false});
    w.HTMLElement.prototype.scrollIntoView = function () {};
    w.eval(fs.readFileSync(path.join(apps, 'dock/shell/soss-routes-vue/vue.min.js'), 'utf8'));
    const OriginalFunction = w.Function;
    w.Function = function (...args) {try {return OriginalFunction(...args);} catch (error) {errors.push(error); throw error;}};
    w.Vue.config.errorHandler = error => errors.push(error);
    const services = {};
    for (const name of ['LearnerOverview', 'StudentCourses', 'LearningCourse', 'StartLesson', 'SaveLearningPosition']) {
        services[name] = payload => {
            const request = {name, payload};
            requests.push(request);
            return {then(resolve) {
                request.resolve = resolve;
                if (name === 'StartLesson' || name === 'SaveLearningPosition') resolve({success: true, result: {}});
                return {error(reject) {request.reject = reject;}};
            }};
        };
    }
    const exported = {getComponent: () => ({services}), getShellComponent: () => ({})};
    w.WEBDOCK = {component: () => ({register: fn => fn(exported)})};
    w.eval(source('script.js'));
    const app = new w.Vue(Object.assign({}, exported.vue, {el: '#learn'}));
    exported.vue.onReady(null, [w.document.getElementById('learn')]);
    async function respond(name, result, success = true) {
        const request = requests.find(request => request.name === name && !request.responded);
        assert.ok(request, 'Expected ' + name + ' request');
        request.responded = true;
        request.resolve({success, result});
        await settle();
        return request;
    }
    return {w, document: w.document, errors, requests, app, exported, d: exported.vue.data, m: exported.vue.methods, respond};
}

test('course and subject cards open the real lesson player without a dropdown', async t => {
    const h = mount(t);
    assert.equal(h.requests[0].name, 'LearnerOverview');
    await h.respond('LearnerOverview', {courses});
    assert.equal(h.document.querySelectorAll('select').length, 0);
    assert.equal(h.document.querySelectorAll('.lc-learning-card').length, 1);
    assert.match(h.document.querySelector('.lc-learning-card').textContent, /Mathematics/);
    h.document.querySelector('.lc-learning-card').click();
    const request = h.requests.find(request => request.name === 'LearningCourse');
    assert.equal(request.payload.course_id, 4);
    assert.equal(request.payload.learner_only, true);
    assert.equal(request.payload.student_id, undefined);
    await h.respond('LearningCourse', {course: courses[0], student: {id: 7}, lessons});
    assert.equal(h.document.querySelectorAll('.lc-learning-card').length, 0);
    assert.equal(h.document.querySelectorAll('.lm-subject-choice').length, 2);
    assert.match(h.document.querySelector('.lm-subject-choice').textContent, /Numbers/);
    assert.match(h.document.querySelector('.lm-subject-choice').textContent, /1 of 1 lessons completed/);
    assert.equal(h.document.querySelectorAll('select').length, 0);
    h.document.querySelector('.lm-subject-choice').click();
    await settle();
    assert.equal(h.document.querySelectorAll('.lm-lesson-link').length, 1);
    h.document.querySelector('.lm-lesson-link').click();
    await settle();
    assert.match(h.document.querySelector('.lm-content').textContent, /Fractions/);
    assert.match(h.document.querySelector('.lm-content').textContent, /Lesson material/);
    assert.match(h.w.location.hash, /learners-circle\/learn\?course_id=4&subject_id=5/);
    assert.deepEqual(h.errors, []);
});

test('back navigation returns from lessons to subject cards and then enrolled course cards', async t => {
    const h = mount(t, '?course_id=4&subject_id=5');
    await h.respond('LearnerOverview', {courses});
    await h.respond('LearningCourse', {course: courses[0], student: {id: 7}, lessons});
    assert.equal(h.d.subjectId, '5');
    h.document.querySelector('.lm-sidebar-title button').click();
    await settle();
    assert.equal(h.document.querySelectorAll('.lm-subject-choice').length, 2);
    assert.equal(h.w.location.hash, '#/app/learners-circle/learn?course_id=4');
    h.document.querySelector('.lm-card-head .lc-button').click();
    await settle();
    assert.equal(h.document.querySelectorAll('.lc-learning-card').length, 1);
    assert.equal(h.document.querySelectorAll('.lm-subject-choice').length, 0);
    assert.equal(h.w.location.hash, '#/app/learners-circle/learn');
    assert.deepEqual(h.errors, []);
});

test('an unenrolled course in the URL is rejected before loading its subjects', async t => {
    const h = mount(t, '?course_id=99');
    await h.respond('LearnerOverview', {courses});
    assert.equal(h.requests.some(request => request.name === 'LearningCourse'), false);
    assert.match(h.document.body.textContent, /not part of your enrolled learning/);
    assert.equal(h.document.querySelectorAll('.lc-learning-card').length, 1);
});

test('unenrolled subject URLs cannot select a subject missing from accessible lessons', async t => {
    const h = mount(t, '?course_id=4&subject_id=99');
    await h.respond('LearnerOverview', {courses});
    await h.respond('LearningCourse', {course: courses[0], student: {id: 7}, lessons: [lessons[0]]});
    assert.equal(h.d.subjectId, '');
    assert.equal(h.document.querySelectorAll('.lm-subject-choice').length, 1);
    assert.equal(h.document.querySelectorAll('.lm-lesson-link').length, 0);
    assert.match(h.document.body.textContent, /not part of your enrolled learning/);
});

test('learners with no enrolments see help instead of courses, subjects or catalog options', async t => {
    const h = mount(t);
    await h.respond('LearnerOverview', {courses: []});
    assert.match(h.document.body.textContent, /Your learning starts with an enrolment/);
    assert.equal(h.document.querySelectorAll('.lc-learning-card,.lm-subject-choice,select').length, 0);
    assert.equal(h.requests.some(request => request.name === 'StudentCourses'), false);
});

test('course errors allow retry and a response after leaving the view cannot replace new state', async t => {
    const h = mount(t);
    await h.respond('LearnerOverview', {courses});
    h.m.chooseCourse(courses[0]);
    await h.respond('LearningCourse', 'Please retry', false);
    assert.equal(h.d.loading, false);
    assert.match(h.document.body.textContent, /Course could not be opened/);
    h.m.chooseCourse(courses[0]);
    h.exported.vue.beforeDestroy();
    await h.respond('LearningCourse', {course: courses[0], lessons});
    assert.equal(h.d.course, null);
});
