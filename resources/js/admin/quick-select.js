/**
 * Selects of a list that save as soon as they change (form[data-quick-select]).
 * If saving fails, the select goes back to its last saved value.
 */
export function initQuickSelect() {
    document.querySelectorAll('form[data-quick-select]').forEach((form) => {
        const select = form.querySelector('select');
        const message = form.querySelector('[data-quick-message]');
        let saved = select.value;

        const say = (text, tone) => {
            message.textContent = text;
            message.className = `text-xs ${tone}`;
        };

        form.addEventListener('submit', (event) => event.preventDefault());

        select.addEventListener('change', async () => {
            const data = new FormData(form);
            select.disabled = true;
            say('Guardando…', 'text-slate-500');

            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    body: data,
                });
                const payload = await response.json().catch(() => ({}));

                if (! response.ok) {
                    throw new Error(response.status === 422 ? payload.message : '');
                }

                saved = select.value;
                select.classList.remove('is-empty');
                say(payload.message, 'font-medium text-emerald-700');
            } catch (error) {
                select.value = saved;
                say(error.message && ! (error instanceof TypeError) ? error.message : 'No se pudo guardar. Recarga la página e intenta de nuevo.', 'font-medium text-red-700');
            } finally {
                select.disabled = false;
            }
        });
    });
}
