const form = document.querySelector('[data-savings-withdrawal-form]');

if (form) {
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
    let confirmed = false;

    const getDigits = (value) => value.replace(/\D/g, '').replace(/^0+(?=\d)/, '');
    const formatDigits = (value) => getDigits(value).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const readBalance = () => document.querySelector('[data-count-up]')?.dataset.countUp ?? '0';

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

    amountInput.addEventListener('input', formatInput);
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
        amountInput.classList.remove('is-invalid');
        amountInput.removeAttribute('aria-invalid');
        if (amountError) amountError.hidden = true;
        if (amountInput.hasAttribute('aria-describedby')) {
            amountInput.setAttribute('aria-describedby', 'withdrawal-amount-help');
        }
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
        const rawValue = amountInput.value;
        const isGroupedAmount = /^[0-9]{1,3}(?:\.[0-9]{3})+$/.test(rawValue);
        const digits = isGroupedAmount ? rawValue.replace(/\./g, '') : rawValue;
        confirmAmount.textContent = `Rp ${digits || '0'}`;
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
