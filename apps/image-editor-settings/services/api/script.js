WEBDOCK.component().register(function (exports) {
    // DAVVAG WebdockPromise exposes then/error but is not a native Promise.
    // Normalize this app's generated service methods so component code can use
    // standard chaining, Promise.all, catch, and finally safely.
    function serviceError(error) {
        if (error instanceof Error) return error;
        var detail = error && (error.responseJSON || error);
        if (error && error.responseText && !error.responseJSON) {
            try { detail = JSON.parse(error.responseText); } catch (ignored) {}
        }
        var message = typeof detail === 'string' ? detail : detail && (detail.message || detail.error || (typeof detail.result === 'string' ? detail.result : ''));
        return new Error(typeof message === 'string' && message ? message : 'The request could not be completed. Please try again.');
    }
    Object.keys(exports.services || {}).forEach(function (name) {
        var backendCall = exports.services[name];
        exports.services[name] = function () {
            var args = arguments;
            return new Promise(function (resolve, reject) {
                try {
                    backendCall.apply(null, args).then(function (response) {
                        if (response && response.success === false) reject(serviceError(response));
                        else resolve(response);
                    }).error(function (error) { reject(serviceError(error)); });
                } catch (error) {
                    reject(error);
                }
            });
        };
    });
});
