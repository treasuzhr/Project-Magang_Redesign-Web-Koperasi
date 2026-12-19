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

function signature(data) {
    const fields = { ...data };
    const content = fields.isi;
    const nodes = content?.content;
    // Filament can initialize an untouched empty editor as a paragraph instead of null.
    const blankParagraph = Array.isArray(nodes) && nodes.length === 1
        && nodes[0]?.type === 'paragraph' && !nodes[0].content?.length;
    const emptyDocument = content?.type === 'doc' && (nodes == null || nodes.length === 0 || blankParagraph);
    if (content == null || content === '' || content === '<p></p>' || emptyDocument) {
        delete fields.isi;
    }
    return JSON.stringify(fields);
}

export function attachNewsDraft(prompt, wire, storage, browser) {
    const key = prompt.dataset.newsDraft;
    const form = prompt.closest('form');
    if (!form) {
        return;
    }

    const readState = () => snapshot(wire.$get('data') ?? {});
    const captured = new Map();
    let baseline = signature(readState());
    let pending;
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
        if (restoring) {
            return;
        }

        const fields = readState();
        for (const [field, update] of captured) {
            if (JSON.stringify(fields[field]) === update.previous) {
                fields[field] = update.value;
            } else {
                // Livewire has since synchronized the field or replaced it with a newer value.
                captured.delete(field);
            }
        }
        const state = JSON.stringify(fields);
        if (state === written) {
            return;
        }

        try {
            if (signature(fields) === baseline) {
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
        captured.clear();
        baseline = signature(readState());
        prompt.hidden = true;
        pending = undefined;
        written = undefined;
        try {
            storage.removeItem(key);
        } catch {
            // Storage can be unavailable.
        }
    }

    function schedule() {
        browser.clearTimeout(timer);
        timer = browser.setTimeout(flush, 250);
    }

    function capture(field, value) {
        captured.set(field, { previous: JSON.stringify(readState()[field]), value });
        schedule();
    }

    const title = form.querySelector('[data-news-draft-title]');
    title?.addEventListener('input', () => capture('judul', title.value));

    const editorField = form.querySelector('[data-news-draft-editor] [data-rich-editor-key]');
    if (editorField) {
        const connectEditor = () => {
            const editor = browser.Alpine?.$data(editorField)?.getEditor?.();
            if (!editor) {
                return false;
            }
            editor.on('update', ({ editor }) => capture('isi', editor.getJSON()));
            return true;
        };
        if (!connectEditor()) {
            const loaded = `schema-component-${wire.$id}-${editorField.dataset.richEditorKey}-loaded`;
            browser.addEventListener(loaded, connectEditor, { once: true });
        }
    }

    wire.$watch('data', schedule);
    browser.document.addEventListener('visibilitychange', () => {
        if (browser.document.visibilityState === 'hidden') {
            flush();
        }
    });
    browser.addEventListener('pagehide', flush);
    browser.addEventListener('beforeunload', flush);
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
        captured.clear();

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
