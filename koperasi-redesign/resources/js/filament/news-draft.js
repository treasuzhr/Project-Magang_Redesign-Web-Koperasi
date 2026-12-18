const textFields = ['judul', 'ringkasan', 'slug', 'published_at'];

function snapshot(data) {
    const result = {};
    for (const key of textFields) {
        if (data[key] === null || typeof data[key] === 'string') {
            result[key] = data[key];
        }
    }
    if (typeof data.is_published === 'boolean') {
        result.is_published = data.is_published;
    }
    if (data.isi === null || typeof data.isi === 'string' || data.isi?.type === 'doc') {
        result.isi = data.isi;
    }

    return result;
}

export function attachNewsDraft(prompt, wire, storage, browser) {
    const key = prompt.dataset.newsDraft;
    const form = prompt.closest('form');
    if (!form) {
        return;
    }

    const current = () => JSON.stringify(snapshot(wire.$get('data') ?? {}));
    let baseline = current();
    let pending;
    let edited = false;
    let restoring = false;
    let timer;
    let written;

    try {
        const stored = JSON.parse(storage.getItem(key));
        if (stored && typeof stored === 'object') {
            pending = snapshot(stored);
            prompt.hidden = !Object.keys(pending).length;
        }
    } catch {
        // The form remains usable if browser storage is unavailable.
    }

    function flush() {
        browser.clearTimeout(timer);
        if (!edited || restoring) {
            return;
        }

        const state = current();
        if (state === written) {
            return;
        }

        try {
            if (state === baseline) {
                if (written !== undefined && storage.getItem(key) === written) {
                    storage.removeItem(key);
                    written = undefined;
                }
                return;
            }

            storage.setItem(key, state);
            written = state;
        } catch {
            // Storage can be restricted or full.
        }
    }

    function clear() {
        browser.clearTimeout(timer);
        baseline = current();
        edited = false;
        prompt.hidden = true;
        pending = undefined;
        written = undefined;
        try {
            storage.removeItem(key);
        } catch {
            // Storage can be unavailable.
        }
    }

    for (const eventName of ['input', 'change', 'pointerdown', 'keydown']) {
        form.addEventListener(eventName, (event) => {
            if (!prompt.contains(event.target)) {
                edited = true;
            }
        }, true);
    }

    wire.$watch('data', () => {
        if (!edited) {
            baseline = current();
            return;
        }

        browser.clearTimeout(timer);
        timer = browser.setTimeout(flush, 250);
    });
    browser.addEventListener('pagehide', flush);
    wire.$el.addEventListener('berita-draft-saved', clear);

    const restore = prompt.querySelector('[data-news-draft-restore]');
    const discard = prompt.querySelector('[data-news-draft-discard]');
    restore.addEventListener('click', async () => {
        if (!pending) {
            return;
        }

        const draft = pending;
        pending = undefined;
        prompt.hidden = true;
        restoring = true;

        const state = wire.$get('data');
        const fieldsToSync = ['judul', 'is_published'].filter(
            (field) => Object.hasOwn(draft, field) && draft[field] !== state[field],
        );
        try {
            if (fieldsToSync.length) {
                // Let Filament render the date field and generate the slug before restoring saved values.
                for (const field of fieldsToSync) {
                    wire.$set(`data.${field}`, draft[field], false);
                }
                await wire.$commit();
            }
        } catch {
            // The saved values can still be restored locally if synchronization fails.
        } finally {
            for (const [field, value] of Object.entries(draft)) {
                wire.$set(`data.${field}`, value, false);
            }
            restoring = false;
            edited = true;
        }
    });
    discard.addEventListener('click', clear);
}

function initializeNewsDraft() {
    const prompt = document.querySelector('[data-news-draft]');
    const root = prompt?.closest('[wire\\:id]');
    const wire = root && window.Livewire?.find(root.getAttribute('wire:id'));
    if (!wire || prompt.dataset.draftInitialized) {
        return;
    }

    prompt.dataset.draftInitialized = 'true';
    let storage;
    try {
        storage = window.localStorage;
    } catch {
        return;
    }
    attachNewsDraft(prompt, wire, storage, window);
}

if (typeof document !== 'undefined') {
    initializeNewsDraft();
    document.addEventListener('livewire:initialized', initializeNewsDraft, { once: true });
}
