/**
 * Cart page (/cart): quantities sync on their own through PATCH cart.update.
 * Prices, totals and minimum order always come from the server; the only local
 * figures are the line subtotals and counters shown while a sync is pending.
 */
export function initCartPage({ showInlineToast }) {
    const cartForm = document.querySelector('[data-cart-form][data-cart-live]');

    if (!cartForm) {
        return;
    }

    const DEBOUNCE_MS = 400;
    const UNDO_MS = 12000;
    const NETWORK_ERROR_MESSAGE = 'No pudimos confirmar los cambios del carrito. Actualiza las cantidades manualmente para continuar.';
    const UPDATING_CTA_HTML = `
        <button type="button" class="btn btn-primary w-full justify-center opacity-60" disabled data-checkout-updating>
            Actualizando…
        </button>
    `;

    const liveRoot = document.querySelector('[data-cart-live-root]');
    const syncAlert = document.querySelector('[data-cart-sync-alert]');
    const ctaRoot = document.querySelector('[data-checkout-cta-root]');
    const manualUpdateBtn = cartForm.querySelector('[data-cart-manual-update]');
    const redirectCheckoutInput = cartForm.querySelector('[data-redirect-checkout-input]');
    const undoBar = document.querySelector('[data-cart-undo]');
    const undoText = undoBar?.querySelector('[data-cart-undo-text]');
    const undoButton = undoBar?.querySelector('[data-cart-undo-button]');
    const csrfToken = cartForm.querySelector('input[name="_token"]')?.value || '';

    let editVersion = 0;
    let dirty = false;
    let requestInFlight = false;
    let syncQueued = false;
    let debounceTimer = null;
    let checkoutAllowedConfirmed = cartForm.dataset.checkoutAllowed === '1';
    let removedLines = [];
    let undoTimer = null;

    const numberFormatter = new Intl.NumberFormat('es-CO', { maximumFractionDigits: 0 });
    const formatNumber = (value) => numberFormatter.format(Math.max(0, Math.round(value)));
    const formatMoney = (value) => `$${formatNumber(value)}`;
    const centsToPesos = (cents) => Math.floor(Number(cents || 0) / 100);
    const units = (count) => `${formatNumber(count)} ${count === 1 ? 'unidad' : 'unidades'}`;

    const lines = () => Array.from(cartForm.querySelectorAll('[data-cart-item]'));
    const activeLines = () => lines().filter((item) => !item.hidden);
    const qtyInputOf = (item) => item.querySelector('[data-cart-qty]');

    /** Whole quantity of at least one, or null while the field is empty or invalid. */
    const parseQty = (value) => {
        const parsed = Math.round(Number(value));
        return value !== '' && Number.isFinite(parsed) && parsed >= 1 ? parsed : null;
    };

    const stockLimitOf = (item) => {
        const { stockLimit } = item.dataset;
        return stockLimit === '' || stockLimit === undefined ? null : Number(stockLimit);
    };

    const setText = (selector, text) => {
        document.querySelectorAll(selector).forEach((el) => { el.textContent = text; });
    };

    const showAlert = (message) => {
        if (syncAlert) {
            syncAlert.textContent = message || '';
            syncAlert.classList.toggle('hidden', !message);
        }
    };

    const setLineNote = (item, message) => {
        const note = item.querySelector('[data-line-note]');
        if (note) {
            note.textContent = message || '';
            note.hidden = !message;
        }
    };

    const setCounts = (products, unitCount) => {
        setText('[data-cart-products-count]', `${formatNumber(products)} ${products === 1 ? 'producto' : 'productos'}`);
        setText('[data-cart-units-count]', units(unitCount));
    };

    const updateMinusButton = (item) => {
        const minus = item.querySelector('[data-cart-step="-1"]');
        if (minus) {
            minus.disabled = Number(item.dataset.qty) <= 1 || stockLimitOf(item) === 0;
        }
    };

    const showUpdatingCta = () => {
        if (ctaRoot) {
            ctaRoot.innerHTML = UPDATING_CTA_HTML;
        }
    };

    /** Lines whose stock dropped below what is already in the cart. */
    const isShortOfStock = (item) => stockLimitOf(item) !== null && Number(item.dataset.qty) > stockLimitOf(item);

    /**
     * Quantities to save: removed lines go as zero, a field being retyped keeps its last quantity.
     * Lines short of stock are left out, or the server would reject changes to every other product.
     */
    const collectQuantities = () => Object.fromEntries(
        lines().filter((item) => item.hidden || !isShortOfStock(item)).map((item) => [item.dataset.lineKey, item.hidden ? 0 : Number(item.dataset.qty)]),
    );

    const refreshLocalFigures = () => {
        let unitCount = 0;

        activeLines().forEach((item) => {
            const qty = Number(item.dataset.qty);
            unitCount += qty;

            const subtotal = item.querySelector('[data-cart-subtotal-amount]');
            if (subtotal) {
                subtotal.textContent = formatMoney(qty * Number(item.dataset.unitPrice || 0));
            }
        });

        setCounts(activeLines().length, unitCount);
    };

    const hideUndo = () => {
        removedLines = [];
        if (undoBar) {
            undoBar.hidden = true;
        }
    };

    const showUndo = () => {
        if (!undoBar || removedLines.length === 0) {
            return;
        }
        undoText.textContent = removedLines.length === 1
            ? `Quitaste ${removedLines[0].name}.`
            : `Quitaste ${removedLines.length} productos.`;
        undoButton.disabled = false;
        undoBar.hidden = false;

        clearTimeout(undoTimer);
        // With nothing left in the cart it is the only way back, so it stays.
        if (!liveRoot?.hasAttribute('data-cart-emptied')) {
            undoTimer = setTimeout(hideUndo, UNDO_MS);
        }
    };

    /** Forget lines the server no longer has; ones it still has come back into view. */
    const dropRemovedLines = (serverKeys) => {
        lines().forEach((item) => {
            if (!serverKeys.has(item.dataset.lineKey)) {
                item.remove();
            } else if (item.hidden && !dirty) {
                item.hidden = false;
                removedLines = removedLines.filter((line) => line.key !== item.dataset.lineKey);
            }
        });
    };

    const applyCanonicalState = (payload, { pendingEdits = false } = {}) => {
        if (!payload || payload.empty) {
            if (removedLines.length === 0) {
                window.location.href = payload?.redirect_url || window.location.pathname;
                return;
            }

            // Keep the page so the last removal can still be undone.
            lines().forEach((item) => item.remove());
            liveRoot?.setAttribute('data-cart-emptied', '');
            setCounts(0, 0);
            setText('[data-cart-badge]', '0');
            return;
        }

        dropRemovedLines(new Set(Object.keys(payload.lines || {})));

        lines().forEach((item) => {
            const line = payload.lines[item.dataset.lineKey];
            const input = qtyInputOf(item);

            if (!pendingEdits) {
                item.dataset.qty = String(line.qty);
                // Leave a field alone while the buyer is retyping it.
                if (input && input.value !== '') {
                    input.value = String(line.qty);
                }
            }

            item.dataset.unitPrice = String(centsToPesos(line.unit_price_cents));
            item.querySelector('[data-line-pricing]').innerHTML = line.pricing_html;
            item.querySelector('[data-line-subtotal]').innerHTML = line.subtotal_html;
            updateMinusButton(item);
        });

        const fragments = {
            '[data-commerce-status-root]': payload.html?.commercial_status,
            '[data-order-summary-root]': payload.html?.order_summary,
            '[data-checkout-cta-root]': payload.html?.checkout_cta,
        };
        Object.entries(fragments).forEach(([selector, html]) => {
            const root = document.querySelector(selector);
            if (root && html !== undefined) {
                root.innerHTML = html;
            }
        });

        if (payload.counts) {
            setCounts(payload.counts.products, payload.counts.units);
            setText('[data-cart-badge]', String(payload.counts.cart));
        }

        setText('[data-cart-bar-total]', formatMoney(centsToPesos(payload.pricing?.effective_total_cents)));
        checkoutAllowedConfirmed = Boolean(payload.pricing?.checkout_allowed);
    };

    const runSync = async () => {
        if (requestInFlight) {
            syncQueued = true;
            return;
        }

        requestInFlight = true;
        syncQueued = false;
        const sentVersion = editVersion;

        const body = new FormData();
        body.append('_token', csrfToken);
        body.append('_method', 'PATCH');
        Object.entries(collectQuantities()).forEach(([lineKey, qty]) => {
            body.append(`quantities[${lineKey}]`, String(qty));
        });

        try {
            const response = await fetch(cartForm.action, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body,
                credentials: 'same-origin',
            });
            const payload = await response.json().catch(() => null);
            const rejected = response.status === 422 && payload?.state;

            if (!rejected && (!response.ok || payload?.ok !== true)) {
                throw new Error('network');
            }

            const pendingEdits = !rejected && editVersion > sentVersion;
            dirty = pendingEdits;
            applyCanonicalState(rejected ? payload.state : payload, { pendingEdits });
            showUndo();
            showAlert(rejected ? payload.message : '');

            if (pendingEdits) {
                checkoutAllowedConfirmed = false;
                showUpdatingCta();
                refreshLocalFigures();
                syncQueued = true;
            } else {
                manualUpdateBtn?.classList.add('hidden');
            }
        } catch {
            // Not retried on its own: the server may have applied the request.
            dirty = true;
            checkoutAllowedConfirmed = false;
            syncQueued = false;
            showUpdatingCta();
            manualUpdateBtn?.classList.remove('hidden');
            showAlert(NETWORK_ERROR_MESSAGE);
        } finally {
            requestInFlight = false;

            if (syncQueued) {
                void runSync();
            }
        }
    };

    const registerEdit = () => {
        dirty = true;
        editVersion += 1;
        checkoutAllowedConfirmed = false;
        showUpdatingCta();
        showAlert('');
        refreshLocalFigures();
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => void runSync(), DEBOUNCE_MS);
    };

    /** Set a quantity, saying so on the line when stock does not reach. */
    const setQty = (item, requested) => {
        const input = qtyInputOf(item);
        const limit = stockLimitOf(item);

        if (limit === 0) {
            input.value = item.dataset.qty;
            return;
        }

        const qty = limit !== null ? Math.min(requested, limit) : requested;

        setLineNote(item, qty < requested ? `Solo hay ${units(limit)}. Dejamos la cantidad en ${formatNumber(qty)}.` : '');
        input.value = String(qty);

        if (Number(item.dataset.qty) !== qty) {
            item.dataset.qty = String(qty);
            updateMinusButton(item);
            registerEdit();
        }
    };

    const removeLine = (item) => {
        removedLines.push({
            key: item.dataset.lineKey,
            name: item.dataset.productName,
            product_id: item.dataset.productId,
            variant_id: item.dataset.variantId,
            unit_label: item.dataset.unitLabel,
            qty: item.dataset.qty,
        });
        item.hidden = true;
        registerEdit();
    };

    const undoRemoval = async () => {
        undoButton.disabled = true;
        clearTimeout(undoTimer);

        for (const line of removedLines) {
            const body = new FormData();
            body.append('_token', csrfToken);
            ['product_id', 'variant_id', 'unit_label', 'qty'].forEach((field) => {
                if (line[field]) {
                    body.append(field, line[field]);
                }
            });

            const response = await fetch(cartForm.dataset.storeUrl, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body,
                credentials: 'same-origin',
            }).catch(() => null);

            if (!response?.ok) {
                undoButton.disabled = false;
                removedLines = removedLines.slice(removedLines.indexOf(line));
                showInlineToast('No pudimos devolver el producto al carrito. Inténtalo de nuevo.', 'error');
                return;
            }
        }

        window.location.reload();
    };

    lines().forEach((item) => {
        const input = qtyInputOf(item);
        let qtyOnFocus = item.dataset.qty;

        input.addEventListener('focus', () => {
            qtyOnFocus = item.dataset.qty;
            input.select();
        });
        input.addEventListener('input', () => {
            const qty = parseQty(input.value);
            if (qty !== null) {
                setQty(item, qty);
            }
        });
        // Left empty or at zero: go back to the previous quantity, never drop the product.
        input.addEventListener('blur', () => {
            if (parseQty(input.value) === null) {
                setQty(item, Number(qtyOnFocus));
            }
        });
        // Enter would press the form's first button, which is checkout.
        input.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                input.blur();
            }
        });

        item.querySelectorAll('[data-cart-step]').forEach((button) => {
            button.addEventListener('click', () => {
                setQty(item, Math.max(1, Number(item.dataset.qty) + Number(button.dataset.cartStep)));
            });
        });
        item.querySelector('[data-cart-remove]')?.addEventListener('click', () => removeLine(item));
        updateMinusButton(item);
    });

    cartForm.addEventListener('click', (event) => {
        if (event.target.closest('[data-cart-update]') && redirectCheckoutInput) {
            redirectCheckoutInput.value = '0';
        }
        if (event.target.closest('[data-checkout-submit]') && redirectCheckoutInput) {
            redirectCheckoutInput.value = '1';
        }
    });

    cartForm.addEventListener('submit', (event) => {
        if (redirectCheckoutInput?.value !== '1') {
            return;
        }

        const shortLine = activeLines().find(isShortOfStock);

        if (shortLine || dirty || requestInFlight || !checkoutAllowedConfirmed) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
        if (shortLine) {
            showAlert('Algunos productos ya no tienen suficientes unidades. Ajusta los que están marcados para continuar.');
            shortLine.scrollIntoView({ block: 'center' });
            qtyInputOf(shortLine).focus({ preventScroll: true });
        }
    }, { capture: true });

    // Adding a SKU list reloads the page: save first the quantities still being edited.
    document.querySelector('[data-sku-entry]')?.addEventListener('submit', async (event) => {
        if (!dirty && !requestInFlight) {
            return;
        }

        const form = event.currentTarget;
        event.preventDefault();
        event.stopImmediatePropagation();
        clearTimeout(debounceTimer);
        syncQueued = false;

        while (requestInFlight) {
            await new Promise((resolve) => { setTimeout(resolve, 50); });
        }
        if (dirty) {
            await runSync();
        }

        form.submit();
    }, { capture: true });

    undoButton?.addEventListener('click', () => void undoRemoval());
    undoBar?.querySelector('[data-cart-undo-close]')?.addEventListener('click', () => {
        const emptied = liveRoot?.hasAttribute('data-cart-emptied');
        hideUndo();
        if (emptied) {
            window.location.reload();
        }
    });

    manualUpdateBtn?.classList.add('hidden');
}
