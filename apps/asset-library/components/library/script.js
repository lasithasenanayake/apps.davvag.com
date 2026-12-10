WEBDOCK.component().register(function (exports) {
    // Some docks inject the startup component before onLoad scripts. Bind lazily
    // after all resources arrive, keeping Vue's initially observed data object.
    var model, disposeTheme;
    var state = { popup: false, selectMode: false, ready: false, loading: true, busy: false, error: '', notice: '', actor: {}, csrf: '', categories: [], wallet: null, items: [], hasMore: false,
        scope: 'browse', search: '', category: '', format: '', pricing: '', detail: null, uploadOpen: false, preparing: false, file: null, filePreview: '', uploadKey: '',
        form: { title: '', description: '', catogory: '', tags: '', pricing: 'free', priceCredits: 10, license: 'standard', attested: false }, editItem: null,
        maxBytes: 20971520, commissionBps: 0, watermarkText: 'ASSET LIBRARY · PREVIEW', settingsOpen: false, settings: { version: 1, commissionPercent: 0, watermarkText: 'ASSET LIBRARY · PREVIEW', storage: { driver: 'local' } }, categoryListId: '' };
    function controller() { if (!model) model = window.DavvagAssetLibrary.createModel({ state: state }); return model; }
    var methods = {};
    ['load','more','navigate','openUpload','closeModal','publish','fileChanged','dropFile','showDetail','download','selectAsset','buy','edit','change','bytes','keydown','price','sellerAmount','openSettings','saveSettings','testStorage','imageError'].forEach(function (name) {
        methods[name] = function () { var current = controller(); return current.methods[name].apply(null, arguments); };
    });
    exports.vue = {
        data: state,
        methods: methods,
        onReady: function (app) {
            var root = app && app.$el || document.querySelector('.al-app');
            if (root && !root.matches('.al-app')) root = root.querySelector('.al-app');
            var current = controller(); current.attach(root);
            if (disposeTheme) disposeTheme();
            disposeTheme = window.DavvagAssetLibrary.bindTheme(root);
            return current.init();
        },
        beforeDestroy: function () { if (disposeTheme) disposeTheme(); }
    };
});
