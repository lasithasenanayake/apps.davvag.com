WEBDOCK.component().register(function (exports) {
    var active = null;
    function component(name) {
        return new Promise(function (resolve, reject) {
            exports.getAppComponent('asset-library', name, function (value) {
                if (!value || value.error) { reject(new Error('The Asset Library component could not be loaded.')); return; }
                resolve(value);
            });
        });
    }
    function open(options, callback) {
        options = options || {};
        if (active) active.close();
        return component('library-runtime').then(function () { return component('asset-library-style'); }).then(function () {
            return fetch(window.DavvagAssetLibrary.url('components/asset-library/library/file/partial.html'), { credentials: 'same-origin' });
        }).then(function (response) { if (!response.ok) throw new Error('The Asset Library form could not be loaded.'); return response.text(); }).then(function (template) {
            var root = document.createElement('div'), focus = document.activeElement;
            root.className = 'al-picker-backdrop';
            var shell = document.createElement('div'); shell.className = 'al-picker-shell'; shell.setAttribute('role', 'dialog'); shell.setAttribute('aria-modal', 'true'); shell.setAttribute('aria-label', options.title || 'Import an asset');
            var top = document.createElement('div'); top.className = 'al-picker-heading';
            var title = document.createElement('strong'); title.textContent = options.file ? 'Publish to Asset Library' : options.title || 'Import an asset';
            var closeButton = document.createElement('button'); closeButton.className = 'al-icon-button'; closeButton.type = 'button'; closeButton.textContent = 'Close';
            top.appendChild(title); top.appendChild(closeButton); shell.appendChild(top);
            var mount = document.createElement('div'); shell.appendChild(mount); root.appendChild(shell); document.body.appendChild(root);
            var model, view, disposeTheme;
            function close(force) {
                if (!force && model && model.data.busy) return;
                if (disposeTheme) disposeTheme();
                if (view) view.$destroy(); root.remove(); active = null;
                document.removeEventListener('keydown', keyboard);
                if (focus && focus.isConnected) focus.focus();
            }
            function keyboard(event) { model.methods.keydown(event); }
            model = window.DavvagAssetLibrary.createModel({ popup: true, root: shell, onSelect: callback, close: close,
                file: options.file, title: options.assetTitle, description: options.description, onPublished: options.onPublished });
            view = new Vue({ el: mount, template: template, data: model.data, methods: model.methods });
            disposeTheme = window.DavvagAssetLibrary.bindTheme(root);
            closeButton.addEventListener('click', function () { close(false); });
            document.addEventListener('keydown', keyboard); active = { close: close };
            model.init().then(function () { if (!model.data.uploadOpen) closeButton.focus(); });
            return active;
        });
    }
    exports.open = open;
    exports.publish = function (file, options, callback) { options = Object.assign({}, options || {}, { file: file, onPublished: callback }); return open(options); };
    exports.close = function () { if (active) active.close(); };
});
