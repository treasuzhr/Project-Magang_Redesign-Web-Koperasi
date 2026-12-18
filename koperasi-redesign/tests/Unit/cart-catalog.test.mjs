import assert from 'node:assert/strict';
import test from 'node:test';
import { createCartCatalog } from '../../resources/js/modules/cart-catalog.js';

function response(ids) {
    return { products: ids.map(id => ({ id })), html: ids.join(',') };
}

test('cart reuses a recent catalog for the same IDs and refreshes after expiry or browser Back', async () => {
    let requests = 0;
    let time = 0;
    const load = createCartCatalog(async ids => {
        requests++;
        return response(ids);
    }, () => time);

    const original = await load([1, 2]);
    assert.strictEqual(await load([2, 1]), original);
    assert.equal(requests, 1);

    time = 15_000;
    const refreshed = await load([1, 2]);
    assert.notStrictEqual(refreshed, original);
    assert.strictEqual(await load([1, 2]), refreshed);
    assert.equal(requests, 2);

    assert.notStrictEqual(await load([1, 2], true), refreshed);
    assert.equal(requests, 3);
});

test('cart coalesces duplicate requests and reuses the result after removing unavailable IDs', async () => {
    let requests = 0;
    let deliver;
    const load = createCartCatalog(() => {
        requests++;
        return new Promise(resolve => { deliver = resolve; });
    });

    const first = load([1, 999]);
    assert.strictEqual(load([999, 1]), first);
    deliver(response([1]));

    const loaded = await first;
    assert.strictEqual(await load([1]), loaded);
    assert.equal(requests, 1);
});

test('different IDs cancel an obsolete request and failed responses can be retried', async () => {
    let requests = 0;
    const load = createCartCatalog(async (ids, signal) => {
        requests++;
        if (ids[0] === 1) {
            return new Promise((resolve, reject) => {
                signal.addEventListener('abort', () => reject(signal.reason), { once: true });
            });
        }
        if (requests === 2) throw new Error('request failed');
        return response(ids);
    });

    const obsolete = load([1]);
    const rejection = assert.rejects(obsolete, { name: 'AbortError' });
    await assert.rejects(load([2]), /request failed/);
    await rejection;
    assert.deepEqual(await load([2]), response([2]));
    assert.deepEqual(await load([]), response([]));
    assert.equal(requests, 3);
});
