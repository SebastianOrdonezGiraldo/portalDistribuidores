/**
 * Amounts as people write them here ("45.000", "$1.250.000", "45.000,50").
 * Same rules as App\Modules\Shared\Support\NumberInput.
 */
export function parseAmount(value) {
    let text = String(value ?? '').replace(/[\s\u00A0\u202F$]+|COP/gi, '');

    if (/^-?[1-9]\d{0,2}(?:\.\d{3})+(?:,\d+)?$/.test(text)) {
        text = text.replaceAll('.', '').replace(',', '.');
    } else if (/^-?[1-9]\d{0,2}(?:,\d{3})+(?:\.\d+)?$/.test(text)) {
        text = text.replaceAll(',', '');
    } else {
        text = text.replace(',', '.');
    }

    return /^-?\d+(?:\.\d+)?$/.test(text) ? Number(text) : null;
}

export function formatAmount(value) {
    return Number(value).toLocaleString('es-CO', { maximumFractionDigits: 2, useGrouping: 'always' });
}

/** Shows an amount with thousands separators when leaving the field. */
export function formatAmountField(input) {
    const amount = parseAmount(input.value);

    if (amount !== null) {
        input.value = formatAmount(amount);
    }
}
