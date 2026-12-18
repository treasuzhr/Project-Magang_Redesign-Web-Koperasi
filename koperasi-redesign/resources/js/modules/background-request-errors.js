const sessionMessage = 'Sesi Anda berakhir atau berganti. Silakan masuk kembali.';
const failureMessage = 'Terjadi kendala, silakan coba lagi.';
const sessionNoticeKey = 'primkop.background-session-notice';
const sessionRedirectKey = 'primkop.background-session-redirect';

export function requestFailureAction(status, { body = '', sessionRequest = false, opaqueRedirect = false } = {}) {
    if (opaqueRedirect || status === 401 || status === 419) return 'login';

    if (status === 403) {
        const sessionMessagePresent = /sesi anda (?:sudah )?(?:berakhir|berganti)/i.test(body);
        return sessionRequest || sessionMessagePresent ? 'login' : 'verify-session';
    }

    if (status === 422) {
        try {
            const validation = JSON.parse(body)?.errors;
            if (validation && typeof validation === 'object') return 'ignore';
        } catch {
            // Any other 422 is an ordinary failed request.
        }
    }

    return 'notice';
}

export function createBackgroundRequestErrors({ loginUrl, debug, notify, verifySession, onSessionEnd }) {
    const login = new URL(loginUrl, window.location.href);
    let redirecting = false;
    let nextNoticeAt = 0;
    let checkedForbidden = false;
    let verification;

    const isLoginUrl = (url) => {
        const destination = new URL(url, window.location.href);
        return destination.origin === login.origin && destination.pathname === login.pathname;
    };

    const showFailure = () => {
        if (redirecting || Date.now() < nextNoticeAt) return;
        nextNoticeAt = Date.now() + 8_000;
        notify(failureMessage);
    };

    const expire = () => {
        if (redirecting || isLoginUrl(window.location.href)) return;
        redirecting = true;
        onSessionEnd();

        try {
            const lastRedirect = Number(sessionStorage.getItem(sessionRedirectKey));
            if (Date.now() - lastRedirect < 15_000) {
                notify(sessionMessage);
                return;
            }
            sessionStorage.setItem(sessionRedirectKey, String(Date.now()));
            sessionStorage.setItem(sessionNoticeKey, String(Date.now()));
        } catch {
            // The login URL still carries the notice when storage is unavailable.
        }
        login.searchParams.set('primkop_session', 'ended');
        window.location.replace(login.href);
    };

    const report = (status, details = {}) => {
        const action = requestFailureAction(status, details);
        if (action === 'ignore' || details.error?.name === 'AbortError') return false;
        if (debug) console.error('Background request failed', status, details.error ?? details.body);

        if (action === 'login') {
            expire();
        } else if (action === 'verify-session' && verifySession && !checkedForbidden) {
            checkedForbidden = true;
            verification = Promise.resolve().then(verifySession).catch(() => {}).finally(() => {
                verification = undefined;
                showFailure();
            });
        } else if (!verification) {
            showFailure();
        }
        return true;
    };

    const reportResponse = async (response, sessionRequest = false) => {
        const readBody = debug || response.status === 422 || (response.status === 403 && !sessionRequest);
        const body = readBody && !response.ok ? await response.text().catch(() => '') : '';
        return report(response.status, { body, sessionRequest, opaqueRedirect: response.type === 'opaqueredirect' });
    };

    const recovered = () => {
        if (!verification) checkedForbidden = false;
    };

    const showPendingSessionNotice = () => {
        try {
            const timestamp = Number(sessionStorage.getItem(sessionNoticeKey));
            if (!timestamp) return;
            sessionStorage.removeItem(sessionNoticeKey);
            if (Date.now() - timestamp < 60_000) notify(sessionMessage);
        } catch {
            // Storage is optional.
        }
    };

    if (document.readyState === 'complete') showPendingSessionNotice();
    else window.addEventListener('load', showPendingSessionNotice, { once: true });

    return { expire, isLoginUrl, recovered, report, reportResponse };
}

export function interceptLivewireFailures(errors) {
    const register = () => window.Livewire?.interceptRequest(({ onError, onFailure, onRedirect, onSuccess }) => {
        onError(({ response, body, preventDefault }) => {
            // Livewire calls this interceptor synchronously before opening its HTML overlay.
            if (response.aborted || requestFailureAction(response.status, { body }) === 'ignore') return;
            preventDefault();
            errors.report(response.status, { body });
        });
        onFailure(({ error }) => errors.report(0, { error }));
        onRedirect(({ url, preventDefault }) => {
            if (!errors.isLoginUrl(url)) return;
            preventDefault();
            errors.expire();
        });
        onSuccess(errors.recovered);
    });

    if (window.Livewire) register();
    else document.addEventListener('livewire:init', register, { once: true });
}
