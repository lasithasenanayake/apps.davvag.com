WEBDOCK.component().register(function (exports) {
    var api;
    var routes;
    var snapshot = "";
    var nextKey = 0;
    var state = {
        projects: [], currencies: [], taskTypes: [], billingCycles: [],
        selectedProjectId: "", loadedProjectId: "", form: emptyForm(),
        loading: false, isBusy: false, ready: false, optionsReady: false,
        errors: [], info: [], loadFailed: false
    };

    exports.vue = {
        data: state,
        methods: {
            selectProject: selectProject, reload: reload, save: save,
            addRate: addRate, removeRate: removeRate, selectProduct: selectProduct,
            selectCustomer: selectCustomer,
            availableType: availableType, equivalentRate: equivalentRate,
            cycleLabel: cycleLabel, hasCurrency: hasCurrency, isDirty: isDirty,
            back: function () { if (discardChanges()) { navigate("../projects"); } }
        },
        onReady: initialize
    };
    exports.onReady = function () {};

    function emptyForm() {
        return { projectId: "", customerId: 0, customerName: "", currencyCode: "", billingCycle: "monthly", rates: [], revision: 0 };
    }

    function initialize() {
        ensureStyles();
        api = exports.getComponent("taskapi");
        routes = exports.getShellComponent("soss-routes");
        if (!api || !api.services) { state.errors = ["Task service is not loaded."]; return; }
        loadOptions();
    }

    function loadOptions() {
        state.errors = [];
        state.loading = true;
        state.loadFailed = false;
        api.services.BillingOptions({}).then(function (response) {
            if (!response.success || !response.result) { fail(response, "Could not load billing options."); return; }
            var options = response.result;
            state.currencies = options.currencies || [];
            state.taskTypes = options.taskTypes || [];
            state.billingCycles = options.billingCycles || [];
            state.optionsReady = true;
            state.form.currencyCode = options.defaultCurrencyCode || "";
            loadProjects();
        }).error(function (error) { fail(error, "Could not load billing options."); });
    }

    function loadProjects() {
        api.services.ListProjects({}).then(function (response) {
            if (!response.success) { fail(response, "Could not load projects."); return; }
            state.projects = response.result || [];
            state.loading = false;
            var input = routes && routes.getInputData ? routes.getInputData() || {} : {};
            var hashQuery = (window.location.hash || "").split("?")[1] || "";
            var requested = input.projectId || new URLSearchParams(hashQuery).get("projectId");
            if (requested) {
                var found = state.projects.some(function (p) { return String(p.projectId) === String(requested); });
                if (found) { state.selectedProjectId = String(requested); loadSettings(); }
                else { state.errors = ["The requested project is unavailable or you do not have access to it."]; }
            }
        }).error(function (error) { fail(error, "Could not load projects."); });
    }

    function selectProject() {
        if (state.loading || state.isBusy) { return; }
        if (!discardChanges()) { state.selectedProjectId = state.loadedProjectId; return; }
        loadSettings();
    }

    function loadSettings() {
        state.errors = [];
        state.info = [];
        state.ready = false;
        state.loadFailed = false;
        if (!state.selectedProjectId) {
            state.loadedProjectId = "";
            state.form = emptyForm();
            snapshot = "";
            return;
        }
        state.loading = true;
        api.services.ProjectBillingSettings({ projectId: state.selectedProjectId }).then(function (response) {
            if (!response.success || !response.result) { fail(response, "Could not load billing settings."); return; }
            applySettings(response.result);
            state.loading = false;
        }).error(function (error) { fail(error, "Could not load billing settings."); });
    }

    function applySettings(settings) {
        state.form = JSON.parse(JSON.stringify(settings));
        state.form.customerId = state.form.customerId || 0;
        state.form.customerName = state.form.customerName || "";
        state.form.rates = (state.form.rates || []).map(function (rate) {
            rate.key = ++nextKey;
            return rate;
        });
        // Only new configurations inherit the configured base currency.
        if (!state.form.currencyCode && state.form.revision === 0) {
            var base = state.currencies.filter(function (c) { return c.isBase === "Y"; })[0] || state.currencies[0];
            state.form.currencyCode = base ? base.code : "";
        }
        state.loadedProjectId = String(settings.projectId);
        state.ready = true;
        snapshot = JSON.stringify(payload());
    }

    function payload() {
        return {
            projectId: state.form.projectId, currencyCode: state.form.currencyCode,
            customerId: state.form.customerId,
            billingCycle: state.form.billingCycle, revision: state.form.revision,
            rates: state.form.rates.map(function (rate) {
                return { taskType: rate.taskType, productId: rate.productId, price: rate.price, unit: rate.unit };
            })
        };
    }

    function isDirty() { return state.ready && snapshot !== JSON.stringify(payload()); }
    function discardChanges() { return !isDirty() || window.confirm("Discard unsaved billing changes?"); }

    function reload() {
        if (state.loading || state.isBusy || !discardChanges()) { return; }
        if (!state.optionsReady || !state.projects.length) { loadOptions(); }
        else { loadSettings(); }
    }

    function addRate() {
        if (!state.ready || state.isBusy || state.form.rates.length >= state.taskTypes.length) { return; }
        var type = state.taskTypes.filter(function (t) { return availableType(t); })[0] || "";
        state.form.rates.push({ key: ++nextKey, taskType: type, productId: "", productName: "", price: "", unit: "hour" });
    }

    function availableType(type, current) {
        return type === current || !state.form.rates.some(function (rate) { return rate.taskType === type; });
    }

    function removeRate(rate) {
        if (state.isBusy) { return; }
        var index = state.form.rates.indexOf(rate);
        if (index >= 0) { state.form.rates.splice(index, 1); }
    }

    function selectProduct(rate) {
        if (state.isBusy || state.loading) { return; }
        var popup = exports.getShellComponent("app_popup");
        if (!popup || !popup.open) { state.errors = ["Product selector is unavailable in this dock."]; return; }
        var projectId = state.loadedProjectId;
        popup.open("productapp-v2", "frmproduct-list-popup", {}, function (product, instance) {
            if (product && projectId === state.loadedProjectId && state.form.rates.indexOf(rate) >= 0 && !state.isBusy) {
                rate.productId = product.product_id || product.itemid || "";
                rate.productName = product.product_title || product.name || "";
            }
            if (instance && instance.close) { instance.close(); }
        }, "Select billing product", true, true);
    }

    function selectCustomer() {
        if (!state.ready || state.isBusy || state.loading) { return; }
        var popup = exports.getShellComponent("app_popup");
        if (!popup || !popup.open) { state.errors = ["Customer selector is unavailable in this dock."]; return; }
        var targetForm = state.form;
        var projectId = state.loadedProjectId;
        popup.open("profileapp.v1", "frmprofile-list-popup", {}, function (profile, instance) {
            var id = profile && (profile.id || profile.profileId);
            if (id && /^[1-9][0-9]*$/.test(String(id)) && Number(id) <= 2147483647 &&
                state.ready && !state.isBusy && !state.loading && state.form === targetForm && state.loadedProjectId === projectId) {
                state.form.customerId = Number(id);
                state.form.customerName = profile.name || "Customer";
            }
            if (instance && instance.close) { instance.close(); }
        }, "Select billing customer", true, true);
    }

    function hasCurrency(code) { return state.currencies.some(function (currency) { return currency.code === code; }); }

    function save() {
        if (state.isBusy || state.loading || !state.ready) { return; }
        state.errors = [];
        state.info = [];
        if (!/^[1-9][0-9]*$/.test(String(state.form.customerId)) || Number(state.form.customerId) > 2147483647) {
            state.errors.push("Select a billing customer.");
        }
        if (!hasCurrency(state.form.currencyCode)) { state.errors.push("Select an active billing currency."); }
        if (state.billingCycles.indexOf(state.form.billingCycle) < 0) { state.errors.push("Select a billing cycle."); }
        var seen = {};
        state.form.rates.forEach(function (rate, index) {
            var label = "Rate " + (index + 1) + ": ";
            if (state.taskTypes.indexOf(rate.taskType) < 0 || seen[rate.taskType]) { state.errors.push(label + "select a unique task type."); }
            seen[rate.taskType] = true;
            if (!rate.productId) { state.errors.push(label + "select a product."); }
            var amount = Number(rate.price);
            if (rate.price === "" || rate.price === null || !isFinite(amount) || amount < 0 || amount > 1000000000) {
                state.errors.push(label + "enter a price from 0 to 1,000,000,000.");
            }
            if (["hour", "minute"].indexOf(rate.unit) < 0) { state.errors.push(label + "choose per hour or per minute."); }
        });
        if (state.errors.length) { return; }
        state.isBusy = true;
        api.services.SaveProjectBillingSettings(payload()).then(function (response) {
            state.isBusy = false;
            if (!response.success || !response.result) { state.errors = [errorMessage(response, "Could not save billing settings.")]; return; }
            applySettings(response.result);
            state.info = ["Billing settings saved."];
        }).error(function (error) { state.isBusy = false; state.errors = [errorMessage(error, "Could not save billing settings.")]; });
    }

    function equivalentRate(rate) {
        if (rate.price === "" || rate.price === null || !isFinite(Number(rate.price))) { return "Enter a price"; }
        var amount = Number(rate.price) * (rate.unit === "minute" ? 60 : 1 / 60);
        var text = amount.toFixed(6).replace(/\.?0+$/, "");
        return state.form.currencyCode + " " + (text || "0") + (rate.unit === "minute" ? " / hour" : " / minute");
    }

    function cycleLabel(value) { return value.charAt(0).toUpperCase() + value.slice(1); }
    function fail(error, fallback) {
        state.loading = false;
        state.loadFailed = true;
        state.errors = [errorMessage(error, fallback)];
    }
    function errorMessage(error, fallback) {
        var value = error && error.responseJSON ? error.responseJSON : error;
        var message = value && (value.result || value.error || value.message);
        if (message && typeof message === "object") { message = message.message || message.error; }
        return typeof message === "string" ? message : fallback;
    }
    function navigate(path) {
        if (routes && routes.appNavigate) { routes.appNavigate(path); }
        else { window.location.hash = "#/app/task-tracker/" + path.replace(/^\.\.\//, ""); }
    }
    function ensureStyles() {
        var link = document.getElementById("task-tracker-common-css");
        if (!link) {
            link = document.createElement("link");
            link.id = "task-tracker-common-css";
            link.rel = "stylesheet";
            document.head.appendChild(link);
        }
        link.href = "components/task-tracker/task-style/file/task-common.css?v=2.9";
    }
});
