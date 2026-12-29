const formatter = new Intl.NumberFormat('es-CO');
const money = (value) => `$${formatter.format(Math.round(value))}`;
const normalize = (text) => String(text || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
const MAX_RESULTS = 8;

/**
 * Order edit form (data-order-edit): product search, lines and the total before and after.
 * The amounts are a preview; UpdateOrderAction calculates the real ones when saving.
 */
export function initOrderEdit() {
    const form = document.querySelector('[data-order-edit]');
    const dataElement = form?.querySelector('[data-order-edit-data]');

    if (!form || !dataElement) {
        return;
    }

    const { options, rule, added } = JSON.parse(dataElement.textContent);
    const catalog = options.map((option) => ({ ...option, search: normalize(`${option.sku} ${option.name} ${option.variant || ''}`) }));
    const lines = form.querySelector('[data-order-lines]');
    const template = form.querySelector('#new-item-template');
    const search = form.querySelector('[data-product-search]');
    const results = form.querySelector('[data-product-results]');
    const currentTotal = Number(form.dataset.currentTotal || 0);
    let nextIndex = 0;
    let matches = [];
    let active = 0;

    const allLines = () => Array.from(lines.querySelectorAll('[data-order-line]'));
    const qtyOf = (line) => Math.max(0, Math.floor(Number(line.querySelector('[data-line-qty]').value) || 0));

    const refresh = () => {
        const rows = allLines().map((line) => ({
            line,
            qty: qtyOf(line),
            gold: Number(line.dataset.gold),
            silver: Number(line.dataset.silver),
        }));
        const sum = (key) => rows.reduce((total, row) => total + row.qty * row[key], 0);
        // Same rule as GoldPricingEligibilityEvaluator: Oro prices apply from a minimum total.
        const price = rule.gold && sum(rule.basis) >= rule.threshold ? 'gold' : 'silver';

        rows.forEach(({ line, qty, ...row }) => {
            const removed = qty === 0;
            line.querySelector('[data-line-price]').textContent = money(row[price]);
            line.querySelector('[data-line-subtotal]').textContent = money(qty * row[price]);
            line.classList.toggle('is-removed', removed);

            if (!('newLine' in line.dataset)) {
                line.querySelector('[data-line-remove]').textContent = removed ? 'Deshacer' : 'Quitar';
            }

            const stock = line.querySelector('[data-new-line-stock]');
            if (stock && line.dataset.stock !== '') {
                stock.classList.toggle('text-rose-700', qty > Number(line.dataset.stock));
                stock.classList.toggle('font-semibold', qty > Number(line.dataset.stock));
            }
        });

        const total = sum(price);
        const difference = total - currentTotal;
        const changed = Math.abs(difference) >= 1;
        form.querySelector('[data-new-total]').textContent = money(total);
        form.querySelector('[data-total-label]').textContent = changed ? 'Total nuevo' : 'Total';
        form.querySelector('[data-total-change]').classList.toggle('hidden', !changed);
        form.querySelector('[data-total-difference]').textContent = `(${difference > 0 ? '+' : '−'}${money(Math.abs(difference))})`;
    };

    const addLine = (option, qty = 1) => {
        const existing = allLines().find((line) => line.dataset.ref === option.ref);

        if (existing) {
            const input = existing.querySelector('[data-line-qty]');
            if (qtyOf(existing) === 0) {
                input.value = existing.dataset.originalQty || 1;
            }
            refresh();
            return input;
        }

        const holder = document.createElement('div');
        holder.innerHTML = template.innerHTML.replaceAll('__INDEX__', String(nextIndex)).trim();
        nextIndex += 1;
        const line = holder.firstElementChild;
        const input = line.querySelector('[data-line-qty]');

        Object.assign(line.dataset, { ref: option.ref, gold: option.gold, silver: option.silver, stock: option.stock ?? '' });
        line.querySelector('[data-new-ref]').value = option.ref;
        line.querySelector('[data-new-name]').textContent = option.name;
        line.querySelector('[data-new-meta]').textContent = [option.sku, option.variant].filter(Boolean).join(' · ');
        line.querySelector('[data-new-line-stock]').textContent = stockText(option.stock);
        input.value = qty;
        input.setAttribute('aria-label', `Cantidad de ${option.name}`);
        // Next to the search box, where the person is looking.
        lines.prepend(line);
        refresh();
        return input;
    };

    const closeResults = () => {
        results.classList.add('hidden');
        search.setAttribute('aria-expanded', 'false');
        search.removeAttribute('aria-activedescendant');
    };

    const choose = (option) => {
        if (!(option.price > 0)) {
            return;
        }

        search.value = '';
        closeResults();
        const input = addLine(option);
        input.focus();
        input.select();
    };

    const markActive = () => {
        results.querySelectorAll('[role="option"]').forEach((item, index) => item.setAttribute('aria-selected', String(index === active)));
        search.setAttribute('aria-activedescendant', `order-product-${active}`);
    };

    const showResults = () => {
        const words = normalize(search.value).split(/\s+/).filter(Boolean);

        if (words.length === 0) {
            closeResults();
            return;
        }

        matches = catalog.filter((option) => words.every((word) => option.search.includes(word))).slice(0, MAX_RESULTS);
        active = 0;
        results.replaceChildren(...matches.map((option, index) => {
            const item = document.createElement('li');
            const name = document.createElement('span');
            const meta = document.createElement('span');
            item.id = `order-product-${index}`;
            item.setAttribute('role', 'option');
            name.className = 'font-medium text-slate-900';
            name.textContent = option.name;
            meta.className = 'text-xs text-slate-500';
            item.setAttribute('aria-disabled', String(!(option.price > 0)));
            meta.textContent = [option.sku, option.variant, option.price > 0 ? money(option.price) : 'Sin precio publicado: no se puede agregar', stockText(option.stock)].filter(Boolean).join(' · ');
            item.append(name, meta);
            // mousedown keeps the focus in the field until the product is chosen.
            item.addEventListener('mousedown', (event) => event.preventDefault());
            item.addEventListener('click', () => choose(option));
            return item;
        }));

        if (matches.length === 0) {
            const empty = document.createElement('li');
            empty.className = 'text-sm text-slate-600';
            empty.textContent = 'No hay productos activos con ese nombre o código.';
            results.append(empty);
        } else {
            markActive();
        }

        results.classList.remove('hidden');
        search.setAttribute('aria-expanded', 'true');
    };

    search.addEventListener('input', showResults);
    search.addEventListener('blur', closeResults);
    search.addEventListener('keydown', (event) => {
        const open = !results.classList.contains('hidden');

        if (event.key === 'Enter') {
            // Never sends the whole form from the search box.
            event.preventDefault();
            if (open && matches[active]) {
                choose(matches[active]);
            }
        } else if (event.key === 'Escape') {
            closeResults();
        } else if (open && matches.length > 0 && ['ArrowDown', 'ArrowUp'].includes(event.key)) {
            event.preventDefault();
            active = (active + (event.key === 'ArrowDown' ? 1 : -1) + matches.length) % matches.length;
            markActive();
        }
    });

    lines.addEventListener('input', refresh);
    lines.addEventListener('click', (event) => {
        const button = event.target.closest('[data-line-remove]');
        const line = button?.closest('[data-order-line]');

        if (!line) {
            return;
        }

        if ('newLine' in line.dataset) {
            line.remove();
        } else {
            line.querySelector('[data-line-qty]').value = qtyOf(line) === 0 ? line.dataset.originalQty : 0;
        }
        refresh();
    });

    // Products added before a validation error come back with the form.
    [...added].reverse().forEach(({ ref, qty }) => {
        const option = catalog.find((candidate) => candidate.ref === ref);
        if (option) {
            addLine(option, qty);
        }
    });

    refresh();
}

function stockText(stock) {
    if (stock === null || stock === undefined || stock === '') {
        return 'Stock por confirmar';
    }

    return Number(stock) === 1 ? '1 disponible' : `${formatter.format(stock)} disponibles`;
}
