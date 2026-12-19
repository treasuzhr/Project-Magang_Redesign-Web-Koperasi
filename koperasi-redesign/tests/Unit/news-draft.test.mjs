import assert from 'node:assert/strict';
import test from 'node:test';
import { attachNewsDraft } from '../../resources/js/filament/news-draft.js';

const key = 'primkop.admin.berita.v1.7.baru';

function openForm(storage, initialState = {}, draftKey = key) {
    const form = new EventTarget();
    const document = Object.assign(new EventTarget(), { visibilityState: 'visible' });
    const browser = Object.assign(new EventTarget(), { document, setTimeout, clearTimeout });
    const title = Object.assign(new EventTarget(), { value: initialState.judul ?? '' });
    let updateEditor;
    let editorContent;
    const editor = {
        on(event, callback) {
            assert.equal(event, 'update');
            updateEditor = callback;
        },
        getJSON: () => editorContent,
    };
    const editorField = { dataset: { richEditorKey: 'form.isi' } };
    form.querySelector = selector => ({
        '[data-news-draft-title]': title,
        '[data-news-draft-editor] [data-rich-editor-key]': editorField,
    })[selector];
    browser.Alpine = { $data: () => ({ getEditor: () => editor }) };
    const restore = new EventTarget();
    const discard = new EventTarget();
    const prompt = {
        dataset: { newsDraft: draftKey },
        hidden: true,
        closest: () => form,
        querySelector: (selector) => selector.includes('restore') ? restore : discard,
    };
    const state = structuredClone(initialState);
    let watch;
    const wire = {
        $el: new EventTarget(),
        $get: () => state,
        $set(path, value, live) {
            assert.equal(live, false);
            state[path.split('.')[1]] = value;
            watch();
        },
        async $commit() {
            state.slug = 'slug-otomatis';
            watch();
        },
        $watch(path, callback) {
            assert.equal(path, 'data');
            watch = callback;
        },
    };
    attachNewsDraft(prompt, wire, storage, browser);

    return {
        prompt, state, wire,
        edit(values) {
            Object.assign(state, values);
            watch();
        },
        typeTitle(value) {
            title.value = value;
            title.dispatchEvent(new Event('input'));
        },
        typeEditor(content) {
            editorContent = content;
            updateEditor({ editor });
        },
        hide(state = 'hidden') {
            document.visibilityState = state;
            document.dispatchEvent(new Event('visibilitychange'));
        },
        close: (event = 'pagehide') => browser.dispatchEvent(new Event(event)),
        restore: () => restore.dispatchEvent(new Event('click')),
        discard: () => discard.dispatchEvent(new Event('click')),
    };
}

function createStorage() {
    const values = new Map();
    return {
        getItem: (key) => values.get(key) ?? null,
        setItem: (key, value) => values.set(key, value),
        removeItem: (key) => values.delete(key),
    };
}

test('unsaved news reopens in the same browser and restores only the allowed form data', async () => {
    const storage = createStorage();
    const original = openForm(storage);
    const isi = { type: 'doc', content: [{ type: 'paragraph', content: [{ type: 'text', text: 'Isi draf' }] }] };
    original.edit({ judul: 'Judul draf', slug: 'slug-pilihan', isi, is_published: true, published_at: '2027-01-01 08:00:00', foto: ['upload-sementara'] });
    original.close();
    assert.deepEqual(JSON.parse(storage.getItem(key)), {
        judul: 'Judul draf', slug: 'slug-pilihan', isi, is_published: true, published_at: '2027-01-01 08:00:00',
    });

    assert.equal(openForm(storage, {}, 'primkop.admin.berita.v1.8.baru').prompt.hidden, true);
    assert.equal(openForm(storage, {}, 'primkop.admin.berita.v1.7.12').prompt.hidden, true);
    const reopened = openForm(storage, { foto: ['foto-tersimpan'] });
    assert.equal(reopened.prompt.hidden, false);
    reopened.restore();
    await Promise.resolve();
    assert.equal(reopened.prompt.hidden, true);
    assert.equal(reopened.state.judul, 'Judul draf');
    assert.equal(reopened.state.slug, 'slug-pilihan');
    assert.deepEqual(reopened.state.isi, isi);
    assert.deepEqual(reopened.state.foto, ['foto-tersimpan']);
    reopened.close();
    assert.notEqual(storage.getItem(key), null);

    reopened.wire.$el.dispatchEvent(new Event('berita-draft-saved'));
    reopened.close();
    assert.equal(storage.getItem(key), null);

    reopened.edit({ judul: 'Draf berikutnya' });
    reopened.close();
    assert.equal(JSON.parse(storage.getItem(key)).judul, 'Draf berikutnya');
});

test('discarding a draft leaves the loaded form intact and prevents rewriting it on close', () => {
    const storage = createStorage();
    storage.setItem(key, JSON.stringify({ judul: 'Draf lama' }));
    const form = openForm(storage, { judul: 'Judul server' });
    form.discard();
    form.close();
    assert.equal(form.prompt.hidden, true);
    assert.equal(form.state.judul, 'Judul server');
    assert.equal(storage.getItem(key), null);
});

test('reverting all edits removes the draft created by the current form', () => {
    const storage = createStorage();
    const form = openForm(storage, { judul: 'Judul server' });
    form.edit({ judul: 'Judul sementara' });
    form.close();
    assert.notEqual(storage.getItem(key), null);
    form.edit({ judul: 'Judul server' });
    form.close();
    assert.equal(storage.getItem(key), null);
});

test('a hidden tab persists Livewire-only changes, while a visible tab does not flush', () => {
    const storage = createStorage();
    const form = openForm(storage, { judul: null, isi: null });
    const isi = { type: 'doc', content: [{ type: 'paragraph', content: [{ type: 'text', text: 'Isi dari state' }] }] };
    form.edit({ judul: 'Judul dari state', isi });
    form.hide('visible');
    assert.equal(storage.getItem(key), null);

    form.hide();
    assert.deepEqual(JSON.parse(storage.getItem(key)), { judul: 'Judul dari state', isi });
    assert.equal(openForm(storage).prompt.hidden, false);
});

test('beforeunload persists unblurred title and formatted editor content before Livewire updates', () => {
    const storage = createStorage();
    const form = openForm(storage, { judul: null, isi: null });
    const isi = { type: 'doc', content: [{ type: 'heading', attrs: { level: 2 }, content: [{ type: 'text', text: 'Subjudul' }] }] };
    form.typeTitle('Judul belum blur');
    form.typeEditor(isi);
    assert.equal(form.state.isi, null);

    form.close('beforeunload');
    assert.deepEqual(JSON.parse(storage.getItem(key)), { judul: 'Judul belum blur', isi });
    assert.equal(openForm(storage).prompt.hidden, false);
});

test('initializing an untouched rich editor does not create a draft', () => {
    const storage = createStorage();
    const form = openForm(storage, { judul: null, isi: null });
    form.edit({ isi: { type: 'doc', content: [{ type: 'paragraph', content: [] }] } });
    form.close();
    assert.equal(storage.getItem(key), null);
});

test('an edit draft reopens only for its own account and article', () => {
    const storage = createStorage();
    const articleKey = 'primkop.admin.berita.v1.7.12';
    const form = openForm(storage, { judul: 'Judul awal' }, articleKey);
    form.edit({ judul: 'Draf suntingan' });
    form.close();

    assert.equal(openForm(storage, { judul: 'Judul awal' }, articleKey).prompt.hidden, false);
    assert.equal(openForm(storage, {}, 'primkop.admin.berita.v1.7.13').prompt.hidden, true);
    assert.equal(openForm(storage, {}, 'primkop.admin.berita.v1.8.12').prompt.hidden, true);
    assert.equal(openForm(storage).prompt.hidden, true);
});
