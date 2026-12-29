import test from 'node:test';
import assert from 'node:assert/strict';
import { CART_KEY, canUseCart, decodeCart, initCartSession, readCart, saveCart, subscribeCart } from '../../resources/js/modules/cart-store.js';
globalThis.window = new EventTarget();
globalThis.document = Object.assign(new EventTarget(), { documentElement: { dataset: { memberCart: 'active' } } });
const storage = new Map();
globalThis.localStorage = { getItem: key => storage.get(key) ?? null, setItem: (key, value) => storage.set(key, value), removeItem: key => storage.delete(key) };
test('legacy slugs, invalid ids and quantities are ignored', () => {
    assert.equal(decodeCart('{broken').size, 0);
    assert.equal(decodeCart(JSON.stringify([{ id: 'slug-lama', name: 'Lama', price: 5, quantity: 2 }])).size, 0);
    for (const qty of [-1, 0, 1.5, 100, '2']) assert.equal(decodeCart(JSON.stringify([{ id: 1, qty }])).size, 0);
});
test('only numeric id and qty are persisted and legacy metadata is stripped', () => {
    saveCart(new Map([[1, { qty: 2, name: 'Hapus', price: 10 }]]));
    assert.deepEqual(JSON.parse(storage.get(CART_KEY)), [{ id: 1, qty: 2 }]);
    const copy = readCart(); copy.get(1).qty = 9; assert.equal(readCart().get(1).qty, 2);
    storage.set(CART_KEY, JSON.stringify([{ id: 'slug', quantity: 5 }, { id: 2, qty: 3, price: 100 }]));
    assert.equal(readCart().size, 1); assert.deepEqual(JSON.parse(storage.get(CART_KEY)), [{ id: 2, qty: 3 }]);
});
test('subscriptions can be removed and storage failure preserves in-memory state', () => {
    let calls = 0; const stop = subscribeCart(() => calls++); saveCart(new Map()); stop(); saveCart(new Map()); assert.equal(calls, 1);
    const original = globalThis.localStorage;
    globalThis.localStorage = { getItem() { throw Error('blocked'); }, setItem() { throw Error('blocked'); } };
    assert.equal(saveCart(new Map([[1, { qty: 2 }]])), false); assert.equal(readCart().get(1).qty, 2);
    globalThis.localStorage = original;
});

test('a guest cannot read or write a previous cart and initialization deletes its storage key', () => {
    document.documentElement.dataset.memberCart = 'inactive';
    storage.set(CART_KEY, JSON.stringify([{ id: 1, qty: 2 }]));
    storage.set('unrelated', 'keep');
    assert.equal(readCart().size, 0);
    assert.equal(saveCart(new Map([[2, { qty: 1 }]])), false);
    initCartSession();
    assert.equal(storage.has(CART_KEY), false);
    assert.equal(storage.get('unrelated'), 'keep');
});

test('leaving a member page hides cart state and browser Back requests a fresh page', () => {
    document.documentElement.dataset.memberCart = 'active';
    let reloads = 0;
    window.location = { reload: () => reloads++ };
    initCartSession();
    saveCart(new Map([[9, { qty: 3 }]]));

    window.dispatchEvent(new Event('pagehide'));
    assert.equal(canUseCart(), false);
    assert.equal(readCart().size, 0);
    assert.equal(storage.has(CART_KEY), true);
    window.dispatchEvent(Object.assign(new Event('pageshow'), { persisted: false }));
    assert.equal(reloads, 0);
    window.dispatchEvent(Object.assign(new Event('pageshow'), { persisted: true }));
    assert.equal(reloads, 1);
});

test('submitting logout clears the cart and prevents pending writes on the old page', () => {
    document.documentElement.dataset.memberCart = 'active';
    saveCart(new Map([[1, { qty: 2 }]]));
    const logout = new Event('submit', { cancelable: true });
    Object.defineProperty(logout, 'target', { value: { matches: selector => selector === '[data-cart-logout]' } });

    document.dispatchEvent(logout);
    assert.equal(storage.has(CART_KEY), false);
    assert.equal(readCart().size, 0);
    assert.equal(saveCart(new Map([[1, { qty: 2 }]])), false);
});
