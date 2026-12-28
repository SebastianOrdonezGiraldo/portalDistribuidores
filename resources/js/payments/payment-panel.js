/**
 * Copy buttons and time left on the payment steps of a pay order.
 */
async function copyText(value) {
    if (navigator.clipboard && window.isSecureContext) {
        await navigator.clipboard.writeText(value);
        return;
    }

    const field = document.createElement('textarea');
    field.value = value;
    field.style.position = 'fixed';
    field.style.opacity = '0';
    document.body.appendChild(field);
    field.select();
    const copied = document.execCommand('copy');
    field.remove();

    if (!copied) {
        throw new Error('copy failed');
    }
}

function initCopyButtons(panel) {
    const status = panel.querySelector('[data-payment-copy-status]');

    panel.querySelectorAll('[data-payment-copy]').forEach((button) => {
        const label = button.textContent;
        let timer = null;

        button.addEventListener('click', async () => {
            let result = 'Copiado';

            try {
                await copyText(button.dataset.paymentCopy);
            } catch (error) {
                result = 'No se copió';
            }

            button.textContent = result;
            if (status) {
                status.textContent = result;
            }

            window.clearTimeout(timer);
            timer = window.setTimeout(() => {
                button.textContent = label;
                if (status) {
                    status.textContent = '';
                }
            }, 2000);
        });
    });
}

function initCountdown(panel) {
    const box = panel.querySelector('[data-payment-countdown]');
    const timeLeft = box?.querySelector('[data-payment-time-left]');

    if (!timeLeft) {
        return;
    }

    // Seconds come from the server, so a wrong clock on the device does not matter.
    const endsAt = Date.now() + Number(box.dataset.paymentCountdown) * 1000;
    let timer = null;

    const render = () => {
        const seconds = Math.round((endsAt - Date.now()) / 1000);

        if (seconds <= 0) {
            window.clearInterval(timer);
            box.textContent = 'El plazo ya venció. Si alcanzaste a pagar, sube el comprobante ahora.';
            return;
        }

        timeLeft.textContent = seconds > 60 ? `Quedan ${Math.ceil(seconds / 60)} min` : 'Queda menos de 1 min';
    };

    timer = window.setInterval(render, 5000);
    document.addEventListener('visibilitychange', render);
    render();
}

export function initPaymentPanel() {
    document.querySelectorAll('[data-payment-panel]').forEach((panel) => {
        initCopyButtons(panel);
        initCountdown(panel);
    });
}
