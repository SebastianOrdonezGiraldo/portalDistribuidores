/**
 * Suggests the carrier from the first digit of the tracking number (data-shipping-fields).
 * A carrier typed by hand is never replaced.
 */
export function initShippingFields() {
    document.querySelectorAll('[data-shipping-fields]').forEach((fields) => {
        const tracking = fields.querySelector('[data-tracking-number]');
        const carrier = fields.querySelector('[data-shipping-carrier]');
        const carriers = JSON.parse(fields.dataset.carriers || '{}');
        const suggestion = () => carriers[tracking.value.trim().charAt(0)] || '';
        let lastSuggestion = suggestion();

        tracking.addEventListener('input', () => {
            const next = suggestion();
            if (carrier.value === '' || carrier.value === lastSuggestion) {
                carrier.value = next;
            }
            lastSuggestion = next;
        });
    });
}
