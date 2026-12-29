/**
 * Warns before leaving a form[data-unsaved-guard] with changes and shows its [data-unsaved-note].
 */
export function initUnsavedGuard() {
    document.querySelectorAll('form[data-unsaved-guard]').forEach((form) => {
        let hasChanges = false;

        const markDirty = () => {
            hasChanges = true;
            form.dataset.dirty = '1';
            form.querySelector('[data-unsaved-note]')?.removeAttribute('hidden');
        };

        form.addEventListener('input', markDirty);
        form.addEventListener('change', markDirty);
        form.addEventListener('submit', (event) => {
            // Waiting for a confirmation: nothing has been sent yet.
            if (!event.defaultPrevented) {
                hasChanges = false;
            }
        });

        window.addEventListener('beforeunload', (event) => {
            if (!hasChanges) {
                return;
            }

            event.preventDefault();
            event.returnValue = '';
        });
    });
}
