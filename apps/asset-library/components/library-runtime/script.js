(function () {
    'use strict';
    var runtime = window.DavvagAssetLibrary = window.DavvagAssetLibrary || {};
    function url(path) { return new URL(path, document.baseURI).href; }
    function message(payload) {
        if (!payload) return 'The request could not be completed.';
        if (typeof payload === 'string') return payload;
        return payload.message || payload.error || message(payload.result);
    }
    function api(method, body, token, verb) {
        var headers = {}, options = { method: verb || 'POST', credentials: 'same-origin', headers: headers };
        if (token) headers['X-Davvag-CSRF'] = token;
        if (body instanceof FormData) options.body = body;
        else if (options.method !== 'GET') { headers['Content-Type'] = 'application/json'; options.body = JSON.stringify(body || {}); }
        return fetch(url('components/asset-library/api/service/' + method), options).then(function (response) {
            return response.json().then(function (payload) {
                if (!response.ok || !payload || payload.success === false) throw new Error(message(payload));
                return payload.result !== undefined ? payload.result : payload;
            });
        });
    }
    function uuid() { return window.crypto && crypto.randomUUID ? crypto.randomUUID().replace(/-/g, '') : Date.now().toString(36) + Math.random().toString(36).slice(2) + Math.random().toString(36).slice(2); }
    function makePreview(file, watermarkText) {
        var watermark = typeof watermarkText === 'string' && watermarkText.trim() ? watermarkText.trim() : 'ASSET LIBRARY · PREVIEW';
        return new Promise(function (resolve, reject) {
            var image = new Image(), objectUrl = URL.createObjectURL(file);
            image.onload = function () {
                try {
                    if (!image.naturalWidth || !image.naturalHeight || image.naturalWidth > 8192 || image.naturalHeight > 8192 || image.naturalWidth * image.naturalHeight > 40000000) throw new Error('Use an image up to 8192 pixels and 40 megapixels.');
                    var scale = Math.min(1, 480 / Math.max(image.naturalWidth, image.naturalHeight));
                    var canvas = document.createElement('canvas'); canvas.width = Math.max(1, Math.round(image.naturalWidth * scale)); canvas.height = Math.max(1, Math.round(image.naturalHeight * scale));
                    var context = canvas.getContext('2d');
                    context.fillStyle = '#f2f1ef'; context.fillRect(0, 0, canvas.width, canvas.height);
                    context.drawImage(image, 0, 0, canvas.width, canvas.height);
                    context.save(); context.translate(canvas.width / 2, canvas.height / 2); context.rotate(-Math.PI / 7);
                    var fontSize = Math.max(10, Math.round(canvas.width / 22));
                    context.font = '600 ' + fontSize + 'px sans-serif'; context.textAlign = 'center';
                    var textWidth = context.measureText(watermark).width;
                    if (textWidth > canvas.width * .88) { fontSize = Math.max(1, Math.floor(fontSize * canvas.width * .88 / textWidth)); context.font = '600 ' + fontSize + 'px sans-serif'; }
                    context.fillStyle = 'rgba(24, 24, 32, .32)';
                    for (var y = -canvas.height; y < canvas.height; y += Math.max(35, canvas.height / 4)) context.fillText(watermark, 0, y);
                    context.restore(); resolve(canvas.toDataURL('image/png'));
                } catch (error) { reject(error); }
                finally { URL.revokeObjectURL(objectUrl); }
            };
            image.onerror = function () { URL.revokeObjectURL(objectUrl); reject(new Error('This image could not be opened. SVG files must be self-contained.')); };
            image.src = objectUrl;
        });
    }
    function fileSafe(file) {
        if (!/\.(svg|png|jpe?g|webp)$/i.test(file.name || '')) return Promise.reject(new Error('Choose an SVG, PNG, JPEG or WebP file.'));
        if (!/\.svg$/i.test(file.name || '')) return Promise.resolve();
        return file.text().then(function (source) {
            if (/<!DOCTYPE|<!ENTITY|<script\b|<foreignObject\b|<iframe\b|<animate\b|<set\b|\bon[a-z]+\s*=|(?:href\s*=\s*["']\s*(?:https?:|\/\/))|@import/i.test(source)) throw new Error('Use a static, self-contained SVG without scripts, events or external resources.');
        });
    }
    function emptyForm() { return { title: '', description: '', catogory: '', tags: '', pricing: 'free', priceCredits: 10, license: 'standard', attested: false }; }
    runtime.url = url; runtime.api = api; runtime.makePreview = makePreview;
    // Theme variables belong to the dock. Only local foreground fallbacks change
    // when a custom palette would make controls or supporting text unreadable.
    runtime.bindTheme = function (root) {
        if (!root) return function () {};
        var disposed = false, observer;
        function rgb(value, scope) {
            var probe = document.createElement('span'); probe.style.color = value; probe.style.display = 'none'; scope.appendChild(probe);
            var channels = getComputedStyle(probe).color.match(/[\d.]+/g); probe.remove();
            return channels ? channels.slice(0, 3).map(Number) : [0, 0, 0];
        }
        function luminance(color) { return color.map(function (value) { value /= 255; return value <= .04045 ? value / 12.92 : Math.pow((value + .055) / 1.055, 2.4); }).reduce(function (total, value, index) { return total + value * [.2126, .7152, .0722][index]; }, 0); }
        function ratio(a, b) { var x = luminance(a), y = luminance(b); return (Math.max(x, y) + .05) / (Math.min(x, y) + .05); }
        function css(color) { return 'rgb(' + color.join(',') + ')'; }
        function apply() {
            if (!root.isConnected) { dispose(); return; }
            [root].concat(Array.prototype.slice.call(root.querySelectorAll('.al-app'))).forEach(function (scope) {
                var bg = rgb('var(--cms-bg, #ffffff)', scope), surface = rgb('var(--cms-surface, #f6f8fb)', scope);
                var text = rgb('var(--cms-text, #18202f)', scope), muted = rgb('var(--cms-muted, #647083)', scope);
                var primary = rgb('var(--cms-primary, #0f766e)', scope), preferred = rgb('var(--cms-on-primary, #ffffff)', scope);
                var black = [0, 0, 0], white = [255, 255, 255];
                var readable = Math.min(ratio(text, bg), ratio(text, surface)) >= 4.5 ? text :
                    Math.min(ratio(black, bg), ratio(black, surface)) >= Math.min(ratio(white, bg), ratio(white, surface)) ? black : white;
                if (readable === text) scope.style.removeProperty('--al-ink'); else scope.style.setProperty('--al-ink', css(readable));
                if (Math.min(ratio(muted, bg), ratio(muted, surface)) >= 4.5) scope.style.removeProperty('--al-muted'); else scope.style.setProperty('--al-muted', css(readable));
                if (ratio(primary, bg) >= 4.5) scope.style.removeProperty('--al-link'); else scope.style.setProperty('--al-link', css(readable));
                if (ratio(primary, bg) >= 3) scope.style.removeProperty('--al-focus'); else scope.style.setProperty('--al-focus', css(readable));
                if (ratio(primary, preferred) >= 4.5) scope.style.removeProperty('--al-on-primary');
                else scope.style.setProperty('--al-on-primary', css(ratio(primary, black) >= ratio(primary, white) ? black : white));
                scope.style.colorScheme = luminance(bg) < .18 ? 'dark' : 'light';
            });
        }
        function dispose() { if (disposed) return; disposed = true; window.removeEventListener('cms-v7-theme-changed', apply); if (observer) observer.disconnect(); }
        apply(); window.addEventListener('cms-v7-theme-changed', apply);
        observer = new MutationObserver(function () { if (!root.isConnected) dispose(); });
        observer.observe(document.body, { childList: true, subtree: true });
        return dispose;
    };
    runtime.createModel = function (options) {
        options = options || {};
        var scope = options.popup ? 'browse' : /\/mine(?:\?|$)/.test(location.hash) ? 'mine' : /\/acquired(?:\?|$)/.test(location.hash) ? 'acquired' : 'browse';
        var data = {
            popup: !!options.popup, selectMode: !!options.onSelect, ready: false, loading: false, busy: false,
            error: '', notice: '', actor: {}, csrf: '', categories: [], wallet: null, items: [], hasMore: false,
            scope: scope, search: '', category: '', format: '', pricing: '', detail: null,
            uploadOpen: false, preparing: false, file: null, filePreview: '', uploadKey: '', form: emptyForm(), editItem: null,
            maxBytes: 20971520, commissionBps: 0, watermarkText: 'ASSET LIBRARY · PREVIEW', settingsOpen: !options.popup && /\/settings(?:\?|$)/.test(location.hash),
            settings: { version: 1, commissionPercent: 0, watermarkText: 'ASSET LIBRARY · PREVIEW', storage: { driver: 'local', endpoint: '', bucket: '', prefix: 'asset-library', region: '', accessKey: '', secretKey: '', sessionToken: '', cdnBaseUrl: '', hasSecret: false } },
            categoryListId: 'al-categories-' + uuid()
        };
        if (options.state) data = Object.assign(options.state, data);
        var activeRequest = 0, dialogFocus = null;
        function rememberFocus() { if (!data.uploadOpen && !data.detail) dialogFocus = document.activeElement; }
        function focusDialog() {
            requestAnimationFrame(function () { requestAnimationFrame(function () {
                var root = options.root || document.querySelector('.al-app'); if (!root) return;
                var dialogs = root.querySelectorAll('[role="dialog"]'), dialog = dialogs[dialogs.length - 1];
                if (!dialog) return;
                var target = dialog.querySelector('input:not([type="file"]):not([type="checkbox"]), textarea, button:not([disabled])');
                if (target) target.focus();
            }); });
        }
        function restoreFocus() { requestAnimationFrame(function () { if (dialogFocus && dialogFocus.isConnected) dialogFocus.focus(); }); }
        function error(err) { data.error = err && err.message || 'The action could not be completed.'; }
        function clear() { data.error = ''; data.notice = ''; }
        function load(append) {
            if (!data.ready) return Promise.resolve();
            var request = ++activeRequest; data.loading = true;
            return api('List', { scope: data.scope, search: data.search, catogory: data.category, format: data.format, pricing: data.pricing, offset: append ? data.items.length : 0 }).then(function (result) {
                if (request !== activeRequest) return;
                data.items = append ? data.items.concat(result.items || []) : result.items || []; data.hasMore = !!result.hasMore;
            }).catch(error).finally(function () { if (request === activeRequest) data.loading = false; });
        }
        function applySettings(value) {
            var storage = value.storage || { driver: 'local' };
            data.watermarkText = value.watermarkText || 'ASSET LIBRARY · PREVIEW';
            data.settings = { version: value.version, commissionPercent: value.commissionBps / 100, watermarkText: data.watermarkText,
                storage: Object.assign({ driver: 'local', accountId: '', endpoint: '', bucket: '', previewBucket: '', prefix: 'asset-library', region: '', accessKey: '', secretKey: '', sessionToken: '', cdnBaseUrl: '', hasSecret: false }, storage, { driver: storage.provider === 'cloudflare-r2' ? 'r2' : storage.driver, prefix: storage.userPrefix !== undefined ? storage.userPrefix : 'asset-library', secretKey: '', sessionToken: '' }) };
        }
        function init() {
            data.loading = true;
            return api('Bootstrap', null, '', 'GET').then(function (result) {
                data.actor = result.actor; data.csrf = result.csrf; data.categories = result.categories || []; data.wallet = result.wallet;
                data.commissionBps = result.commissionBps; data.maxBytes = result.limits.maxBytes; data.watermarkText = result.watermarkText || 'ASSET LIBRARY · PREVIEW';
                if (result.settings) applySettings(result.settings);
                if (data.settingsOpen && !data.actor.admin) data.settingsOpen = false;
                data.ready = true;
                if (options.file) { openUpload(); return choose(options.file).then(function () { data.form.title = options.title || data.form.title; data.form.description = options.description || ''; }); }
                return load();
            }).catch(error).finally(function () { data.loading = false; });
        }
        function navigate(next) {
            if (data.busy) return;
            clear(); data.scope = next; data.settingsOpen = false; data.search = ''; data.category = ''; data.format = ''; data.pricing = '';
            if (!data.popup) history.replaceState(null, '', '#/app/asset-library/' + (next === 'browse' ? '' : next));
            load();
        }
        function openUpload() { rememberFocus(); clear(); data.editItem = null; data.form = emptyForm(); data.file = null; data.filePreview = ''; data.uploadKey = uuid(); data.uploadOpen = true; focusDialog(); }
        function choose(file) {
            if (!file || data.busy) return Promise.resolve();
            data.error = ''; data.preparing = true; data.file = null; data.filePreview = '';
            if (file.size > data.maxBytes) { data.preparing = false; error(new Error('This server accepts files up to ' + bytes(data.maxBytes) + '.')); return Promise.resolve(); }
            return fileSafe(file).then(function () { return makePreview(file, data.watermarkText); }).then(function (preview) {
                data.file = file; data.filePreview = preview; data.uploadKey = uuid();
                if (!data.form.title) data.form.title = String(file.name || 'Untitled asset').replace(/\.[^.]+$/, '').replace(/[-_]/g, ' ');
            }).catch(error).finally(function () { data.preparing = false; });
        }
        function publish() {
            if (data.busy || data.preparing) return;
            clear();
            if (!data.editItem && !data.file) { error(new Error('Choose an image to publish.')); return; }
            if (!data.editItem && !data.form.attested) { error(new Error('Confirm you have the rights to publish this asset.')); return; }
            if (!data.form.title.trim() || !data.form.description.trim() || !data.form.catogory.trim() || !data.form.tags.trim()) { error(new Error('Add a title, description, category and at least one search tag.')); return; }
            var price = data.form.pricing === 'free' ? 0 : Number(data.form.priceCredits);
            if (!Number.isInteger(price) || price < 0 || price > 1000000000 || (data.form.pricing === 'credits' && price < 1)) { error(new Error('Enter a positive whole credit price.')); return; }
            var metadata = { title: data.form.title, description: data.form.description, catogory: data.form.catogory, tags: data.form.tags,
                priceCredits: price, license: data.form.license, attested: data.form.attested, uploadKey: data.uploadKey };
            var work;
            data.busy = true;
            if (data.editItem) {
                metadata.id = data.editItem.id; metadata.revision = data.editItem.revision; metadata.action = 'metadata';
                work = api('Change', metadata, data.csrf);
            } else {
                var form = new FormData(); form.append('asset', data.file, data.file.name || 'asset.png'); form.append('metadata', JSON.stringify(metadata)); form.append('preview', data.filePreview);
                work = api('Upload', form, data.csrf);
            }
            work.then(function (result) {
                data.uploadOpen = false; data.file = null; data.filePreview = ''; data.detail = null;
                restoreFocus();
                data.notice = data.editItem ? 'Asset details updated.' : 'Your asset is now in the library.';
                if (data.categories.indexOf(data.form.catogory) < 0) data.categories.push(data.form.catogory);
                if (options.onPublished) options.onPublished(result.asset);
                if (!options.file) { data.scope = 'mine'; load(); }
                else if (options.close) options.close(true);
            }).catch(error).finally(function () { data.busy = false; });
        }
        function edit(item) {
            rememberFocus();
            data.detail = null; data.editItem = item; clear();
            data.form = { title: item.title, description: item.description, catogory: item.catogory, tags: item.tags.join(', '),
                pricing: item.priceCredits ? 'credits' : 'free', priceCredits: item.priceCredits || 10, license: item.license, attested: true };
            data.filePreview = url(item.previewUrl); data.uploadOpen = true;
            focusDialog();
        }
        function acquire(item) {
            if (data.busy) return Promise.reject(new Error('Please wait for the current action.'));
            clear(); data.busy = true;
            return api('Acquire', { id: item.id, quote: item.quote }, data.csrf).then(function (result) {
                var index = data.items.findIndex(function (current) { return current.id === item.id; });
                if (index >= 0) data.items.splice(index, 1, result.asset);
                data.detail = result.asset;
                return api('Bootstrap', null, '', 'GET').then(function (bootstrap) { data.wallet = bootstrap.wallet; data.csrf = bootstrap.csrf; return result.asset; });
            }).finally(function () { data.busy = false; });
        }
        function download(item) {
            if (data.busy) return;
            acquire(item).then(function (asset) {
                return fetch(url('components/asset-library/api/service/Download?id=' + asset.id), { credentials: 'same-origin' }).then(function (response) {
                    if (!response.ok || /json/i.test(response.headers.get('Content-Type') || '')) return response.json().then(function (payload) { throw new Error(message(payload)); });
                    return response.blob();
                }).then(function (blob) {
                    var link = document.createElement('a'), objectUrl = URL.createObjectURL(blob); link.href = objectUrl;
                    link.download = asset.title.replace(/[^a-zA-Z0-9_-]+/g, '-') + '.' + (asset.format === 'JPEG' ? 'jpg' : asset.format.toLowerCase());
                    document.body.appendChild(link); link.click(); link.remove(); window.setTimeout(function () { URL.revokeObjectURL(objectUrl); }, 5000);
                    data.notice = 'Your download is ready.';
                });
            }).catch(error);
        }
        function select(item) {
            if (data.busy || !options.onSelect) return;
            acquire(item).then(function (asset) {
                asset.downloadUrl = url('components/asset-library/api/service/Download?id=' + asset.id);
                options.onSelect(asset);
                if (options.close) options.close(true);
            }).catch(error);
        }
        function change(item, action) {
            if (data.busy) return; data.busy = true; clear();
            api('Change', { id: item.id, revision: item.revision, action: action }, data.csrf).then(function () {
                data.detail = null; data.notice = action === 'withdraw' ? 'Listing withdrawn. Existing buyers keep their download rights.' : 'Asset updated.'; return load();
            }).catch(error).finally(function () { data.busy = false; });
        }
        function saveSettings() {
            if (data.busy) return;
            var percent = Number(data.settings.commissionPercent), bps = Math.round(percent * 100);
            if (!isFinite(percent) || percent < 0 || percent > 100 || Math.abs(percent * 100 - bps) > 0.00001) { error(new Error('Enter a commission from 0 to 100%, with up to two decimal places.')); return; }
            var watermark = String(data.settings.watermarkText || '').trim();
            if (!watermark || Array.from(watermark).length > 80 || /[\r\n]/.test(watermark)) { error(new Error('Enter watermark text on one line, up to 80 characters.')); return; }
            var storage = data.settings.storage;
            if (storage.driver === 'r2') {
                if (!/^[a-f0-9]{32}$/i.test(storage.accountId || '')) { error(new Error('Enter the 32-character Cloudflare account ID.')); return; }
                if (storage.cdnBaseUrl && (!storage.previewBucket || storage.previewBucket === storage.bucket)) { error(new Error('Use a separate public preview bucket for the CDN and keep the originals bucket private.')); return; }
            }
            clear(); data.busy = true;
            api('SaveSettings', { version: data.settings.version, commissionBps: bps, watermarkText: watermark, storage: data.settings.storage }, data.csrf).then(function (result) {
                applySettings(result.settings); data.commissionBps = result.settings.commissionBps; data.notice = 'Storage and seller payment settings saved.';
            }).catch(error).finally(function () { data.busy = false; });
        }
        function testStorage() { if (data.busy) return; data.busy = true; clear(); api('TestStorage', {}, data.csrf).then(function (result) { data.notice = result.message; }).catch(error).finally(function () { data.busy = false; }); }
        function bytes(value) { return value >= 1048576 ? (value / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(value / 1024)) + ' KB'; }
        function closeModal() { if (data.busy) return; if (data.uploadOpen) data.uploadOpen = false; else if (data.detail) data.detail = null; restoreFocus(); }
        function keydown(event) {
            if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); if (data.uploadOpen || data.detail) closeModal(); else if (options.close) options.close(); }
            if (event.key === 'Tab') {
                var root = options.root || document.querySelector('.al-app'); if (!root) return;
                var dialogs = root.querySelectorAll('[role="dialog"]');
                var dialog = dialogs[dialogs.length - 1] || (root.getAttribute('role') === 'dialog' ? root : null); if (!dialog) return;
                var items = Array.prototype.filter.call(dialog.querySelectorAll('button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), a[href]'), function (el) { return el.offsetParent !== null; });
                if (!items.length) return;
                var first = items[0], last = items[items.length - 1];
                if (event.shiftKey && (document.activeElement === first || !dialog.contains(document.activeElement))) { event.preventDefault(); last.focus(); }
                else if (!event.shiftKey && (document.activeElement === last || !dialog.contains(document.activeElement))) { event.preventDefault(); first.focus(); }
            }
        }
        var methods = {
            load: function () { clear(); return load(); }, more: function () { if (!data.loading) load(true); },
            navigate: navigate, openUpload: openUpload, closeModal: closeModal, publish: publish,
            fileChanged: function (event) { var file = event.target.files && event.target.files[0]; event.target.value = ''; return choose(file); },
            dropFile: function (event) { if (!data.editItem) choose(event.dataTransfer.files[0]); },
            showDetail: function (item) { rememberFocus(); clear(); data.detail = item; focusDialog(); }, download: download, selectAsset: select,
            buy: function (item) { if (data.busy) return; acquire(item).then(function () { data.notice = 'Added to your collection. You can download it whenever you need it.'; }).catch(error); },
            edit: edit, change: change, bytes: bytes, keydown: keydown,
            price: function (item) { return item.priceCredits ? item.priceCredits.toLocaleString() + ' credits' : 'Free'; },
            sellerAmount: function () { var price = data.form.pricing === 'free' ? 0 : Number(data.form.priceCredits) || 0; return price - Math.floor(price * data.commissionBps / 10000); },
            openSettings: function () { data.settingsOpen = true; data.detail = null; clear(); if (!data.popup) history.replaceState(null, '', '#/app/asset-library/settings'); },
            saveSettings: saveSettings, testStorage: testStorage,
            imageError: function (event) { event.target.style.visibility = 'hidden'; }
        };
        return { data: data, methods: methods, init: init, choose: choose, close: closeModal, attach: function (root) { options.root = root; } };
    };
    if (window.WEBDOCK) WEBDOCK.component().register(function (exports) { Object.keys(runtime).forEach(function (key) { exports[key] = runtime[key]; }); });
})();
