# Lesson Manager components

These files are the editable browser source for Lesson Manager. They are loaded directly by WEBDOCK; there is no frontend build step for these components.

## Where to make changes

| Folder | Purpose |
| --- | --- |
| dashboard | Overview statistics and sample data action |
| studio | Lessons, materials, videos, and assignment links |
| quiz-studio | Quizzes, questions, generation, and previews |
| learn | Learner navigation, lesson access, completion, quizzes, and submissions |
| submissions | Teacher reviews of assignments and quiz attempts |
| reports | Progress reports and manual overrides |
| settings | Video provider settings and account connections |
| lesson-style | Shared appearance and responsive layouts |

Each page has three files:

- **partial.html**: visible text, fields, buttons, and Vue bindings.
- **script.js**: reactive state, event handlers, and service calls.
- **component.json**: component metadata and the resources WEBDOCK loads.

Shared CSS lives in **lesson-style/lesson-manager.css**. Backend endpoints live outside this folder in **../services/api/service.php**. App routing and registration are configured in **../app.json**.

## Reading a script

The registration callback owns the component state. The `data` object supplies values to the template, while `exports.vue.methods` exposes the functions used by `v-on` and template expressions. `exports.vue.onReady` points to `init`, which connects the API and router.

Functions are separated with blank lines, and comments identify the main workflows. Keep method names in sync with the template when renaming them. Keep API payload field names in sync with the backend.

## Example: change the studio subject picker

In **studio/script.js**, `subjectsForCourse()` filters `data.subjects` by `data.courseId`. It converts both IDs to strings because IDs can arrive as numbers or strings. `onCourseChange()` selects the first matching subject, then `loadLessons()` fetches that subject's lessons.

In **studio/partial.html**, search for `subjectsForCourse()` to find the subject dropdown. Change the option text there; change filtering behavior in the JavaScript function. Default values for a new lesson are in `newLesson()`.

## Formatting and checks

The local **.prettierrc.json** defines four-space indentation, a 100-column target, and the existing JavaScript quote style. A Prettier-enabled editor can use it when saving these files. Keep the checked-in source expanded so it remains easy to edit.

After changing JavaScript, run `node --check path/to/script.js`. After changing a template or CSS, open the affected page and check both desktop and mobile layouts. When changing a workflow, check its save action and any related learner view.

## Unified lesson studio (2.9.0)

Studio shows materials, videos, assignments, and quizzes together under the selected lesson. Each section has Add, Edit, Delete, and recovery controls; the four add actions are also available above the lists. Lesson settings expand separately, without hiding the content workspace.

All content editors use a fixed, scrollable modal with a locked background, keyboard focus containment, focus return, and explicit Save/Cancel controls. Clicking the backdrop does not close an editor. Failed saves keep entered values and show errors inside the form. Uploads and saves finish before the editor can close.

The quiz controller exposes `createEmbeddedEditor({api, lessonId, quiz, onChanged})` for isolated embedded use. Studio mounts the existing `[data-quiz-editor]` template inside its dialog, preserving manual questions, saved-agent generation, and previews. Standalone Quiz Studio remains available. Saving quiz settings preserves an unsaved question draft.

Assignments are filtered to the selected subject. The assignment modal edits both the underlying assignment details and the lesson submission rules. Shared-assignment changes are explained in the form; the service checks teaching scope, locks identity and creator fields, and keeps existing link-only callers compatible.

Run `tests/studio_assignment_test.php` for isolated assignment service checks. `tests/studio_ui_test.html` exercises all four modal workflows with mock Webdock services and no live data writes. Query flags `modal`, `quiz`, `dark`, `custom`, and `standalone` support layout and regression review.

## Shared screen standards (2.10.0)

Overview, standalone Quiz Studio, My Learning, Reviews, Reports, and Settings now share the CMS theme, navigation treatment, keyboard focus, form controls, status labels, and responsive card styles. The shared style component loads `lesson-manager.css` followed by `lesson-ui.css`; route scripts also load these styles when opened through another app. Lesson Studio keeps its focused authoring layout and locked editors.

Reports and review tables become labeled record cards on small screens. Filters have explicit reset and loading states; older requests cannot replace newer report selections. Reviews focus the selected marking panel, validate mark limits, prevent duplicate saves, and keep feedback and inline errors after failed requests. Provider operations are serialized per account, show feedback within the account card, preserve unsaved values when testing saved credentials, and warn before discarding edits.

`tests/screens_ui_test.html` checks all six screens with mock services; `theme=dark`, `theme=custom`, `native`, and `preview={component-name}` support browser review. Existing learner tests cover section navigation, drafts, quiz attempts, and resume behaviour. No production learner records, credentials, or OAuth connections are needed for these checks.

## Quiz agent mapping (2.10.1)

Choose the quiz-generation agent once in **Settings → AI quiz generation**, then click **Save quiz agent**. Quiz Studio and its Lesson Studio popup have no agent selector. Both use the saved mapping; manual question editing remains available when AI generation is disabled.

`GetQuizSettings` returns the saved mapping and an agent code/name catalog. `SaveQuizSettings` validates the selected code and atomically saves it under `{TENANT_RESOURCE_LOCATION}/data/lesson-manager/quiz-settings.json`. An empty code disables AI generation. These settings use the same teacher access as the existing Settings page and do not depend on video-provider encryption setup.

`QuizConfiguration` exposes availability to the quiz editor. `GenerateQuiz` reads and validates the mapping on the server and ignores any client-supplied `agent_code`. Missing or deleted agents require a new mapping; the service never selects a fallback agent automatically. The existing saved-agent workflow remains responsible for generation. Run `tests/quiz_agent_settings_test.php` to verify persistence, permission checks, and server-owned selection with an isolated catalog and mocked generation.

## Question editor popup (2.10.2)

Quiz Studio keeps its question list on the page. **Add question**, each row's **Edit** action, and clicking a question open `question-form.html` as a locked, themed dialog. **Add quiz** is available in the quiz picker and list header. Save the quiz settings first to enable question creation.

The popup mounts under the document body so it can appear above the existing Lesson Studio quiz dialog. It contains focus, locks background interaction and scrolling, preserves failed edits, confirms unsaved cancellation, and restores focus on close. Successful saves refresh the question list. The embedded controller's `beforeDestroy` hook closes any child popup when its parent is destroyed. Dialog styles live in `question-editor.css` and are declared by the Quiz Studio descriptor.
