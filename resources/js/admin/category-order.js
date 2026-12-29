/**
 * Moves categories with form[data-category-move] without reloading. The row moves at once;
 * the server gets the steps one by one, in the same order.
 */
export function initCategoryOrder() {
    const list = document.querySelector('[data-category-list]');
    const status = document.querySelector('[data-category-order-status]');

    if (!list) {
        return;
    }

    let queue = Promise.resolve();
    let pending = 0;
    let failed = false;

    const siblingsOf = (row) => [...list.querySelectorAll(`[data-category-row][data-parent="${row.dataset.parent}"]`)];

    // A category travels with its subcategories, which are the deeper rows right after it.
    const blockOf = (row) => {
        const block = [row];

        while (Number(block.at(-1).nextElementSibling?.dataset.depth ?? -1) > Number(row.dataset.depth)) {
            block.push(block.at(-1).nextElementSibling);
        }

        return block;
    };

    const move = (row, direction) => {
        const siblings = siblingsOf(row);
        const from = siblings.indexOf(row);
        const last = siblings.length - 1;
        const to = { up: Math.max(0, from - 1), down: Math.min(last, from + 1), first: 0, last }[direction];

        // The others move around this row, so it keeps the keyboard focus.
        if (to < from) {
            blockOf(row).at(-1).after(...siblings.slice(to, from).flatMap(blockOf));
        } else if (to > from) {
            row.before(...siblings.slice(from + 1, to + 1).flatMap(blockOf));
        }

        siblingsOf(row).forEach((sibling, index) => {
            sibling.querySelector('button[value="up"]').disabled = index === 0;
            sibling.querySelector('button[value="down"]').disabled = index === last;
        });

        return { moved: to !== from, position: to + 1, total: last + 1 };
    };

    const send = async (url, body) => {
        const response = await fetch(url, { method: 'POST', body, headers: { Accept: 'application/json' } });

        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }
    };

    list.addEventListener('submit', (event) => {
        const form = event.target.closest('form[data-category-move]');

        if (!form || !event.submitter) {
            return;
        }

        event.preventDefault();

        if (failed) {
            return;
        }

        const button = event.submitter;
        const row = form.closest('[data-category-row]');
        const isStep = ['up', 'down'].includes(button.value);
        const top = button.getBoundingClientRect().top;
        const { moved, position, total } = move(row, button.value);
        const menu = form.closest('details');

        if (menu) {
            menu.open = false;
            menu.querySelector('summary').focus({ preventScroll: true });
        } else if (button.disabled) {
            form.querySelector('button:not(:disabled)')?.focus({ preventScroll: true });
        }

        if (!moved) {
            return;
        }

        if (isStep) {
            // Keeps the arrow under the pointer, to press it several times in a row.
            window.scrollBy({ top: button.getBoundingClientRect().top - top, behavior: 'instant' });
        }

        list.querySelectorAll('.is-moved').forEach((other) => other.classList.remove('is-moved'));
        row.classList.add('is-moved');

        const body = new FormData(form);
        body.set('direction', button.value);
        pending += 1;
        status.textContent = '· Guardando…';

        queue = queue
            .then(() => (failed ? null : send(form.action, body)))
            .then(() => {
                pending -= 1;

                if (pending === 0 && !failed) {
                    const name = row.querySelector('.category-list__link').textContent;
                    status.textContent = `· Guardado: ${name} quedó en el lugar ${position} de ${total}`;
                }
            })
            .catch(() => {
                pending -= 1;
                failed = true;
                status.textContent = '· No se guardó el orden. Recarga la página para ver cómo quedó.';
                status.classList.add('font-medium', 'text-red-700');
            });
    });

    window.addEventListener('beforeunload', (event) => {
        if (pending > 0) {
            event.preventDefault();
        }
    });
}
