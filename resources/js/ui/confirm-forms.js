import { closeModal, openModal } from '../lib/modal';

/**
 * Confirmation modal for form[data-confirm] and loading state for form[data-loading-form].
 * The button is red only when the form, or the button that sends it, has data-confirm-danger.
 */
export function initConfirmAndLoadingForms() {
    const confirmModal = document.querySelector('[data-confirm-modal]');
    const confirmText = confirmModal?.querySelector('[data-confirm-text]');
    const confirmApprove = confirmModal?.querySelector('[data-confirm-approve]');
    const confirmCancel = confirmModal?.querySelector('[data-confirm-cancel]');
    const approveLabel = confirmApprove?.textContent.trim() || 'Confirmar';
    let pendingForm = null;

    // "Cancelar pedido" becomes "Sí, cancelar pedido", so nobody has to guess what each button does.
    const labelFor = (submitter) => {
        const text = submitter?.textContent.trim().replace(/\s+/g, ' ') || '';

        return text ? `Sí, ${text.charAt(0).toLowerCase()}${text.slice(1)}` : approveLabel;
    };

    const resetLoadingFormState = (form) => {
        delete form.dataset.formSubmitting;

        form.querySelectorAll('[data-loading-label]').forEach((button) => {
            if (button.dataset.originalLabel) {
                button.textContent = button.dataset.originalLabel;
                delete button.dataset.originalLabel;
            }

            button.disabled = false;
        });
    };

    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (form.dataset.confirmed === 'true') {
                form.dataset.confirmed = 'false';
                return;
            }

            // Forms that only sometimes need it leave the text empty the rest of the time.
            if (form.dataset.confirm === '') {
                return;
            }

            event.preventDefault();
            pendingForm = form;

            if (confirmText) {
                confirmText.textContent = form.dataset.confirm || 'Confirmar acci\u00f3n';
            }

            if (confirmApprove) {
                const isDanger = 'confirmDanger' in form.dataset || 'confirmDanger' in (event.submitter?.dataset ?? {});
                confirmApprove.textContent = labelFor(event.submitter);
                confirmApprove.classList.toggle('btn-danger', isDanger);
                confirmApprove.classList.toggle('btn-primary', !isDanger);
            }

            openModal(confirmModal);
        });
    });

    confirmApprove?.addEventListener('click', () => {
        if (!pendingForm) {
            closeModal(confirmModal);
            return;
        }

        const form = pendingForm;
        pendingForm = null;
        closeModal(confirmModal);
        resetLoadingFormState(form);
        form.dataset.confirmed = 'true';
        form.requestSubmit();
    });

    confirmCancel?.addEventListener('click', () => {
        if (pendingForm) {
            resetLoadingFormState(pendingForm);
        }

        pendingForm = null;
        closeModal(confirmModal);
    });

    confirmModal?.addEventListener('click', (event) => {
        if (event.target === confirmModal) {
            if (pendingForm) {
                resetLoadingFormState(pendingForm);
            }

            pendingForm = null;
            closeModal(confirmModal);
        }
    });

    document.querySelectorAll('form[data-loading-form]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (form.dataset.ajaxCart === 'true') {
                return;
            }

            // Another submit handler (e.g. data-confirm) may have cancelled this attempt.
            if (event.defaultPrevented) {
                return;
            }

            if (typeof form.codexBeforeSubmit === 'function' && form.codexBeforeSubmit(event) === false) {
                event.preventDefault();
                return;
            }

            if (form.dataset.formSubmitting === 'true') {
                event.preventDefault();
                return;
            }

            form.dataset.formSubmitting = 'true';

            form.querySelectorAll('[data-loading-label]').forEach((button) => {
                if (button.disabled) {
                    return;
                }

                button.dataset.originalLabel = button.textContent;
                button.textContent = button.dataset.loadingLabel || 'Procesando...';
                button.disabled = true;
            });
        });
    });
}
