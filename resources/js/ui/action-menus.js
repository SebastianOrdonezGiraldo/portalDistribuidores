/**
 * Close open <details data-action-menu> when clicking outside or pressing Escape.
 */
export function initActionMenus() {
    document.addEventListener('click', (event) => {
        document.querySelectorAll('details[data-action-menu][open]').forEach((details) => {
            if (!details.contains(event.target)) {
                details.open = false;
            }
        });
    });

    document.addEventListener('keydown', (event) => {
        const open = event.key === 'Escape' ? document.querySelector('details[data-action-menu][open]') : null;

        if (open) {
            open.open = false;
            open.querySelector('summary')?.focus();
        }
    });
}
