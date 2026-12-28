/** Alpine data for the email code screen of the registration. */
export function registerVerificationCode(Alpine) {
    Alpine.data('verificationCode', () => ({
        boxes() {
            return [...this.$refs.digits.querySelectorAll('input')];
        },

        // Typing, pasting and the phone's code suggestion all end here.
        fill(from, text) {
            const boxes = this.boxes();
            const digits = text.replace(/\D/g, '');

            if (digits === '') {
                boxes[from].value = '';
            } else {
                [...digits].slice(0, boxes.length - from).forEach((digit, i) => {
                    boxes[from + i].value = digit;
                });
                boxes[Math.min(from + digits.length, boxes.length - 1)].focus();
            }

            const code = boxes.map((box) => box.value).join('');
            this.$refs.code.value = code;

            if (code.length === boxes.length) {
                this.$root.requestSubmit();
            }
        },

        move(event, index) {
            const boxes = this.boxes();
            const back = event.key === 'ArrowLeft' || (event.key === 'Backspace' && !event.target.value);

            if (back) {
                boxes[index - 1]?.focus();
            } else if (event.key === 'ArrowRight') {
                boxes[index + 1]?.focus();
            }
        },
    }));

    Alpine.data('resendCooldown', (seconds) => ({
        remaining: Math.max(0, Number(seconds) || 0),

        init() {
            const timer = window.setInterval(() => {
                this.remaining = Math.max(0, this.remaining - 1);
                if (this.remaining === 0) window.clearInterval(timer);
            }, 1000);
        },
    }));
}
