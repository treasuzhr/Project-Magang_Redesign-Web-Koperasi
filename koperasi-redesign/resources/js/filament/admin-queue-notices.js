const categories = {
    orders: 'Pesanan',
    withdrawals: 'Pengajuan tarik',
    loans: 'Pengajuan pinjaman',
};
const storageKey = 'primkop.admin.queue-notices';
const duration = 30_000;

export function createAdminQueueNotices(render, storage) {
    const entries = new Map();

    const update = () => {
        const notices = [...entries.keys()].reverse();
        try {
            if (notices.length) storage?.setItem(storageKey, JSON.stringify([...entries.keys()]));
            else storage?.removeItem(storageKey);
        } catch {
            // Notifications can still work on the current page when storage is unavailable.
        }
        if (notices.length <= 3) {
            render(notices.map((notice) => [notice]));
        } else {
            render([notices]);
        }
    };

    const dismiss = (notices) => {
        for (const notice of notices) {
            clearTimeout(entries.get(notice));
            entries.delete(notice);
        }
        update();
    };

    const schedule = (notice) => {
        entries.set(notice, setTimeout(() => dismiss([notice]), Math.max(0, notice.expiresAt - Date.now())));
    };

    const add = (type, label) => {
        schedule({ type, label, expiresAt: Date.now() + duration });
        update();
    };

    const pause = () => entries.forEach((timer) => clearTimeout(timer));

    const restore = (viewedType) => {
        let notices = [...entries.keys()];
        try {
            if (storage) {
                const saved = JSON.parse(storage.getItem(storageKey) ?? '[]');
                if (Array.isArray(saved)) notices = saved;
            }
        } catch {
            // Keep any in-memory notifications if storage cannot be read.
        }
        pause();
        entries.clear();
        const now = Date.now();
        for (const notice of notices) {
            if (notice && notice.type !== viewedType && Object.hasOwn(categories, notice.type) &&
                typeof notice.label === 'string' && Number.isFinite(notice.expiresAt) && notice.expiresAt > now) {
                schedule(notice);
            }
        }
        update();
    };

    return { add, dismiss, pause, restore };
}

export function mountAdminQueueNotices(container, template, links, targets) {
    let storage;
    try {
        storage = window.sessionStorage;
    } catch {
        // The current page can still show notifications without page-to-page storage.
    }
    const queue = createAdminQueueNotices((groups) => {
        const active = document.activeElement;
        const focusedType = container.contains(active) ? active.dataset.adminQueueLink : null;
        const cards = groups.map((notices) => {
            const card = template.content.firstElementChild.cloneNode(true);
            const summary = notices.length > 1;
            const byType = new Map();
            for (const notice of notices) {
                if (!byType.has(notice.type)) byType.set(notice.type, []);
                byType.get(notice.type).push(notice);
            }
            card.querySelector('[data-admin-queue-label]').textContent = summary
                ? `${notices.length} ${byType.has('orders') ? 'notifikasi' : 'pengajuan'} baru`
                : notices[0].label;
            const list = card.querySelector('[data-admin-queue-links]');

            for (const [type, matching] of byType) {
                const link = document.createElement('a');
                link.className = 'primkop-queue-notice-link';
                link.dataset.adminQueueLink = type;
                link.href = links[type];
                link.textContent = summary ? `${categories[type]} (${matching.length})` : 'Lihat daftar';
                link.addEventListener('click', () => queue.dismiss(matching));
                list.append(link);
            }

            card.querySelector('[data-admin-queue-close]').addEventListener('click', () => queue.dismiss(notices));
            return card;
        });

        container.replaceChildren(...cards);
        if (focusedType) container.querySelector(`[data-admin-queue-link="${focusedType}"]`)?.focus({ preventScroll: true });
    }, storage);

    const openList = () => queue.restore(document.querySelector(targets)?.dataset.adminQueueTarget);
    openList();
    window.addEventListener('pagehide', queue.pause);
    window.addEventListener('pageshow', ({ persisted }) => {
        if (persisted) openList();
    });

    return queue.add;
}
