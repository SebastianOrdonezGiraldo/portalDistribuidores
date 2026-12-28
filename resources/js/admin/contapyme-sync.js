/** Enables the "Sincronizar stock ContaPyme" button again when the running sync should be over. */
export function initContaPymeSync() {
    const form = document.querySelector('[data-contapyme-sync-form]');
    const button = form?.querySelector('[data-contapyme-sync-button]');
    const feedback = form?.querySelector('[data-contapyme-sync-feedback]');
    const availableAt = Date.parse(form?.dataset.contapymeAvailableAt || '');

    if (! button || Number.isNaN(availableAt)) {
        return;
    }

    const refresh = () => {
        const seconds = Math.max(0, Math.ceil((availableAt - Date.now()) / 1000));

        if (seconds > 0) {
            if (feedback) {
                feedback.textContent = `Podrás sincronizar de nuevo en ${seconds < 60 ? `${seconds} s` : `${Math.ceil(seconds / 60)} min`}.`;
            }

            return;
        }

        window.clearInterval(timer);
        button.disabled = false;
        button.textContent = 'Sincronizar stock ContaPyme';

        if (feedback) {
            feedback.textContent = '';
        }
    };

    const timer = window.setInterval(refresh, 1000);
    refresh();
}
