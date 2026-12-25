import { mountAdminQueueNotices } from './admin-queue-notices.js';
import { createBackgroundRequestErrors, interceptLivewireFailures } from '../modules/background-request-errors.js';

const settings = document.getElementById('admin-queue-config')?.dataset;

if (settings) {
    const targets = '[data-admin-queue-target]';
    const echoOptions = JSON.parse(settings.echo);
    const links = {
        orders: settings.ordersUrl,
        withdrawals: settings.withdrawalsUrl,
        loans: settings.loansUrl,
    };
    const addNotice = mountAdminQueueNotices(
        document.getElementById('admin-queue-notices'),
        document.getElementById('admin-queue-notice'),
        links,
        targets,
    );
    const pending = new Set();
    const refreshing = new Set();
    const requests = new Map();
    let echo;
    let subscribed = false;
    let expired = false;
    let sessionCheck;

    const errors = createBackgroundRequestErrors({
        loginUrl: settings.loginUrl,
        debug: settings.requestDebug === '1',
        notify: (message) => new window.FilamentNotification().title(message).warning().send(),
        verifySession: () => checkSession(),
        onSessionEnd: () => {
            expired = true;
            echo?.disconnect();
        },
    });

    const checkSession = (probe = false) => {
        if (expired) return Promise.resolve(false);

        const url = new URL(settings.sessionUrl, window.location.origin);
        if (probe) url.searchParams.set('probe', '1');

        sessionCheck ??= fetch(url, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            redirect: 'manual',
            cache: 'no-store',
        }).then(async (response) => {
            if (!response.ok) await errors.reportResponse(response, true);

            if (probe && response.headers.get('X-Admin-Reverb-Ready') === '1') connect();

            return response.status === 204;
        }).catch((error) => {
            errors.report(0, { error });
            return false;
        }).finally(() => {
            sessionCheck = undefined;
        });

        return sessionCheck;
    };

    const markTargets = (type) => {
        document.querySelectorAll(targets).forEach((marker) => {
            const target = marker.dataset.adminQueueTarget;
            if (!type || target === type || target === 'dashboard') pending.add(target);
        });
    };

    const editing = (root) =>
        document.querySelector('.fi-modal-open') ||
        (root.contains(document.activeElement) && document.activeElement?.matches('input, textarea, select, [contenteditable]'));

    const flush = () => {
        if (expired) return;

        document.querySelectorAll(targets).forEach((marker) => {
            const target = marker.dataset.adminQueueTarget;
            const root = marker.closest('[wire\\:id]');
            const id = root?.getAttribute('wire:id');
            if (!pending.has(target) || !id || refreshing.has(id) || requests.has(id) || editing(root)) return;

            const wire = window.Livewire?.find(id);
            const component = wire?.__instance;
            if (!wire || wire.mountedActions?.length || Object.keys(component.queuedUpdates ?? {}).length ||
                JSON.stringify(component.canonical) !== JSON.stringify(component.ephemeral)) return;

            pending.delete(target);
            refreshing.add(id);
            wire.$call('refreshAdminQueue').catch(() => pending.add(target)).finally(() => refreshing.delete(id));
        });
    };

    const registerLivewireHooks = () => {
        window.Livewire.interceptMessage(({ message, onFinish }) => {
            const { id } = message.component;
            requests.set(id, (requests.get(id) ?? 0) + 1);
            onFinish(() => {
                if (requests.get(id) === 1) requests.delete(id);
                else requests.set(id, requests.get(id) - 1);
            });
        });

        window.Livewire.hook('morph.updating', ({ el, component, skip }) => {
            if (el !== component.el || !refreshing.has(component.id) || !editing(el)) return;

            // Editing may have started after the read-only refresh was sent.
            const marker = el.matches(targets) ? el : el.querySelector(targets);
            if (marker) pending.add(marker.dataset.adminQueueTarget);
            skip();
        });
    };

    const connect = () => {
        if (echo || expired || !window.EchoFactory) return;

        // Filament exposes both Echo and Pusher. This connection only subscribes to the queue.
        const client = new window.EchoFactory(echoOptions);
        echo = client;
        const disconnect = () => {
            if (echo !== client) return;
            echo = undefined;
            subscribed = false;
            client.disconnect();
        };
        const channel = client.private(settings.channel);
        const connection = client.connector.pusher.connection;
        connection.bind('state_change', ({ current }) => {
            if (current !== 'connected') subscribed = false;
            if (['unavailable', 'disconnected', 'failed'].includes(current)) disconnect();
        });
        channel.error(disconnect);
        channel.subscribed(async () => {
            subscribed = true;
            if (!await checkSession()) return;
            markTargets();
            flush();
        });
        channel.listen('.queue.created', async ({ type, label }) => {
            if (!Object.hasOwn(links, type) || !await checkSession()) return;

            addNotice(type, label);

            markTargets(type);
            flush();
        });
    };

    interceptLivewireFailures(errors);
    if (window.Livewire) registerLivewireHooks();
    else document.addEventListener('livewire:init', registerLivewireHooks, { once: true });

    for (const event of ['modal-closed', 'focusout']) {
        window.addEventListener(event, () => setTimeout(flush, 0));
    }

    const poll = async () => {
        if (document.hidden || (!echoOptions && !document.querySelector(targets)) || !await checkSession(Boolean(echoOptions && !echo))) return;
        if (!subscribed) markTargets();
        flush();
    };

    if (echoOptions) poll();
    setInterval(poll, 15_000);
    document.addEventListener('visibilitychange', poll);
}
