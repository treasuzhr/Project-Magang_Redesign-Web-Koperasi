const form = document.querySelector('[data-savings-withdrawal-form]');

if (form) {
    const sourceInput = form.querySelector('[data-withdrawal-source]');
    const amountInput = form.querySelector('[data-withdrawal-amount]');
    const amountError = form.querySelector('#withdrawal-amount-error');
    const fillButton = form.querySelector('[data-withdrawal-fill]');
    const resetButton = form.querySelector('[data-withdrawal-reset]');
    const submitButton = form.querySelector('[data-withdrawal-submit]');
    const submitLabel = form.querySelector('[data-withdrawal-submit-label]');
    const dialog = form.querySelector('[data-withdrawal-dialog]');
    const confirmButton = form.querySelector('[data-withdrawal-confirm]');
    const closeButton = form.querySelector('[data-withdrawal-close]');
    const confirmAmount = form.querySelector('[data-withdrawal-confirm-amount]');
    const confirmSource = form.querySelector('[data-withdrawal-confirm-source]');
    let confirmed = false;

    const getDigits = (value) => value.replace(/\D/g, '').replace(/^0+(?=\d)/, '');
    const formatDigits = (value) => getDigits(value).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const readBalance = () => form.querySelector(`[data-balance-source="${CSS.escape(sourceInput.value)}"]`).dataset.availableBalance;
    const helpId = `${amountInput.id}-help`;

    const showAmountError = (message) => {
        amountError.textContent = message;
        amountError.hidden = !message;
        amountInput.classList.toggle('is-invalid', Boolean(message));
        if (message) {
            amountInput.setAttribute('aria-invalid', 'true');
            amountInput.setAttribute('aria-describedby', `${helpId} ${amountError.id}`);
        } else {
            amountInput.removeAttribute('aria-invalid');
            amountInput.setAttribute('aria-describedby', helpId);
        }
    };

    const validateAmount = (digits) => {
        if (!digits) return 'Jumlah penarikan wajib diisi.';
        if (digits === '0') return 'Jumlah penarikan harus lebih dari Rp 0.';
        const balance = readBalance();
        if (BigInt(digits) <= BigInt(balance)) return '';
        return `Jumlah melebihi saldo tersedia Rp ${formatDigits(balance)}.`;
    };

    const cursorAfterDigits = (value, digitCount) => {
        if (digitCount === 0) return 0;
        let seenDigits = 0;
        for (let index = 0; index < value.length; index += 1) {
            if (/\d/.test(value[index])) seenDigits += 1;
            if (seenDigits === digitCount) return index + 1;
        }
        return value.length;
    };

    const formatInput = () => {
        const value = amountInput.value;
        const cursor = amountInput.selectionStart ?? value.length;
        const digitsBeforeCursor = value.slice(0, cursor).replace(/\D/g, '').length;
        const digits = getDigits(value);
        amountInput.value = formatDigits(digits);
        const nextCursor = cursorAfterDigits(amountInput.value, Math.min(digitsBeforeCursor, digits.length));
        amountInput.setSelectionRange(nextCursor, nextCursor);
    };

    sourceInput.addEventListener('change', () => showAmountError(''));

    amountInput.addEventListener('input', () => {
        formatInput();
        if (!amountError.hidden) showAmountError('');
    });
    amountInput.addEventListener('keydown', (event) => {
        if ((event.key !== 'Backspace' && event.key !== 'Delete')
            || amountInput.selectionStart !== amountInput.selectionEnd) return;

        const cursor = amountInput.selectionStart;
        const atSeparator = event.key === 'Backspace'
            ? amountInput.value[cursor - 1] === '.'
            : amountInput.value[cursor] === '.';
        if (!atSeparator) return;

        const digits = getDigits(amountInput.value);
        const digitIndex = amountInput.value.slice(0, cursor).replace(/\D/g, '').length;
        const removeIndex = event.key === 'Backspace' ? digitIndex - 1 : digitIndex;
        if (removeIndex < 0 || removeIndex >= digits.length) return;

        event.preventDefault();
        const nextDigits = `${digits.slice(0, removeIndex)}${digits.slice(removeIndex + 1)}`;
        amountInput.value = formatDigits(nextDigits);
        const nextDigitIndex = event.key === 'Backspace' ? removeIndex : digitIndex;
        const nextCursor = cursorAfterDigits(amountInput.value, Math.min(nextDigitIndex, nextDigits.length));
        amountInput.setSelectionRange(nextCursor, nextCursor);
        amountInput.dispatchEvent(new Event('input', { bubbles: true }));
    });

    formatInput();

    fillButton.addEventListener('click', () => {
        amountInput.value = formatDigits(readBalance());
        amountInput.dispatchEvent(new Event('input', { bubbles: true }));
        amountInput.focus();
    });

    resetButton.addEventListener('click', () => {
        amountInput.value = '';
        amountInput.dispatchEvent(new Event('input', { bubbles: true }));
        amountInput.focus();
    });

    form.addEventListener('submit', (event) => {
        if (confirmed) {
            submitButton.disabled = true;
            submitLabel.textContent = 'Memproses…';
            return;
        }

        event.preventDefault();
        const digits = getDigits(amountInput.value);
        const message = validateAmount(digits);
        showAmountError(message);
        if (message) {
            amountInput.focus();
            return;
        }

        confirmAmount.textContent = `Rp ${formatDigits(digits)}`;
        confirmSource.textContent = sourceInput.selectedOptions[0].label;
        dialog.showModal();
    });

    confirmButton.addEventListener('click', () => {
        confirmed = true;
        dialog.close();
        form.requestSubmit(submitButton);
    });

    closeButton.addEventListener('click', () => dialog.close());

    amountInput.closest('.loan-field')?.querySelector('[aria-invalid="true"]')?.focus({ preventScroll: true });

    window.addEventListener('pageshow', () => {
        confirmed = false;
        submitButton.disabled = false;
        submitLabel.textContent = 'Ajukan tarik';
    });
}
