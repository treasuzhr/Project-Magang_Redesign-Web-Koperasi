import assert from 'node:assert/strict';
import test from 'node:test';
import { attachNewsDraft } from '../../resources/js/filament/news-draft.js';

const key = 'primkop.admin.berita.v1.7.baru';

function openForm(storage, initialState = {}, draftKey = key) {
    const form = new EventTarget();
    const browser = Object.assign(new EventTarget(), { setTimeout, clearTimeout });
    const restore = new EventTarget();
    const discard = new EventTarget();
    const prompt = {
        dataset: { newsDraft: draftKey },
        hidden: true,
        closest: () => form,
        contains: () => false,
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
            form.dispatchEvent(new Event('input'));
            Object.assign(state, values);
            watch();
        },
        close: () => browser.dispatchEvent(new Event('pagehide')),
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
