import '../css/cart.css';
import { createCartCatalog } from './modules/cart-catalog.js';
import { canUseCart, readCart, saveCart, subscribeCart, MAX_ITEMS, MAX_QUANTITY } from './modules/cart-store.js';

function queuedProduct(page) {
    const id = Number(page.dataset.pendingProductId);
    const qty = Number(page.dataset.pendingProductQuantity);
    if (!Number.isSafeInteger(id) || id < 1 || !Number.isInteger(qty) || qty < 1 || qty > MAX_QUANTITY) {
        return null;
    }
    return { id, qty };
}

const page = document.querySelector('[data-shopping-cart]');
if (page && canUseCart()) {
    const currency = new Intl.NumberFormat('id-ID');
    const money = value => `Rp ${currency.format(value)}`;
    const errorNotice = page.querySelector('[data-cart-error]');
    const defaultError = errorNotice.textContent;
    const loadCatalog = createCartCatalog(async (ids, signal) => {
        const url = new URL(page.dataset.productsUrl, location.origin);
        ids.forEach(id => url.searchParams.append('ids[]', id));
        const response = await fetch(url, { headers: { Accept: 'application/json' }, signal });
        if (!response.ok) throw Error('catalog');
        return response.json();
    });
    let revision = 0;
    let pendingProduct = queuedProduct(page);
    let pendingAdditionError = false;
    let updatingStorage = false;
    let renderedHtml;
    const render = async (refresh = false) => {
        if (!canUseCart()) return;

        const current = ++revision;
        const cart = readCart();
        const ids = [...cart.keys()];
        const addition = pendingProduct;
        if (addition && !cart.has(addition.id) && ids.length < MAX_ITEMS) ids.push(addition.id);
        const button = page.querySelector('[data-checkout-submit]');
        if (button) button.disabled = true;
        errorNotice.hidden = true;
        try {
            const data = await loadCatalog(ids, refresh);
            if (revision !== current || !canUseCart()) return;
            const available = new Map(data.products.map(product => [product.id, product.stock]));
            if (addition) {
                pendingProduct = null;
                pendingAdditionError = (available.get(addition.id) ?? 0) < (cart.get(addition.id)?.qty ?? 0) + addition.qty;
                if (!pendingAdditionError) {
                    const previous = cart.get(addition.id)?.qty ?? 0;
                    cart.set(addition.id, { qty: Math.min(MAX_QUANTITY, previous + addition.qty) });
                }
            }
            const cleaned = new Map([...cart].filter(([id]) => available.has(id)));
            if (cleaned.size !== cart.size) {
                page.querySelector('[data-cart-status]').textContent = 'Produk yang tidak tersedia dihapus dari keranjang.';
            }
            if (cleaned.size !== cart.size || (addition && !pendingAdditionError)) {
                updatingStorage = true;
                try {
                    page.querySelector('[data-storage-notice]').hidden = saveCart(cleaned);
                } finally {
                    updatingStorage = false;
                }
            }
            if (renderedHtml !== data.html) {
                page.querySelector('[data-cart-items]').innerHTML = data.html;
                renderedHtml = data.html;
            }
            if (pendingAdditionError) {
                errorNotice.textContent = 'Produk pilihan belum dapat ditambahkan. Silakan coba kembali dari katalog.';
                errorNotice.hidden = false;
            }
            let total = 0;
            let count = 0;
            let exceedsStock = false;
            page.querySelectorAll('[data-cart-item]').forEach(row => {
                const id = Number(row.dataset.id);
                const qty = cleaned.get(id).qty;
                const stock = available.get(id);
                exceedsStock ||= qty > stock;
                row.querySelector('[data-cart-stock]').textContent = stock === 0 ? 'Stok habis' : "Stok tersedia " + stock;
                row.hidden = false;
                const subtotal = Number(row.dataset.price) * qty;
                count += qty; total += subtotal;
                row.querySelector('[data-cart-quantity]').textContent = qty;
                row.querySelector('[data-cart-subtotal]').textContent = money(subtotal);
                row.querySelector('[data-cart-change="1"]').disabled = qty >= Math.min(MAX_QUANTITY, stock);
            });
            page.querySelector('[data-cart-empty]').hidden = cleaned.size > 0;
            page.querySelector('[data-cart-filled]').hidden = cleaned.size === 0;
            page.querySelector('[data-cart-count]').textContent = `${cleaned.size} produk`;
            page.querySelector('[data-summary-count]').textContent = `${count} barang`;
            page.querySelector('[data-summary-subtotal]').textContent = money(total);
            page.querySelector('[data-cart-total]').textContent = money(total);
            const hidden = page.querySelector('[data-checkout-items]');
            if (hidden) {
                hidden.replaceChildren();
                [...cleaned].forEach(([id, { qty }], index) => {
                    for (const [key, value] of Object.entries({ id, qty })) {
                        const input = document.createElement('input'); input.type = 'hidden';
                        input.name = `items[${index}][${key}]`; input.value = value; hidden.append(input);
                    }
                });
            }
            if (exceedsStock) {
                errorNotice.textContent = 'Stok berubah. Kurangi jumlah atau hapus produk yang stoknya habis.';
                errorNotice.hidden = false;
            }
            if (button) button.disabled = !cleaned.size || exceedsStock;
        } catch (error) {
            if (error.name !== 'AbortError' && current === revision) {
                if (addition) {
                    pendingProduct = null;
                    pendingAdditionError = true;
                    return render();
                }
                errorNotice.textContent = defaultError;
                errorNotice.hidden = false;
            }
        } finally {
            if (current === revision) page.querySelector('[data-cart-loading]').hidden = true;
        }
    };
    page.addEventListener('click', event => {
        const control = event.target.closest('[data-cart-change], [data-cart-remove]');
        if (!control) return;
        const row = control.closest('[data-cart-item]'); const id = Number(row.dataset.id);
        const cart = readCart(); const item = cart.get(id); if (!item || control.disabled) return;
        const qty = control.hasAttribute('data-cart-remove') ? 0 : Math.max(0, Math.min(MAX_QUANTITY, item.qty + Number(control.dataset.cartChange)));
        if (qty) cart.set(id, { qty }); else cart.delete(id);
        page.querySelector('[data-storage-notice]').hidden = saveCart(cart);
    });
    page.querySelector('[data-checkout-form]')?.addEventListener('submit', () => {
        const button = page.querySelector('[data-checkout-submit]'); button.disabled = true; button.textContent = 'Mengirim...';
    });
    subscribeCart(event => {
        if (!updatingStorage && (event.type !== 'pageshow' || event.persisted)) {
            render(event.type === 'pageshow');
        }
    });
    render();
}
