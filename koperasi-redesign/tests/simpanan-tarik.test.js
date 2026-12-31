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
    const confirmSource = {};
    const source = Object.assign(new EventTarget(), {
        value: 'sukarela', selectedOptions: [{ label: 'Simpanan sukarela' }],
    });
    const dialog = {
        open: false,
        showModal() { this.open = true; },
        close() { this.open = false; },
    };
    const formElements = new Map([
        ['[data-withdrawal-amount]', amountInput],
        ['[data-withdrawal-source]', source],
        ['#withdrawal-amount-error', amountError],
        ['[data-withdrawal-confirm-amount]', confirmAmount],
        ['[data-withdrawal-confirm-source]', confirmSource],
        ['[data-withdrawal-dialog]', dialog],
    ]);
    const balances = { sukarela: '125000', sukarela_nabung: '100000' };
    const form = Object.assign(new EventTarget(), {
        querySelector(selector) {
            const balance = selector.match(/^\[data-balance-source="([a-z_]+)"\]$/);
            return balance ? { dataset: { availableBalance: balances[balance[1]] } }
                : formElements.get(selector) ?? new EventTarget();
        },
    });
    globalThis.document = { querySelector: () => form };
    globalThis.window = new EventTarget();
    globalThis.CSS = { escape: (value) => value };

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
        assert.equal(confirmSource.textContent, 'Simpanan sukarela');

        dialog.close();
        source.value = 'sukarela_nabung';
        source.dispatchEvent(new Event('change'));
        form.dispatchEvent(new Event('submit', { cancelable: true }));
        assert.equal(dialog.open, false);
        assert.equal(amountError.textContent, 'Jumlah melebihi saldo tersedia Rp 100.000.');
    } finally {
        delete globalThis.document;
        delete globalThis.window;
        delete globalThis.CSS;
    }
});
