import assert from 'node:assert/strict';
import test from 'node:test';

test('invalid withdrawal amounts show field errors before confirmation', async () => {
    const attributes = new Map();
    const amountInput = Object.assign(new EventTarget(), {
        id: 'withdrawal-amount',
        value: '',
        classList: { toggle() {} },
        setAttribute: (name, value) => attributes.set(name, value),
        removeAttribute: (name) => attributes.delete(name),
        setSelectionRange() {},
        closest() { return null; },
        focus() { this.focused = true; },
    });
    const amountError = { id: 'withdrawal-amount-error', hidden: true };
    const confirmAmount = {};
    const dialog = {
        open: false,
        showModal() { this.open = true; },
        close() { this.open = false; },
    };
    const formElements = new Map([
        ['[data-withdrawal-amount]', amountInput],
        ['#withdrawal-amount-error', amountError],
        ['[data-withdrawal-confirm-amount]', confirmAmount],
        ['[data-withdrawal-dialog]', dialog],
    ]);
    let balanceRegion = { dataset: { availableBalance: '125000' } };
    const form = Object.assign(new EventTarget(), {
        closest: () => ({ querySelector: () => balanceRegion }),
        querySelector: (selector) => formElements.get(selector) ?? new EventTarget(),
    });
    globalThis.document = { querySelector: () => form };
    globalThis.window = new EventTarget();

    try {
        await import('../resources/js/modules/simpanan-tarik.js');

        for (const [amount, message] of [
            ['', 'Jumlah penarikan wajib diisi.'],
            ['0', 'Jumlah penarikan harus lebih dari Rp 0.'],
            ['125.001', 'Jumlah melebihi saldo tersedia Rp 125.000.'],
        ]) {
            amountInput.value = amount;
            const submit = new Event('submit', { cancelable: true });
            form.dispatchEvent(submit);

            assert.equal(submit.defaultPrevented, true);
            assert.equal(dialog.open, false);
            assert.equal(amountError.hidden, false);
            assert.equal(amountError.textContent, message);
            assert.equal(amountInput.focused, true);
            assert.equal(attributes.get('aria-invalid'), 'true');
            assert.match(attributes.get('aria-describedby'), /withdrawal-amount-error/);
        }

        amountInput.value = '125.000';
        amountInput.dispatchEvent(new Event('input'));
        assert.equal(amountError.hidden, true);
        assert.equal(attributes.has('aria-invalid'), false);

        form.dispatchEvent(new Event('submit', { cancelable: true }));
        assert.equal(dialog.open, true);
        assert.equal(confirmAmount.textContent, 'Rp 125.000');

        dialog.close();
        balanceRegion = { dataset: { availableBalance: '100000' } };
        form.dispatchEvent(new Event('submit', { cancelable: true }));
        assert.equal(dialog.open, false);
        assert.equal(amountError.textContent, 'Jumlah melebihi saldo tersedia Rp 100.000.');
    } finally {
        delete globalThis.document;
        delete globalThis.window;
    }
});
