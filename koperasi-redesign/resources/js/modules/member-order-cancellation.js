const orderDetail = document.querySelector('.member-order-detail');

orderDetail?.addEventListener('click', (event) => {
    const cancelButton = event.target.closest('[data-order-cancel-open]');
    if (!cancelButton) return;

    document.getElementById(cancelButton.getAttribute('aria-controls'))?.showModal();
});
