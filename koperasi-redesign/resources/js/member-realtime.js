import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { createBackgroundRequestErrors, interceptLivewireFailures } from './modules/background-request-errors.js';
import { memberRealtimeNotice } from './modules/member-realtime-notices.js';
import '../css/member-realtime.css';

const portal = document.querySelector('[data-member-realtime]');

if (portal) {
    const config = portal.dataset;
    const echoOptions = JSON.parse(config.memberEcho);
    const regionSelector = '[data-member-region]';
    const revealSelector = '[data-reveal], .member-reveal, .member-animate, .member-animate-donut';
    const areas = {
        orders: ['order'],
        loans: ['loan'],
        savings: ['savings', 'withdrawal'],
        dashboard: ['savings', 'withdrawal'],
    };
    const regionSnapshot = (region) => {
        const snapshot = region.cloneNode(true);
        const stripReveal = (node) => node.classList.remove('is-in', 'is-visible', 'is-heading-visible');
        if (snapshot.matches(revealSelector)) stripReveal(snapshot);
        snapshot.querySelectorAll(revealSelector).forEach(stripReveal);
        snapshot.querySelectorAll('[data-count-up], [data-count-value]').forEach((node) => {
            node.textContent = node.dataset.countUp ?? node.dataset.countValue;
        });
        return snapshot.outerHTML;
    };
    const rendered = new Map([...portal.querySelectorAll(regionSelector)]
        .map((region) => [region.dataset.memberRegion, regionSnapshot(region)]));
    const pendingNotices = new Set();
    let echo;
    let subscribed = false;
    let expired = false;
    let pending = false;
    let pendingPoll = false;
    let refreshing = false;
    let sessionCheck;
    let noticeTimer;
    const toast = document.createElement('div');
    toast.className = 'member-realtime-notice';
    toast.setAttribute('role', 'status');
    document.body.append(toast);

    const showNotice = (message) => {
        clearTimeout(noticeTimer);
        const text = document.createElement('p');
        text.textContent = message;
        toast.replaceChildren(text);
        noticeTimer = setTimeout(() => toast.replaceChildren(), 8_000);
    };

    const errors = createBackgroundRequestErrors({
        loginUrl: config.loginUrl,
        debug: config.requestDebug === '1',
        notify: showNotice,
        verifySession: () => checkSession(),
        onSessionEnd: () => {
            expired = true;
            const client = echo;
            echo = undefined;
            subscribed = false;
            client?.disconnect();
        },
    });

    const checkSession = (probe = false) => {
        if (expired) return Promise.resolve({ valid: false });
        const url = new URL(config.memberSessionUrl, window.location.origin);
        if (probe) url.searchParams.set('probe', '1');
        sessionCheck ??= fetch(url, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin', redirect: 'manual', cache: 'no-store',
        }).then(async (response) => {
            if (!response.ok) await errors.reportResponse(response, true);
            return {
                valid: response.status === 204,
                reverbReady: response.headers.get('X-Admin-Reverb-Ready') === '1',
            };
        }).catch((error) => {
            errors.report(0, { error });
            return { valid: false };
        }).finally(() => { sessionCheck = undefined; });
        return sessionCheck;
    };

    const editing = () => portal.querySelector('dialog:modal') ||
        (document.hasFocus() && document.activeElement?.matches('input:not([type=hidden]), textarea, select, [contenteditable]:not([contenteditable=false])'));

    const applyRegions = (html) => {
        const fragment = new DOMParser().parseFromString(html, 'text/html');
        const incoming = new Map([...fragment.querySelectorAll(regionSelector)]
            .map((region) => [region.dataset.memberRegion, region]));
        let changed = false;

        portal.querySelectorAll(regionSelector).forEach((current) => {
            const name = current.dataset.memberRegion;
            const replacement = incoming.get(name);
            if (!replacement) return;
            const markup = regionSnapshot(replacement);
            if (rendered.get(name) === markup) return;

            const oldForm = current.querySelector('.member-table-controls--top');
            const newForm = replacement.querySelector('.member-table-controls--top');
            if (oldForm && newForm) newForm.replaceWith(oldForm);

            // Existing page-level reveal observers only know the initial DOM.
            const reveal = (node) => node.classList.add('is-in', 'is-visible');
            if (replacement.matches(revealSelector)) reveal(replacement);
            replacement.querySelectorAll(revealSelector).forEach(reveal);
            const oldScroll = current.querySelector('.member-table-wrap, .withdrawal-table-wrap');
            const scrollLeft = oldScroll?.scrollLeft ?? 0;
            current.replaceWith(replacement);
            const newScroll = replacement.querySelector('.member-table-wrap, .withdrawal-table-wrap');
            if (newScroll) newScroll.scrollLeft = scrollLeft;
            rendered.set(name, markup);
            changed = true;
        });
        return changed;
    };

    const refresh = async () => {
        if (!pending || refreshing || expired || editing()) return;
        refreshing = true;
        pending = false;
        const notices = [...pendingNotices];
        pendingNotices.clear();
        const fromPoll = pendingPoll;
        pendingPoll = false;
        let completed = false;

        try {
            const response = await fetch(window.location.href, {
                headers: { 'X-Member-Refresh': '1' },
                credentials: 'same-origin', redirect: 'manual', cache: 'no-store',
            });
            if (!response.ok) {
                await errors.reportResponse(response);
                return;
            }
            if (response.headers.get('X-Member-Refresh') !== '1') {
                errors.report(response.status);
                return;
            }
            errors.recovered();
            const html = await response.text();
            if (expired || editing()) return;

            const changed = applyRegions(html);
            if (notices.length) showNotice(notices.join(' '));
            else if (fromPoll && changed && !pendingNotices.size) showNotice('Data Anda diperbarui');
            completed = true;
        } catch (error) {
            // A later poll or event retries the failed request.
            errors.report(0, { error });
        } finally {
            refreshing = false;
            if (!completed && !expired) {
                notices.forEach((notice) => pendingNotices.add(notice));
                pendingPoll ||= fromPoll;
                pending = true;
            }
            if (completed && pending) refresh();
        }
    };

    const connect = () => {
        const client = new Echo({
            ...echoOptions, Pusher,
            authEndpoint: config.memberAuthUrl, csrfToken: config.memberCsrf,
        });
        echo = client;
        const disconnect = () => {
            if (echo !== client) return;
            echo = undefined;
            subscribed = false;
            client.disconnect();
        };
        const channel = client.private(config.memberChannel);
        client.connector.pusher.connection.bind('state_change', ({ current }) => {
            if (echo !== client) return;
            if (current !== 'connected') subscribed = false;
            if (['unavailable', 'disconnected', 'failed'].includes(current)) disconnect();
        });
        channel.error(disconnect);
        channel.subscribed(() => {
            subscribed = true;
            pending = true;
            refresh();
        });
        channel.listen('.data.changed', ({ type, id }) => {
            if (typeof type !== 'string' || !areas[config.memberRealtime].includes(type.split('.')[0])) return;
            if (config.memberRecord && Number(config.memberRecord) !== id) return;
            const notice = memberRealtimeNotice(type) ?? 'Data Anda diperbarui';
            pendingNotices.add(notice);
            pending = true;
            refresh();
        });
    };

    const poll = async () => {
        if (document.hidden || expired) return;
        if (echoOptions) {
            const { valid, reverbReady } = await checkSession(!echo);
            if (!valid) return;
            if (reverbReady && !echo) connect();
        }
        if (!subscribed) {
            pending = true;
            pendingPoll = true;
        }
        refresh();
    };

    interceptLivewireFailures(errors);
    portal.addEventListener('focusout', () => setTimeout(refresh, 0));
    portal.addEventListener('close', refresh, true);
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) return;
        pending = true;
        poll();
    });
    setInterval(poll, 20_000);
    if (echoOptions) poll();
}
