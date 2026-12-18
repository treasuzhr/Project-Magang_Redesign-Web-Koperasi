const cancelButton = document.querySelector('[data-order-cancel-open]');

if (cancelButton) {
    const dialog = document.getElementById(cancelButton.getAttribute('aria-controls'));
    cancelButton.addEventListener('click', () => dialog.showModal());
}
