WEBDOCK.component().register(function (exports) {
    var api, routes;
    var state = {
        projects: [], taskTypes: [], saved: [], current: null,
        filters: { projectId: "", period: "monthly", startDate: "", endDate: "", taskType: "" },
        errors: [], info: [], busy: false, optionsReady: false, page: 0, showLogs: false
    };
    exports.vue = {
        data: state,
        methods: {
            generate: generate, regenerate: regenerate, openEstimate: openEstimate, refresh: loadSaved,
            projectChanged: projectChanged, periodChanged: periodChanged,
            openInvoice: openInvoice, viewInvoice: viewInvoice, billingSettings: billingSettings,
            replacementEstimate: replacementEstimate, downloadWorkReport: downloadWorkReport,
            money: money, duration: duration, generatedTime: generatedTime,
            previousPage: function () { if (!state.busy && state.page > 0) { state.page--; loadSaved(); } },
            nextPage: function () { if (!state.busy && state.saved.length === 25) { state.page++; loadSaved(); } }
        },
        onReady: initialize
    };
    exports.onReady = function () {};

    function initialize() {
        api = exports.getComponent("estimateapi"); routes = exports.getShellComponent("soss-routes");
        periodChanged();
        var input = routes && routes.getInputData ? routes.getInputData() || {} : {};
        var params = new URLSearchParams((window.location.hash || "").split("?")[1] || "");
        ["projectId", "period", "startDate", "endDate", "taskType"].forEach(function (key) {
            var value = input[key] || params.get(key);
            if (value) { try { value = decodeURIComponent(value); } catch (_) {} state.filters[key] = String(value); }
        });
        request("Options", {}, function (data) {
            state.projects = data.projects || []; state.taskTypes = data.taskTypes || []; state.optionsReady = true;
            if (state.filters.projectId) { loadSaved(); }
        });
    }
    function request(name, data, done) {
        if (state.busy) { return; }
        state.errors = []; state.info = [];
        if (!api || !api.services || !api.services[name]) { state.errors = ["Billing estimate service is unavailable."]; return; }
        state.busy = true;
        api.services[name](data).then(function (response) {
            state.busy = false;
            if (!response.success || response.result === null || response.result === undefined) { state.errors = [errorMessage(response)]; return; }
            done(response.result);
        }).error(function (error) { state.busy = false; state.errors = [errorMessage(error)]; });
    }
    function errorMessage(error) {
        var response = error && error.responseJSON ? error.responseJSON : error;
        var value = response && (response.result || response.message || response.error);
        if (value && typeof value === "object") { value = value.message || value.error; }
        return typeof value === "string" ? value : "The request failed. Your saved estimate has not been replaced. Please retry.";
    }
    function projectChanged() {
        state.current = null; state.saved = []; state.page = 0; loadSaved();
    }
    function loadSaved() {
        if (!state.filters.projectId) { return; }
        request("List", {projectId: state.filters.projectId, page: state.page}, function (items) { state.saved = items || []; });
    }
    function periodChanged() {
        var today = new Date(), start = new Date(today.getFullYear(), today.getMonth(), today.getDate()), end = new Date(start);
        if (state.filters.period === "monthly") { start.setDate(1); end = new Date(start.getFullYear(), start.getMonth() + 1, 0); }
        if (state.filters.period === "weekly") { start.setDate(start.getDate() - (start.getDay() + 6) % 7); end = new Date(start); end.setDate(end.getDate() + 6); }
        state.filters.startDate = dateText(start); state.filters.endDate = dateText(end);
    }
    function dateText(d) { return d.getFullYear() + "-" + String(d.getMonth() + 1).padStart(2, "0") + "-" + String(d.getDate()).padStart(2, "0"); }
    function validScope() {
        if (!state.filters.projectId) { state.errors = ["Select a project."]; return false; }
        if (!state.filters.startDate || (state.filters.period === "specific" && (!state.filters.endDate || state.filters.endDate < state.filters.startDate))) {
            state.errors = ["Choose a valid date range, with the end on or after the start."]; return false;
        }
        return true;
    }
    function setCurrent(data) {
        state.current = data; state.showLogs = false;
    }
    function generate() {
        if (state.busy || !validScope()) { return; }
        var input = JSON.parse(JSON.stringify(state.filters));
        request("Generate", input, function (data) { setCurrent(data); loadSavedWithInfo("Estimate #" + data.estimateId + " generated and saved as a draft."); });
    }
    function regenerate() {
        if (state.busy || !state.current || state.current.status !== "draft") { return; }
        if (!window.confirm("Replace this draft using the latest work logs and billing settings for its saved date range?")) { return; }
        request("Generate", {estimateId: state.current.estimateId, revision: state.current.revision}, function (data) {
            setCurrent(data); loadSavedWithInfo("Estimate regenerated with the latest work logs and rates.");
        });
    }
    function loadSavedWithInfo(message) {
        request("List", {projectId: state.current.projectId, page: state.page}, function (items) { state.saved = items || []; state.info = [message]; });
    }
    function openEstimate(item) {
        request("Details", {estimateId: item.estimateId}, function (data) { setCurrent(data); });
    }
    function downloadWorkReport() {
        if (state.busy || !state.current) { return; }
        request("WorkReport", {estimateId: state.current.estimateId, revision: state.current.revision}, function (file) {
            var url, link;
            try {
                if (file.mime !== "application/pdf" || !file.content) { throw new Error("The service did not return a PDF. Please retry."); }
                var binary = window.atob(file.content);
                if (binary.slice(0, 5) !== "%PDF-") { throw new Error("The PDF could not be read. Please retry."); }
                var bytes = new Uint8Array(binary.length);
                for (var i = 0; i < binary.length; i++) { bytes[i] = binary.charCodeAt(i); }
                url = URL.createObjectURL(new Blob([bytes], {type: "application/pdf"}));
                link = document.createElement("a");
                link.href = url; link.download = file.filename || "work-report.pdf";
                document.body.appendChild(link); link.click();
                state.info = ["Work-detail PDF downloaded."];
            } catch (error) {
                state.errors = [error.message || "The report could not be downloaded. Please retry."];
            } finally {
                if (link && link.parentNode) { link.parentNode.removeChild(link); }
                if (url) { setTimeout(function () { URL.revokeObjectURL(url); }, 1000); }
            }
        });
    }
    function popup() {
        var component = exports.getShellComponent("app_popup");
        if (!component || !component.open) { state.errors = ["This dock does not provide the app popup. Open this app from the DAVVAG dock."]; return null; }
        return component;
    }
    function openInvoice() {
        if (state.busy || !state.current || state.current.status !== "draft") { return; }
        var form = popup(); if (!form) { return; }
        request("InvoiceDraft", {estimateId: state.current.estimateId, revision: state.current.revision}, function (data) {
            setCurrent(data.estimate);
            form.open("profileapp.v1", "frmInvoice", data.input, function (result, instance) {
                if (instance && instance.close) { instance.close(); }
                if (result && result.status === "saved" && result.invoiceNo) {
                    // Freeze immediately when the popup reports success. The
                    // service verifies the persisted invoice and records its ID.
                    state.current = Object.assign({}, data.estimate, {invoiceNo: result.invoiceNo, status: "invoiced"});
                    request("CompleteInvoice", {estimateId: data.estimate.estimateId, invoiceNo: result.invoiceNo}, function (saved) {
                        setCurrent(saved); loadSavedWithInfo("Invoice #" + result.invoiceNo + " saved. This billing period and task scope are frozen.");
                    });
                }
            }, "Create invoice from estimate #" + state.current.estimateId, true, true);
        });
    }
    function viewInvoice() {
        if (!state.current || !state.current.invoiceNo) { return; }
        var form = popup(); if (!form) { return; }
        var estimateId = state.current.estimateId;
        form.open("profileapp.v1", "frmInvoice-view-print", {mode: "view", tid: state.current.invoiceNo}, function (result, instance) {
            if (instance && instance.close) { instance.close(); }
            request("Details", {estimateId: estimateId}, function (saved) {
                setCurrent(saved);
                loadSavedWithInfo(result && result.status === "invoice-cancelled" ? "Invoice cancelled. Its billing scope is available again." : "Invoice status refreshed.");
            });
        }, "Invoice #" + state.current.invoiceNo, true, true);
    }
    function replacementEstimate() {
        if (state.busy || !state.current || state.current.status !== "cancelled") { return; }
        state.filters = {projectId: String(state.current.projectId), period: "specific", startDate: state.current.startDate,
            endDate: state.current.endDate, taskType: state.current.taskType || ""};
        generate();
    }
    function billingSettings() {
        var path = "#/app/task-tracker/billing-settings" + (state.filters.projectId ? "?projectId=" + encodeURIComponent(state.filters.projectId) : "");
        if (routes && routes.appNavigate) { routes.appNavigate(path); }
        else { window.location.hash = "#/app/task-tracker/billing-settings" + (state.filters.projectId ? "?projectId=" + encodeURIComponent(state.filters.projectId) : ""); }
    }
    function money(amount) { return amount === null ? "Unpriced" : Number(amount || 0).toFixed(state.current ? state.current.snapshot.decimalPlaces : 2); }
    function duration(minutes) { return Math.floor(minutes / 60) + ":" + String(minutes % 60).padStart(2, "0"); }
    function generatedTime(value) { var date = new Date(value); return isNaN(date.getTime()) ? value : date.toLocaleString(); }
});
