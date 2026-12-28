import { formatAmountField, parseAmount } from '../lib/amount';

/**
 * Prices and stock edited in the row of the products list (form[data-quick-edit]).
 * Nothing is saved until "Guardar" or Enter; Escape goes back to the saved values.
 */
export function initQuickEdit() {
    const forms = Array.from(document.querySelectorAll('form[data-quick-edit]'));

    if (forms.length === 0) {
        return;
    }

    const editor = (form) => {
        const inputs = Array.from(form.querySelectorAll('input[inputmode="decimal"]'));
        const button = form.querySelector('[data-quick-save]');
        const message = form.querySelector('[data-quick-message]');
        const issue = form.closest('td')?.querySelector('[data-price-issue]');
        const isInactive = form.closest('tr')?.classList.contains('is-inactive');
        const saved = new Map(inputs.map((input) => [input, input.value]));
        const isChanged = (input) => parseAmount(input.value) !== parseAmount(saved.get(input));

        const say = (text, tone = '') => {
            message.textContent = text;
            message.className = `text-xs ${tone}`;
        };
        const refresh = () => {
            inputs.forEach((input) => input.classList.toggle('is-changed', isChanged(input)));
            button.hidden = ! inputs.some(isChanged);
        };

        inputs.forEach((input) => {
            input.addEventListener('focus', () => input.select());
            input.addEventListener('input', () => {
                say('');
                refresh();
            });
            input.addEventListener('blur', () => formatAmountField(input));
            input.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') {
                    inputs.forEach((field) => { field.value = saved.get(field); });
                    say('');
                    refresh();
                    input.blur();
                }
            });
        });

        form.addEventListener('submit', async (event) => {
            event.preventDefault();

            if (button.hidden || button.disabled) {
                return;
            }

            inputs.forEach(formatAmountField);
            const data = new FormData(form);
            const sent = new Map(inputs.map((input) => [input, input.value]));
            button.disabled = true;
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

                sent.forEach((value, input) => saved.set(input, value));
                say(payload.message, 'font-medium text-emerald-700');

                if (issue) {
                    issue.textContent = payload.issue || '';
                    issue.hidden = ! payload.issue || isInactive;
                }
            } catch (error) {
                say(error.message && ! (error instanceof TypeError) ? error.message : 'No se pudo guardar. Recarga la página e intenta de nuevo.', 'font-medium text-red-700');
            } finally {
                button.disabled = false;
                refresh();
            }
        });

        return () => inputs.some(isChanged);
    };

    const hasChanges = forms.map(editor);

    window.addEventListener('beforeunload', (event) => {
        if (hasChanges.some((isPending) => isPending())) {
            event.preventDefault();
        }
    });
}
