(function () {
    const nativeFetch = window.fetch;
    if (typeof nativeFetch !== 'function') return;

    let redirecting = false;

    function isSameOrigin(input) {
        try {
            const rawUrl = typeof input === 'string'
                ? input
                : (input instanceof URL ? input.href : input?.url);
            if (!rawUrl) return false;
            return new URL(rawUrl, window.location.href).origin === window.location.origin;
        } catch (_error) {
            return false;
        }
    }

    function redirectToLogin() {
        if (redirecting) return;
        redirecting = true;
        window.location.replace(new URL('login.php', window.location.href).href);
    }

    window.fetch = function (input, init) {
        const sameOrigin = isSameOrigin(input);
        let requestInit = init;

        if (sameOrigin) {
            const headers = new Headers(
                init?.headers || (typeof Request !== 'undefined' && input instanceof Request ? input.headers : undefined)
            );
            if (!headers.has('X-Requested-With')) {
                headers.set('X-Requested-With', 'XMLHttpRequest');
            }
            requestInit = { ...init, headers };
        }

        return nativeFetch.call(window, input, requestInit).then((response) => {
            if (sameOrigin && response.status === 401) {
                redirectToLogin();
                return new Promise(() => {});
            }
            return response;
        });
    };
})();
