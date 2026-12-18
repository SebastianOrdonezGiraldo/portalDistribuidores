/**
 * Quantity steppers on product cards: buttons plus a typed value, kept within min/max.
 */
export function initCartQtyControlsOnPage() {
    document.querySelectorAll('.cart-qty-form').forEach((form) => {
        const input = form.querySelector('.cart-qty-value');
        const minusBtn = form.querySelector('.cart-qty-minus');
        const plusBtn = form.querySelector('.cart-qty-plus');

        if (!input || !minusBtn || !plusBtn) return;

        const min = Number(input.min) || 1;
        const max = Number(input.max) || Infinity;
        const getQty = () => parseInt(input.value, 10) || min;

        const setQty = (requested) => {
            const qty = Math.min(max, Math.max(min, requested));
            input.value = String(qty);
            minusBtn.disabled = qty <= min;
            plusBtn.disabled = qty >= max;
        };

        minusBtn.addEventListener('click', () => setQty(getQty() - 1));
        plusBtn.addEventListener('click', () => setQty(getQty() + 1));
        input.addEventListener('change', () => setQty(getQty()));
        input.addEventListener('focus', () => input.select());

        // Back to one after a successful add.
        form.addEventListener('cart:added', () => setQty(min));

        setQty(getQty());
    });
}
