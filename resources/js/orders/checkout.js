/**
 * Checkout: collapsed delivery data, branch prefill and the quote/pay choice.
 * Everything is server-rendered; this only keeps the page in step with the form.
 */
export function initCheckout() {
    const form = document.querySelector('[data-checkout-form]');

    if (!form) {
        return;
    }

    const delivery = form.querySelector('[data-checkout-delivery]');
    const branchSelect = form.querySelector('[data-checkout-branch]');
    const payment = form.querySelector('[data-checkout-payment]');
    const confirmButton = form.querySelector('[data-checkout-confirm]');
    const field = (name) => form.elements.namedItem(name);

    const refreshDeliveryText = () => {
        delivery.querySelectorAll('[data-delivery-text]').forEach((node) => {
            const input = field(node.dataset.deliveryText);

            // The registered legal name and NIT are text only, without an input.
            if (input) {
                node.textContent = input.value;
            }
        });
    };

    const openDelivery = () => {
        delivery.open = true;
    };

    // An order is only sent with the button: Enter in a field must not create one.
    form.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && event.target instanceof HTMLInputElement) {
            event.preventDefault();
        }
    });

    // The browser cannot point at a field inside the collapsed block.
    delivery.addEventListener('invalid', openDelivery, true);
    delivery.addEventListener('input', refreshDeliveryText);

    branchSelect?.addEventListener('change', () => {
        const option = branchSelect.selectedOptions[0];

        if (!option?.value) {
            openDelivery();
            field('company_address').focus();
            return;
        }

        // All three together, so the address never keeps the previous branch's department.
        field('company_address').value = option.dataset.address || '';
        field('city').value = option.dataset.city || '';
        field('department').value = option.dataset.department || '';
        refreshDeliveryText();

        const missing = ['company_address', 'city', 'department'].find((name) => !field(name).value);

        if (missing) {
            openDelivery();
            field(missing).focus();
        }
    });

    ['company_address', 'city'].forEach((name) => {
        field(name).addEventListener('input', () => {
            if (branchSelect) {
                branchSelect.value = '';
            }
        });
    });

    const syncChoice = () => {
        const intent = form.querySelector('[name="checkout_intent"]:checked');

        if (!intent || !payment) {
            return;
        }

        const paying = intent.value === 'pay';
        const method = form.querySelector('[name="payment_method"]:checked')?.value;

        payment.hidden = !paying;
        payment.disabled = !paying;
        payment.querySelectorAll('[data-payment-details]').forEach((details) => {
            details.hidden = details.dataset.paymentDetails !== method;
        });

        // While sending, the button shows its own progress label.
        if (!confirmButton.disabled) {
            confirmButton.textContent = intent.dataset.submitLabel;
        }
    };

    form.addEventListener('change', (event) => {
        if (event.target.matches('[name="checkout_intent"], [name="payment_method"]')) {
            syncChoice();
        }
    });

    // The browser may restore a different choice when coming back to the page.
    window.addEventListener('pageshow', () => {
        syncChoice();
        refreshDeliveryText();
    });

    form.querySelector('[data-checkout-show-all]')?.addEventListener('click', (event) => {
        form.querySelectorAll('[data-checkout-extra-line]').forEach((line) => {
            line.hidden = false;
        });
        event.currentTarget.remove();
    });
}
