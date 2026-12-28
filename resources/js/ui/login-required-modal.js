import { closeModal, openModal } from '../lib/modal';

/**
 * Modal asking guests to log in before adding to the cart.
 */
export function initLoginRequiredModal() {
    const loginRequiredModal = document.querySelector('[data-login-required-modal]');
    const loginRequiredLink = loginRequiredModal?.querySelector('[data-login-required-link]');
    const eyebrow = loginRequiredModal?.querySelector('.login-required-eyebrow');
    const copy = loginRequiredModal?.querySelector('.login-required-copy');
    const defaults = { eyebrow: eyebrow?.textContent, copy: copy?.textContent };
    const showLoginRequiredModal = (payload = {}) => {
        if (!loginRequiredModal) {
            window.location.href = payload.login_url || '/login';
            return;
        }

        if (loginRequiredLink && payload.login_url) {
            loginRequiredLink.setAttribute('href', payload.login_url);
        }

        eyebrow.textContent = payload.eyebrow || defaults.eyebrow;
        copy.textContent = payload.copy || defaults.copy;
        openModal(loginRequiredModal);
    };

    loginRequiredModal?.querySelectorAll('[data-login-required-close]').forEach((button) => {
        button.addEventListener('click', () => closeModal(loginRequiredModal));
    });

    loginRequiredModal?.addEventListener('click', (event) => {
        if (event.target === loginRequiredModal) {
            closeModal(loginRequiredModal);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && loginRequiredModal && !loginRequiredModal.classList.contains('hidden')) {
            closeModal(loginRequiredModal);
        }
    });

    return showLoginRequiredModal;
}
