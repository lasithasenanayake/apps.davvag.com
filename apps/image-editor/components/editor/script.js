WEBDOCK.component().register(function (exports) {
    var api, runtime, routes, adapter, autosaveTimer, changeVersion = 0, saveQueued = false;
    var data = { propertiesOpen: false, svgOpen: false, svgConfigLoading: false, svgConfigured: false, svgMode: 'text', svgModes: { text: { configured: false }, image: { configured: false } }, svgConfigurationLoaded: false, svgVectorizing: false, svgResultMode: '', svgResultPrompt: '', svgPublishing: false, svgPublishNotice: '', svgReferenceRequired: false, svgModel: '', svgOutputLimit: 0, svgAdministrator: false, svgPrompt: '', svgWidth: '', svgHeight: '', svgReference: '', svgReferenceName: '', svgReferenceLoading: false, svgSource: '', svgPreview: '', svgError: '', svgGenerating: false, svgInserting: false, project: {}, revisionId: null, ready: false, dirty: false, saving: false, saveState: 'Loading', error: '', selection: null, fonts: [], assets: [], uploading: false, zoom: 1, background: '#ffffff', transparentBackground: false, pages: [], currentPage: 0, maxPages: 30, revisionOpen: false, revisionLoading: false, revisions: [], revisionLabel: '', restoringRevisionId: null, exportOpen: false, exporting: false, exportForm: { format: 'png', scale: 1, quality: 0.92 } };

    exports.vue = {
        data: data,
        methods: { setSvgMode: setSvgMode, openSvg: openSvg, closeSvg: closeSvg, svgDialogKeydown: svgDialogKeydown, chooseSvgReference: chooseSvgReference, clearSvgReference: clearSvgReference, generateSvg: generateSvg, downloadSvg: downloadSvg, publishGeneratedSvg: publishGeneratedSvg, insertSvg: insertSvg, goBack: goBack, goFonts: goFonts, rename: rename, save: save, addText: addText, addShape: addShape, uploadImage: uploadImage, importLibrary: importLibrary, publishLibrary: publishLibrary, updateSelection: updateSelection, applyFont: applyFont, deleteSelected: deleteSelected, duplicateSelected: duplicateSelected, toggleLock: toggleLock, toggleHidden: toggleHidden, layer: function (d) { adapter.layer(d); }, align: function (a) { adapter.align(a); }, fitImage: function (mode) { adapter.fitSelectedImage(mode); }, flipImage: flipImage, undo: undo, redo: redo, changeBackground: changeBackground, toggleTransparentBackground: toggleTransparentBackground, switchPage: switchPage, addPage: addPage, deletePage: deletePage, movePage: movePage, openRevisionHistory: openRevisionHistory, saveNamedRevision: saveNamedRevision, restoreRevision: restoreRevision, applyZoom: applyZoom, changeZoom: changeZoom, actualSize: function () { data.zoom = 1; applyZoom(); }, fitZoom: fitZoom, openExport: function () { data.exportOpen = true; }, exportDesign: exportDesign, handleKeydown: handleKeydown },
        onReady: init
    };

    function init() {
        ensureStyles();

        api = exports.getComponent('api'); runtime = exports.getComponent('editor-runtime'); routes = exports.getShellComponent('soss-routes');
        if (!runtime || typeof runtime.create !== 'function') runtime = window.DAVVAGImageEditorRuntime;
        if (!runtime || typeof runtime.create !== 'function') { data.error = 'The canvas runtime could not be initialized.'; data.saveState = 'Load failed'; return; }
        var id = projectId(); if (!id) { data.error = 'A project ID is required.'; return; }
        Promise.all([request(api.services.GetProject({ projectId: id })), request(api.services.ListFonts({ pageSize: 200 })), request(api.services.Capabilities())]).then(function (responses) {
            var payload = unwrap(responses[0]); data.project = payload.project; data.revisionId = payload.revisionId || null; data.fonts = unwrap(responses[1]).items || [];
            var capabilities = unwrap(responses[2]) || {}; data.maxPages = capabilities.limits && capabilities.limits.maxPages || 30;
            return waitForCanvas(60).then(function () {
                adapter = runtime.create('ie-design-canvas', { width: data.project.width_px, height: data.project.height_px, onChange: markDirty, onSelection: function (selection) { data.selection = selection; }, onPage: syncPageState });
                return loadDocumentFonts(payload.document).then(function () { return adapter.load(payload.document); });
            });
        }).then(function () {
            data.ready = true; data.saveState = 'Saved'; bindUnload(); sizeEditor();
            window.requestAnimationFrame(function () { window.requestAnimationFrame(function () { fitZoom(); if (adapter && adapter.refreshLayout) adapter.refreshLayout(); }); });
        }).catch(fail);
    }
    function ensureStyles() {
        if (document.getElementById('image-editor-common-css')) return;
        var link = document.createElement('link'); link.id = 'image-editor-common-css'; link.rel = 'stylesheet';
        link.href = 'components/image-editor/image-editor-style/file/image-editor.css?v=0.4.3'; document.head.appendChild(link);
    }
    function sizeEditor() {
        var canvas = document.getElementById('ie-design-canvas'), root = canvas && canvas.closest('.ie-editor');
        if (!root) return;
        function resize() {
            if (!root.isConnected) { window.removeEventListener('resize', resize); if (observer) observer.disconnect(); return; }
            root.style.setProperty('--ie-editor-height', Math.max(380, window.innerHeight - Math.max(0, root.getBoundingClientRect().top) - 12) + 'px');
            if (adapter && adapter.refreshLayout) adapter.refreshLayout();
        }
        var observer = typeof ResizeObserver === 'function' ? new ResizeObserver(function () { resize(); }) : null;
        if (observer) observer.observe(root.parentElement);
        window.addEventListener('resize', resize); resize(); window.requestAnimationFrame(fitZoom);
    }
    function syncSvgMode() {
        var mode = data.svgModes[data.svgMode] || {};
        data.svgConfigured = !!mode.configured; data.svgReferenceRequired = data.svgMode === 'image'; data.svgVectorizing = !!mode.vectorizing; data.svgModel = mode.model || ''; data.svgOutputLimit = Number(mode.maxOutputTokens) || 0;
    }
    function setSvgMode(mode) {
        if (data.svgGenerating || data.svgConfigLoading || ['text','image'].indexOf(mode) < 0) return;
        data.svgMode = mode; data.svgError = ''; syncSvgMode();
    }
    function openSvg() {
        data.svgOpen = true; data.svgError = ''; data.svgConfigLoading = true; data.svgConfigured = false;
        request(api.services.SvgConfiguration()).then(function (response) {
            var config = unwrap(response); data.svgAdministrator = !!config.administrator;
            data.svgModes = config.modes || { text: { configured: !!config.configured && !config.referenceRequired, model: config.model || '' }, image: { configured: !!config.configured && !!config.referenceRequired, model: config.model || '', vectorizing: !!config.referenceRequired } };
            if (!data.svgConfigurationLoaded) data.svgMode = config.defaultMode || (config.referenceRequired ? 'image' : 'text');
            data.svgConfigurationLoaded = true; syncSvgMode();
        }).catch(function (error) { data.svgError = error.message || 'Generator settings could not be loaded.'; }).finally(function () {
            data.svgConfigLoading = false;
            window.setTimeout(function () { var prompt = document.getElementById(data.svgMode === 'image' ? 'ie-svg-reference' : 'ie-svg-prompt'); if (prompt) prompt.focus(); }, 0);
        });
    }
    function closeSvg() { data.svgOpen = false; window.setTimeout(function () { var tool = document.getElementById('ie-svg-tool'); if (tool) tool.focus(); }, 0); }
    function svgDialogKeydown(event) {
        if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); closeSvg(); return; }
        if (event.key !== 'Tab') return;
        var nodes = event.currentTarget.querySelectorAll('button:not([disabled]), textarea, input:not([disabled]), a[href]');
        var first = nodes[0], last = nodes[nodes.length - 1];
        if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
        else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    }
    function clearSvgReference() { data.svgReference = ''; data.svgReferenceName = ''; var input = document.getElementById('ie-svg-reference'); if (input) input.value = ''; }
    function chooseSvgReference(event) {
        var file = event.target.files && event.target.files[0]; if (!file) return;
        data.svgError = '';
        if (file.size > 5242880 || ['image/png','image/jpeg','image/webp'].indexOf(file.type) < 0) { data.svgError = 'Choose a PNG, JPEG or WebP image up to 5 MB.'; return; }
        data.svgReferenceLoading = true;
        var reader = new FileReader();
        reader.onload = function () { data.svgReference = String(reader.result); data.svgReferenceName = file.name; data.svgReferenceLoading = false; };
        reader.onerror = function () { data.svgError = 'The reference image could not be read.'; data.svgReferenceLoading = false; };
        reader.readAsDataURL(file);
    }
    function generateSvg() {
        if (data.svgPublishing || data.svgGenerating || data.svgReferenceLoading || data.svgConfigLoading || !data.svgConfigured || (data.svgMode === 'image' ? !data.svgReference : !data.svgPrompt.trim())) return;
        data.svgGenerating = true; data.svgError = ''; var mode = data.svgMode; var brief = mode === 'image' && data.svgVectorizing ? '' : data.svgPrompt;
        var payload = { projectId: data.project.id, mode: mode, prompt: data.svgPrompt, reference: mode === 'image' ? data.svgReference : '' };
        if (data.svgWidth !== '') payload.outputWidth = data.svgWidth;
        if (data.svgHeight !== '') payload.outputHeight = data.svgHeight;
        request(api.services.GenerateSvg(payload)).then(function (response) {
            var result = unwrap(response);
            if (!result || !result.svg) throw new Error('The agent returned no SVG.');
            if (data.svgPreview) URL.revokeObjectURL(data.svgPreview);
            data.svgSource = result.svg; data.svgResultMode = mode; data.svgResultPrompt = brief; data.svgPublishNotice = ''; data.svgPreview = URL.createObjectURL(new Blob([result.svg], { type: 'image/svg+xml' }));
        }).catch(function (error) { data.svgError = error.message || 'SVG generation failed. Please try again.'; }).finally(function () { data.svgGenerating = false; });
    }
    function downloadSvg() {
        var url = URL.createObjectURL(new Blob([data.svgSource], { type: 'image/svg+xml' })), link = document.createElement('a');
        link.href = url; link.download = 'generated-artwork.svg'; document.body.appendChild(link); link.click(); link.remove();
        window.setTimeout(function () { URL.revokeObjectURL(url); }, 5000);
    }
    function publishGeneratedSvg() {
        if (!data.svgSource || data.svgGenerating || data.svgPublishing) return;
        data.svgPublishing = true; data.svgError = ''; data.svgPublishNotice = '';
        var source = data.svgSource;
        var title = Array.from(String(data.project.title || 'Generated artwork') + ' - SVG').slice(0, 160).join('');
        var description = Array.from(data.svgResultPrompt || (data.svgResultMode === 'image' ? 'Vector artwork generated from a reference image.' : 'AI-generated vector artwork.')).slice(0, 3000).join('');
        return new Promise(function (resolve, reject) {
            exports.getAppComponent('asset-library', 'asset-picker', function (picker) {
                if (!picker || picker.error || typeof picker.publish !== 'function') { reject(new Error(picker && picker.message || 'Asset Library is unavailable. Please try again.')); return; }
                resolve(picker);
            });
        }).then(function (picker) {
            var name = String(data.project.title || 'generated-artwork').replace(/[^a-z0-9_-]+/gi, '-').replace(/^-|-$/g, '') || 'generated-artwork';
            var file = new File([source], name.slice(0, 120) + '.svg', { type: 'image/svg+xml' });
            return picker.publish(file, { assetTitle: title, description: description }, function () {
                data.svgPublishNotice = data.svgSource === source ? 'Published to Asset Library.' : 'The previous generated SVG was published to Asset Library.';
            });
        }).catch(function (error) {
            data.svgError = error.message || 'The publishing form could not be opened. Your generated SVG is still available.';
        }).finally(function () { data.svgPublishing = false; });
    }
    function insertSvg() {
        if (!data.svgPreview || data.uploading || data.svgInserting) return;
        data.svgInserting = true; data.svgError = '';
        var image = new Image();
        image.onload = function () {
            var canvas = document.createElement('canvas'); canvas.width = image.naturalWidth; canvas.height = image.naturalHeight;
            try {
                canvas.getContext('2d').drawImage(image, 0, 0);
                canvas.toBlob(function (blob) {
                    data.svgInserting = false;
                    if (!blob) { data.svgError = 'The SVG could not be rendered.'; return; }
                    uploadImageFile(new File([blob], 'generated-artwork.png', { type: 'image/png' }), false, closeSvg);
                }, 'image/png');
            } catch (error) { data.svgInserting = false; data.svgError = 'The SVG could not be added: ' + error.message; }
        };
        image.onerror = function () { data.svgInserting = false; data.svgError = 'The SVG could not be rendered. You can download the original SVG.'; };
        image.src = data.svgPreview;
    }
    function waitForCanvas(attempts) {
        return new Promise(function (resolve, reject) {
            function check() {
                var canvas = document.getElementById('ie-design-canvas');
                if (canvas && canvas.isConnected) { resolve(canvas); return; }
                attempts -= 1;
                if (attempts < 1) { reject(new Error('The canvas element was not rendered.')); return; }
                window.requestAnimationFrame(check);
            }
            check();
        });
    }
    function unwrap(response) { return response && response.result !== undefined ? response.result : response; }
    function request(call) {
        return new Promise(function (resolve, reject) {
            function failed(error) {
                if (error instanceof Error) { reject(error); return; }
                var detail = error && (error.responseJSON || error);
                if (error && error.responseText && !error.responseJSON) { try { detail = JSON.parse(error.responseText); } catch (ignored) {} }
                if (detail && detail.result !== undefined) detail = detail.result;
                var message = typeof detail === 'string' ? detail : detail && (detail.message || detail.error);
                reject(new Error(typeof message === 'string' && message ? message : 'The request could not be completed.'));
            }
            try {
                call.then(function (response) { if (response && response.success === false) failed(response); else resolve(response); }, failed);
                if (typeof call.error === 'function') call.error(failed);
            } catch (error) { failed(error); }
        });
    }
    function projectId() { var match = String(window.location.hash).match(/[?&]id=(\d+)/); return match ? Number(match[1]) : 0; }
    function uuid() { return window.crypto && crypto.randomUUID ? crypto.randomUUID() : String(Date.now()) + '-' + Math.random().toString(16).slice(2); }
    function navigate(path) { if (routes && routes.appNavigate) routes.appNavigate(path); else window.location.hash = '#/app/image-editor/' + path.replace(/^\.\.\//, ''); }
    function goBack() { if (data.dirty && !window.confirm('Leave with unsaved changes?')) return; window.location.hash='#/app/image-editor/designs'; }
    function goFonts() { if (data.dirty && !window.confirm('Leave with unsaved changes?')) return; navigate('../fonts'); }
    function fail(error) { data.error = error && error.message ? error.message : 'The request could not be completed.'; data.saveState = data.dirty ? 'Save failed' : data.saveState; }
    function markDirty() { if (!data.ready) return; changeVersion += 1; data.dirty = true; data.saveState = 'Unsaved'; if (data.saving) saveQueued = true; window.clearTimeout(autosaveTimer); autosaveTimer = window.setTimeout(function () { save('autosave'); }, 1800); }
    function rename() { if (!data.project.title || data.saving) return; request(api.services.RenameProject({ projectId: data.project.id, title: data.project.title })).catch(fail); }
    function save(type, label, force) {
        if (!adapter || !data.dirty && !force) return Promise.resolve(null);
        if (data.saving) { saveQueued = true; return; }
        data.saving = true; data.saveState = 'Saving'; data.error = '';
        var savedVersion = changeVersion; saveQueued = false;
        var documentData = adapter.serialize(); documentData.projectId = data.project.id; documentData.baseRevisionId = data.revisionId; documentData.clientSaveKey = uuid();
        return request(api.services.SaveRevision({ projectId: data.project.id, revisionType: type || 'manual', label: label || '', document: documentData })).then(function (response) {
            var saved = unwrap(response); data.revisionId = saved.revisionId;
            data.dirty = changeVersion !== savedVersion; data.saveState = data.dirty ? 'Unsaved' : 'Saved';
            return saved;
        }).catch(function (error) {
            var message = error && error.message || '';
            data.saveState = message.indexOf('another editor') >= 0 ? 'Conflict' : 'Save failed'; fail(error);
            return null;
        }).finally(function () {
            data.saving = false;
            if (saveQueued) { window.clearTimeout(autosaveTimer); autosaveTimer = window.setTimeout(function () { save('autosave'); }, 250); }
        });
    }
    function syncPageState(state) {
        data.pages = state.pages || [];
        data.currentPage = Number(state.index) || 0;
        var background = state.background || '#ffffff';
        data.transparentBackground = background === 'transparent' || /^#[0-9a-f]{6}00$/i.test(background);
        data.background = /^#[0-9a-f]{6}/i.test(background) ? background.slice(0, 7) : '#ffffff';
        data.selection = null;
    }
    function switchPage(index) {
        if (!adapter || !data.ready) return;
        adapter.switchPage(index).then(function (changed) { if (changed) window.requestAnimationFrame(fitZoom); }).catch(fail);
    }
    function addPage(duplicate) {
        if (!adapter || data.pages.length >= data.maxPages) { data.error = 'A design can contain up to ' + data.maxPages + ' pages.'; return; }
        adapter.addPage(!!duplicate).then(function () { window.requestAnimationFrame(fitZoom); }).catch(fail);
    }
    function deletePage() {
        if (!adapter || data.pages.length <= 1) return;
        if (!window.confirm('Delete this page? You can undo this action during the current session.')) return;
        adapter.deletePage().then(function () { window.requestAnimationFrame(fitZoom); }).catch(fail);
    }
    function movePage(direction) { if (adapter) adapter.movePage(direction); }
    function openRevisionHistory() {
        data.revisionOpen = true; data.revisionLoading = true; data.error = '';
        request(api.services.ListProjectRevisions({ projectId: data.project.id, page: 0, pageSize: 100 })).then(function (response) {
            data.revisions = unwrap(response).items || [];
        }).catch(fail).finally(function () { data.revisionLoading = false; });
    }
    function saveNamedRevision() {
        var label = String(data.revisionLabel || '').trim();
        if (!label) { data.error = 'Enter a name for this version.'; return; }
        save('manual', label, true).then(function (saved) {
            if (!saved) return; data.revisionLabel = ''; openRevisionHistory();
        });
    }
    function restoreRevision(revision) {
        if (!revision || data.restoringRevisionId || data.saving) return;
        if (data.dirty && !window.confirm('Restore this version and replace your unsaved changes?')) return;
        if (!data.dirty && !window.confirm('Restore “' + (revision.label || 'this version') + '” as the current design?')) return;
        data.restoringRevisionId = revision.id; data.error = '';
        request(api.services.RestoreRevision({ projectId: data.project.id, revisionId: revision.id })).then(function (response) {
            var restored = unwrap(response); data.revisionId = restored.revisionId;
            return request(api.services.GetProject({ projectId: data.project.id }));
        }).then(function (response) {
            var payload = unwrap(response); data.revisionId = payload.revisionId;
            return loadDocumentFonts(payload.document).then(function () { return adapter.load(payload.document); });
        }).then(function () {
            changeVersion += 1; data.dirty = false; data.saveState = 'Saved'; data.revisionOpen = false; window.requestAnimationFrame(fitZoom);
        }).catch(fail).finally(function () { data.restoringRevisionId = null; });
    }
    function addText() { if (adapter && data.ready) adapter.addText({ x: 100, y: 100 }); }
    function addShape(type) { if (adapter && data.ready) adapter.addShape(type, { x: 120, y: 120 }); }
    function updateSelection(key, value) { if (!adapter) return; var changes = {}; changes[key] = value; adapter.updateSelected(changes); }
    function applyFont() {
        var font = data.fonts.find(function (item) { return Number(item.id) === Number(data.selection.fontId); });
        if (!font) { adapter.updateSelected({ fontId: null, fontFamily: 'Arial' }); return; }
        runtime.loadFont(font).then(function (family) { adapter.updateSelected({ fontId: font.id, fontFamily: family, fontWeight: font.font_weight, fontStyle: font.font_style }); }).catch(function () { data.error = 'The selected font could not be loaded.'; });
    }
    function deleteSelected() { adapter.deleteSelected(); data.selection = null; }
    function duplicateSelected() { adapter.duplicateSelected(); }
    function toggleLock() { adapter.updateSelected({ locked: !data.selection.locked }); }
    function toggleHidden() { adapter.updateSelected({ hidden: !data.selection.hidden }); data.selection = null; }
    function flipImage(axis) { var changes = {}; changes[axis] = !data.selection[axis]; adapter.updateSelected(changes); }
    function undo() { adapter.undo().then(function (changed) { if (changed) markDirty(); }); }
    function redo() { adapter.redo().then(function (changed) { if (changed) markDirty(); }); }
    function changeBackground() { if (adapter && data.ready) adapter.setBackground(data.background + (data.transparentBackground ? '00' : '')); }
    function toggleTransparentBackground() { changeBackground(); }
    function applyZoom() { if (adapter) adapter.setZoom(data.zoom); }
    function changeZoom(delta) { data.zoom = Math.max(0.1, Math.min(2, data.zoom + delta)); applyZoom(); }
    function fitZoom() {
        var canvas = document.getElementById('ie-design-canvas');
        var host = canvas && canvas.closest('.ie-stage-scroll');
        if (!host || !data.project.width_px || !data.project.height_px) return;
        var style = window.getComputedStyle(host);
        var availableWidth = host.clientWidth - parseFloat(style.paddingLeft || 0) - parseFloat(style.paddingRight || 0) - 16;
        var availableHeight = host.clientHeight - parseFloat(style.paddingTop || 0) - parseFloat(style.paddingBottom || 0) - 16;
        data.zoom = Math.max(0.1, Math.min(2, Math.min(availableWidth / data.project.width_px, availableHeight / data.project.height_px)));
        applyZoom();
    }
    function uploadImage(event, replace) {
        var file = event.target.files && event.target.files[0]; event.target.value = ''; uploadImageFile(file, replace);
    }
    function uploadImageFile(file, replace, onAdded) {
        if (!file || data.uploading) return;
        data.uploading = true; data.error = ''; file.uploadName = uuid() + '.' + String(file.name.split('.').pop() || 'png').toLowerCase();
        exports.getAppComponent('davvag-tools', 'davvag-file-uploader', function (uploader) {
            uploader.initialize(); uploader.upload_uncompressed([file], 'image_editor_asset', null, function () {
                var reference = 'components/dock/soss-uploader/service/get/image_editor_asset/' + file.uploadName;
                request(api.services.RegisterAsset({ projectId: data.project.id, mediaReference: reference, originalName: file.name })).then(function (response) { var asset = unwrap(response).asset; return replace ? adapter.replaceSelectedImage(asset) : adapter.addImage(asset, {}); }).then(function () { if (onAdded) onAdded(); }).catch(function (error) { if (data.svgOpen) data.svgError = error.message || 'The image could not be added.'; fail(error); }).finally(function () { data.uploading = false; if (uploader.close) uploader.close(); });
            });
        });
    }
    function loadDocumentFonts(documentData) {
        var ids = {}, jobs = [];
        (documentData.pages || []).forEach(function (page) {
            (page.elements || []).forEach(function (element) { var id = element.properties && element.properties.fontId; if (id) ids[id] = true; });
        });
        Object.keys(ids).forEach(function (id) { var font = data.fonts.find(function (item) { return Number(item.id) === Number(id); }); if (font) jobs.push(runtime.loadFont(font)); });
        return Promise.all(jobs);
    }
    function libraryPicker(callback) {
        exports.getAppComponent('asset-library', 'asset-picker', function (picker) {
            if (!picker || picker.error || typeof picker.open !== 'function') { fail(new Error('Asset Library is unavailable.')); return; }
            callback(picker);
        });
    }
    function importLibrary() {
        libraryPicker(function (picker) {
            picker.open({ title: 'Import an asset into your design' }, function (asset) {
                fetch(asset.downloadUrl, { credentials: 'same-origin' }).then(function (response) {
                    if (!response.ok) throw new Error('The library asset could not be downloaded.');
                    return response.blob();
                }).then(function (blob) {
                    if (asset.mimeType !== 'image/svg+xml') return blob;
                    // The editor's document format stores raster image layers. The library keeps the original SVG.
                    return new Promise(function (resolve, reject) {
                        var image = new Image(), url = URL.createObjectURL(blob);
                        image.onload = function () {
                            var canvas = document.createElement('canvas'); canvas.width = image.naturalWidth; canvas.height = image.naturalHeight;
                            try { canvas.getContext('2d').drawImage(image, 0, 0); canvas.toBlob(function (result) { URL.revokeObjectURL(url); if (result) resolve(result); else reject(new Error('SVG import could not be rendered.')); }, 'image/png'); }
                            catch (error) { URL.revokeObjectURL(url); reject(error); }
                        };
                        image.onerror = function () { URL.revokeObjectURL(url); reject(new Error('The SVG asset could not be rendered.')); };
                        image.src = url;
                    });
                }).then(function (blob) {
                    var extension = asset.mimeType === 'image/svg+xml' ? 'png' : asset.format.toLowerCase();
                    var file = new File([blob], asset.title.replace(/[^a-z0-9_-]+/gi, '-') + '.' + extension, { type: blob.type });
                    uploadImageFile(file, false);
                }).catch(fail);
            }).catch(fail);
        });
    }
    function designFile() {
        return loadDocumentFonts(adapter.serialize()).then(function () {
            if (data.exportForm.format === 'svg') return adapter.exportSVG().then(function (source) { return new Blob([source], { type: 'image/svg+xml' }); });
            return adapter.exportDataUrl(data.exportForm.format, data.exportForm.scale, data.exportForm.quality).then(function (url) { return fetch(url).then(function (response) { return response.blob(); }); });
        }).then(function (blob) {
            var suffix = data.pages.length > 1 ? '-page-' + (data.currentPage + 1) : '';
            var name = String(data.project.title || 'design').replace(/[^a-z0-9_-]+/gi, '-').replace(/^-|-$/g, '') + suffix;
            return new File([blob], name + '.' + (data.exportForm.format === 'jpeg' ? 'jpg' : data.exportForm.format), { type: blob.type });
        });
    }
    function publishLibrary() {
        if (data.exporting) return; data.exporting = true; data.error = '';
        designFile().then(function (file) {
            libraryPicker(function (picker) {
                picker.publish(file, { assetTitle: data.project.title || 'Untitled design', description: data.project.description || '' }, function () { data.exportOpen = false; }).catch(fail);
            });
        }).catch(fail).finally(function () { data.exporting = false; });
    }
    function openExport() { data.exportOpen = true; }
    function exportDesign() {
        if (data.exporting) return; data.exporting = true; data.error = '';
        designFile().then(function (file) {
            var url = URL.createObjectURL(file), link = document.createElement('a'); link.href = url; link.download = file.name; document.body.appendChild(link); link.click(); link.remove(); data.exportOpen = false;
            window.setTimeout(function () { URL.revokeObjectURL(url); }, 5000);
        }).catch(function (error) { data.error = 'Export failed: ' + (error.message || 'required assets or fonts did not load.'); }).finally(function () { data.exporting = false; });
    }
    function handleKeydown(event) {
        if (event.target.closest && event.target.closest('.ie-modal')) return;
        if (event.key === 'Escape') { data.propertiesOpen = false; return; }
        var tag = event.target && event.target.tagName && event.target.tagName.toLowerCase(); if (tag === 'input' || tag === 'textarea' || tag === 'select' || event.target.isContentEditable) return;
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') { event.preventDefault(); save('manual'); }
        else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'd') { event.preventDefault(); duplicateSelected(); }
        else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'z') { event.preventDefault(); event.shiftKey ? redo() : undo(); }
        else if (event.key === 'Delete' || event.key === 'Backspace') { event.preventDefault(); deleteSelected(); }
    }
    function bindUnload() { window.addEventListener('beforeunload', function (event) { if (data.dirty) { event.preventDefault(); event.returnValue = ''; } }); }
});
