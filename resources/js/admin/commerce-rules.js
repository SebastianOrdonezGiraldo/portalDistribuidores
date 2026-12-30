import { formatAmount, formatAmountField, parseAmount } from '../lib/amount';

/**
 * Commercial rules form (form[data-commerce-rules]): every rule says in one sentence what
 * customers get, and the confirmation lists only what is about to change.
 */
export function initCommerceRules() {
    const form = document.querySelector('form[data-commerce-rules]');

    if (! form) {
        return;
    }

    const save = form.querySelector('[data-commerce-save]');
    const basis = form.querySelector('[data-rule-basis]');
    const money = (value) => `$${formatAmount(value)}`;

    const rules = Array.from(form.querySelectorAll('[data-commerce-rule]')).map((element) => {
        const enabled = element.querySelector('[data-rule-enabled]');
        const input = element.querySelector('[data-rule-amount]');
        const { dataset } = element;
        const savedAmount = Number(dataset.savedAmount);
        const value = (isOn, amount) => (isOn ? dataset.valueOn.replace(':monto', money(amount)) : dataset.valueOff);

        return {
            element,
            enabled,
            input,
            savedAmount,
            savedEnabled: dataset.savedEnabled === '1',
            before: value(dataset.savedEnabled === '1', savedAmount),
            after: () => value(enabled.checked, parseAmount(input.value) ?? input.value),
        };
    });

    const changes = () => {
        const lines = [];
        const scopes = new Set();

        rules.forEach(({ element, enabled, input, savedAmount, before, after }) => {
            const amount = parseAmount(input.value);

            if (before !== after()) {
                lines.push(`${element.dataset.commerceRule}: ${before} → ${after()}`);
                scopes.add(element.dataset.scope);

                if (enabled.checked && amount !== null && (amount < savedAmount / 2 || amount > savedAmount * 2)) {
                    lines.push(`Revisa ese monto: el anterior era ${money(savedAmount)}.`);
                }
            }

            if (basis && element.contains(basis) && enabled.checked && basis.value !== basis.dataset.saved) {
                lines.push(`El pedido se suma ${basis.selectedOptions[0].textContent.trim()}`);
                scopes.add(element.dataset.scope);
            }
        });

        return lines.length === 0 ? [] : [...lines, '', ...scopes, 'Los carritos abiertos se recalculan.'];
    };

    const refresh = () => {
        rules.forEach(({ element, enabled, input }) => {
            const amount = parseAmount(input.value);

            element.querySelectorAll('[data-rule-on]').forEach((part) => { part.hidden = ! enabled.checked; });
            element.querySelector('[data-rule-sentence]').textContent = enabled.checked
                ? element.dataset.sentenceOn.replace(':monto', amount === null ? '…' : money(amount))
                : element.dataset.sentenceOff;
        });

        const lines = changes();
        save.disabled = lines.length === 0;
        form.dataset.confirm = lines.join('\n');
    };

    rules.forEach(({ enabled, input, savedAmount }) => {
        input.addEventListener('blur', () => formatAmountField(input));
        enabled.addEventListener('change', () => {
            // A hidden empty amount would block the form without saying why.
            if (! enabled.checked && parseAmount(input.value) === null) {
                input.value = formatAmount(savedAmount);
            }
        });
    });

    form.addEventListener('input', refresh);
    form.addEventListener('change', refresh);
    refresh();
}
