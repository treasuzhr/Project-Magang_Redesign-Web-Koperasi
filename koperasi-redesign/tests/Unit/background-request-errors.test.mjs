import assert from 'node:assert/strict';
import test from 'node:test';
import { createBackgroundRequestErrors, interceptLivewireFailures, requestFailureAction } from '../../resources/js/modules/background-request-errors.js';

test('session failures redirect while ordinary forbidden responses require session verification', () => {
    assert.equal(requestFailureAction(401), 'login');
    assert.equal(requestFailureAction(419), 'login');
    assert.equal(requestFailureAction(403, { sessionRequest: true }), 'login');
    assert.equal(requestFailureAction(403, { body: '{"message":"Sesi Anda berakhir. Silakan masuk kembali."}' }), 'login');
    assert.equal(requestFailureAction(0, { opaqueRedirect: true }), 'login');
    assert.equal(requestFailureAction(403, { body: '{"message":"Akses ditolak."}' }), 'verify-session');
});

test('validation stays on the usual path and other failures show a notice', () => {
    assert.equal(requestFailureAction(422, { body: '{"errors":{"nama":["Nama wajib diisi."]}}' }), 'ignore');
    for (const status of [0, 404, 422, 429, 500, 503]) {
        assert.equal(requestFailureAction(status), 'notice');
    }
});

test('Livewire failures suppress overlays and share one check for repeated forbidden responses', async (t) => {
    const calls = {};
    const notices = [];
    const redirects = [];
    let probes = 0;
    let prevented = 0;
    let sessionsEnded = 0;
    const storage = new Map();
    globalThis.document = { readyState: 'complete' };
    globalThis.sessionStorage = {
        getItem: (key) => storage.get(key) ?? null,
        removeItem: (key) => storage.delete(key),
        setItem: (key, value) => storage.set(key, value),
    };
    globalThis.window = {
        location: { href: 'https://koperasi.test/admin', replace: (url) => redirects.push(url) },
        Livewire: { interceptRequest: (register) => register({
            onError: (callback) => { calls.error = callback; },
            onFailure: (callback) => { calls.failure = callback; },
            onRedirect: (callback) => { calls.redirect = callback; },
            onSuccess: (callback) => { calls.success = callback; },
        }) },
    };
    t.after(() => {
        delete globalThis.window;
        delete globalThis.document;
        delete globalThis.sessionStorage;
    });

    const errors = createBackgroundRequestErrors({
        loginUrl: '/login',
        notify: (message) => notices.push(message),
        verifySession: async () => { probes++; },
        onSessionEnd: () => { sessionsEnded++; },
    });
    interceptLivewireFailures(errors);
    const fail = (status, body = '') => calls.error({ response: { status }, body, preventDefault: () => { prevented++; } });

    fail(422, '{"errors":{"nama":["Nama wajib diisi."]}}');
    assert.equal(prevented, 0);
    fail(500);
    fail(403);
    fail(403);
    await new Promise(setImmediate);
    fail(403);
    assert.equal(prevented, 4);
    assert.equal(probes, 1);
    assert.deepEqual(notices, ['Terjadi kendala, silakan coba lagi.']);
    assert.deepEqual(redirects, []);

    fail(419);
    fail(401);
    assert.equal(prevented, 6);
    assert.equal(sessionsEnded, 1);
    assert.deepEqual(redirects, ['https://koperasi.test/login?primkop_session=ended']);
});
