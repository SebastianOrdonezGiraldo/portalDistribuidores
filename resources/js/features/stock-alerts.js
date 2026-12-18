import { closeModal, openModal } from '../lib/modal';

/**
 * "Avísame cuando haya": buttons on cards and the product page share one window.
 * Clicks are delegated because catalog pages load more cards without reloading.
 *
 * @param {{showLoginRequiredModal: Function, showInlineToast: Function}} deps
 */
export function initStockAlerts({ showLoginRequiredModal, showInlineToast }) {
    const modal = document.querySelector('[data-stock-alert-modal]');
    const form = modal?.querySelector('[data-stock-alert-form]');
    const submitButton = modal?.querySelector('[data-stock-alert-submit]');
    const errorText = modal?.querySelector('[data-stock-alert-error]');
    let currentButton = null;

    const request = async (method, button, body = new FormData()) => {
        body.set('product_id', button.dataset.productId);
        if (button.dataset.variantId) {
            body.set('variant_id', button.dataset.variantId);
        }
        body.set('_method', method);

        const response = await fetch(modal?.dataset.url || '/stock-alerts', {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body,
            credentials: 'same-origin',
        });

        return { response, payload: await response.json().catch(() => ({})) };
    };

    const setActive = (button, active) => {
        button.dataset.active = String(active);
        button.querySelector('[data-stock-alert-label]').textContent = active ? 'Te vamos a avisar' : 'Avísame cuando haya';
    };

    const showError = (message = '') => {
        errorText.textContent = message;
        errorText.classList.toggle('hidden', message === '');
    };

    const togglePhone = () => {
        const wantsWhatsapp = form.querySelector('[data-stock-alert-whatsapp]')?.checked ?? false;
        form.querySelector('[data-stock-alert-phone]')?.classList.toggle('hidden', !wantsWhatsapp);
    };

    const close = () => {
        closeModal(modal);
        currentButton?.focus();
        currentButton = null;
    };

    const open = (button) => {
        const active = button.dataset.active === 'true';
        currentButton = button;
        modal.querySelector('[data-stock-alert-product]').textContent = button.dataset.productName;
        modal.querySelector('[data-stock-alert-title]').textContent = active ? 'Tu aviso está activo' : 'Te avisamos cuando llegue';
        modal.querySelector('[data-stock-alert-intro]').textContent = active ? 'Te escribiremos apenas haya unidades de' : 'Elige cómo quieres enterarte de';
        modal.querySelector('[data-stock-alert-note]').classList.toggle('hidden', active);
        form.classList.toggle('hidden', active);
        submitButton.textContent = active ? 'Cancelar aviso' : 'Activar aviso';
        submitButton.className = `btn ${active ? 'btn-secondary' : 'btn-primary'} mt-4 w-full justify-center sm:mt-5`;
        showError();
        togglePhone();
        openModal(modal);
        submitButton.focus();
    };

    const submit = async () => {
        const button = currentButton;
        if (!button || submitButton.disabled) {
            return;
        }

        const wasActive = button.dataset.active === 'true';
        submitButton.disabled = true;
        showError();

        try {
            const { response, payload } = wasActive
                ? await request('DELETE', button)
                : await request('POST', button, new FormData(form));

            if (!response.ok) {
                // 419/401: the session ended while the page was open.
                throw new Error([401, 419].includes(response.status)
                    ? 'Tu sesión terminó. Actualiza la página e inicia sesión.'
                    : payload.message || 'No se pudo guardar. Intenta de nuevo.');
            }

            setActive(button, payload.active);
            rememberVariant(button);
            close();
            showInlineToast(payload.message, 'success');
        } catch (error) {
            showError(error instanceof TypeError ? 'No hay conexión. Intenta de nuevo.' : error.message);
        } finally {
            submitButton.disabled = false;
        }
    };

    document.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-stock-alert]');
        if (!button) {
            return;
        }

        event.preventDefault();
        if (modal) {
            open(button);
            return;
        }

        // Guest: the server remembers the product so login returns to it.
        const { payload } = await request('POST', button).catch(() => ({ payload: {} }));
        showLoginRequiredModal({
            ...payload,
            eyebrow: 'Aviso de disponibilidad',
            copy: 'Te llevamos al login y, al entrar, vuelves al producto para activar el aviso.',
        });
    });

    if (modal) {
        submitButton.addEventListener('click', submit);
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            submit();
        });
        form.addEventListener('change', (event) => {
            showError();
            togglePhone();
            if (event.target.matches('[data-stock-alert-whatsapp]') && event.target.checked) {
                // With a number already there, focusing would only open the phone keyboard.
                const phone = form.querySelector('[name="phone"]');
                if (phone.value === '') {
                    phone.focus();
                }
            }
        });
        form.querySelector('[name="phone"]')?.addEventListener('input', ({ target }) => {
            target.value = target.value.replace(/[^\d\s+]/g, '');
        });
        modal.querySelector('[data-stock-alert-close]').addEventListener('click', close);
        modal.addEventListener('click', (event) => {
            if (event.target === modal) {
                close();
            }
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !modal.classList.contains('hidden')) {
                close();
            }
        });
    }

    // Product page with options: the button replaces "Agregar" for sold-out ones.
    const variantSelect = document.querySelector('[data-variant-select]');
    const variantButton = document.querySelector('[data-stock-alert][data-follows-variant]');
    const activeVariants = new Set(JSON.parse(variantButton?.dataset.activeVariants || '[]').map(String));

    function rememberVariant(button) {
        if (button !== variantButton) {
            return;
        }
        activeVariants[button.dataset.active === 'true' ? 'add' : 'delete'](button.dataset.variantId);
    }

    if (variantSelect && variantButton) {
        const purchaseButton = variantButton.parentElement.querySelector('button[type="submit"]');
        const refresh = () => {
            const option = variantSelect.selectedOptions[0];
            const soldOut = Boolean(option?.value) && option.dataset.stock !== '' && Number(option.dataset.stock) < 1;

            variantButton.dataset.variantId = option?.value || '';
            setActive(variantButton, activeVariants.has(option?.value));
            variantButton.classList.toggle('hidden', !soldOut);
            purchaseButton?.classList.toggle('hidden', soldOut);
        };

        variantSelect.addEventListener('change', refresh);
        refresh();
    }
}
