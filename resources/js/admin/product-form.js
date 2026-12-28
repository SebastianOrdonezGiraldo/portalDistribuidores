import { formatAmountField, parseAmount } from '../lib/amount';

/** Same reasons as App\Modules\Catalog\Support\PriceReview. */
function priceIssue(gold, silver) {
    if (gold === null || silver === null) {
        return '';
    }

    if (gold <= 0 && silver <= 0) {
        return 'Sin precio: los clientes no lo podrán pedir.';
    }

    if (silver <= 0) {
        return 'Falta el precio Plata: los clientes no lo podrán pedir.';
    }

    if (gold <= 0) {
        return 'Falta el precio Oro: los clientes Oro no lo podrán pedir.';
    }

    return silver < gold ? 'Plata está más barato que Oro. ¿Está bien?' : '';
}

/**
 * Admin product editor: amounts, price warnings, photo order, uploads, variants and unsaved-changes guard.
 */
export function initProductForm({ showInlineToast }) {
    const productForm = document.querySelector('form[data-product-form]');

    if (productForm) {
        const formatFileSize = (bytes) => {
            if (!Number.isFinite(bytes) || bytes <= 0) {
                return '0 MB';
            }

            const megabytes = bytes / (1024 * 1024);
            const decimals = Math.abs(megabytes - Math.round(megabytes)) < 0.05 ? 0 : 1;

            return `${megabytes.toLocaleString('es-CO', {
                minimumFractionDigits: decimals,
                maximumFractionDigits: decimals,
            })} MB`;
        };

        const goldPriceInput = productForm.querySelector('#price');
        const silverPriceInput = productForm.querySelector('#silver_price');
        const mediaSection = document.getElementById('media-documentos');
        const uploadFeedback = productForm.querySelector('[data-upload-feedback]');
        const uploadFeedbackMessage = productForm.querySelector('[data-upload-feedback-message]');
        const photosInput = productForm.querySelector('#photos');
        const techSheetInput = productForm.querySelector('#tech_sheet');
        const manualInput = productForm.querySelector('#manual');
        const invimaInput = productForm.querySelector('#invima');
        const quickGuideInput = productForm.querySelector('#quick_guide');
        const calibrationDocumentInput = productForm.querySelector('#calibration_document');
        const documentInputs = [techSheetInput, manualInput, invimaInput, quickGuideInput, calibrationDocumentInput].filter(Boolean);
        const totalMaxKb = Number(productForm.dataset.totalMaxKb || 0);
        const totalMaxText = productForm.dataset.totalMaxText || `${totalMaxKb / 1024} MB`;

        const hideUploadFeedback = () => {
            if (!uploadFeedback) {
                return;
            }

            uploadFeedback.classList.add('hidden');

            if (uploadFeedbackMessage) {
                uploadFeedbackMessage.textContent = '';
            }
        };

        const showUploadFeedback = (message, input, { notify = false } = {}) => {
            if (uploadFeedback) {
                uploadFeedback.classList.remove('hidden');
            }

            if (uploadFeedbackMessage) {
                uploadFeedbackMessage.textContent = message;
            }

            if (notify) {
                showInlineToast(message, 'error');
            }

            if (mediaSection && notify) {
                mediaSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }

            if (uploadFeedback && notify) {
                window.setTimeout(() => uploadFeedback.focus(), 50);
            } else if (input && notify && typeof input.focus === 'function') {
                window.setTimeout(() => input.focus(), 50);
            }
        };

        const validateProductUploads = ({ notify = false } = {}) => {
            hideUploadFeedback();

            const photoFiles = photosInput?.files ? Array.from(photosInput.files) : [];
            const documentFileGroups = documentInputs.map((input) => ({
                input,
                files: input.files ? Array.from(input.files) : [],
                maxSizeKb: Number(input.dataset.maxSizeKb || 0),
                maxSizeText: input.dataset.maxSizeText || `${Number(input.dataset.maxSizeKb || 0) / 1024} MB`,
                label: input.dataset.uploadLabel || 'documento PDF',
            }));
            const photoMaxFiles = Number(photosInput?.dataset.maxFiles || 0);
            const photoMaxSizeKb = Number(photosInput?.dataset.maxSizeKb || 0);
            const photoMaxSizeText = photosInput?.dataset.maxSizeText || `${photoMaxSizeKb / 1024} MB`;
            const photoLabel = photosInput?.dataset.uploadLabel || 'fotos del producto';

            if (photoMaxFiles > 0 && photoFiles.length > photoMaxFiles) {
                showUploadFeedback(
                    `Solo puedes seleccionar hasta ${photoMaxFiles} ${photoLabel}. Reduce la cantidad de archivos e intentalo nuevamente.`,
                    photosInput,
                    { notify },
                );
                return false;
            }

            const oversizedPhoto = photoFiles.find((file) => file.size > photoMaxSizeKb * 1024);
            if (oversizedPhoto) {
                showUploadFeedback(
                    `La foto "${oversizedPhoto.name}" supera el maximo permitido de ${photoMaxSizeText}. Reduce su peso antes de guardarla.`,
                    photosInput,
                    { notify },
                );
                return false;
            }

            for (const group of documentFileGroups) {
                const oversizedDocument = group.maxSizeKb > 0
                    ? group.files.find((file) => file.size > group.maxSizeKb * 1024)
                    : null;

                if (oversizedDocument) {
                    showUploadFeedback(
                        `El archivo "${oversizedDocument.name}" en ${group.label} supera el maximo permitido de ${group.maxSizeText}. Reduce el PDF antes de guardarlo.`,
                        group.input,
                        { notify },
                    );
                    return false;
                }
            }

            const documentFiles = documentFileGroups.flatMap((group) => group.files);
            const totalSelectedBytes = [...photoFiles, ...documentFiles]
                .reduce((sum, file) => sum + (Number.isFinite(file.size) ? file.size : 0), 0);

            if (totalMaxKb > 0 && totalSelectedBytes > totalMaxKb * 1024) {
                showUploadFeedback(
                    `La carga actual pesa ${formatFileSize(totalSelectedBytes)} y el formulario permite hasta ${totalMaxText} en total. Reduce la cantidad o el peso de fotos y documentos.`,
                    photosInput || documentInputs[0],
                    { notify },
                );
                return false;
            }

            return true;
        };

        // Amounts are written and shown with thousands separators; new variant rows included.
        const refreshPriceNotice = (pair) => {
            const notice = pair?.querySelector('[data-price-notice]');

            if (!notice) {
                return;
            }

            notice.textContent = priceIssue(
                parseAmount(pair.querySelector('[data-gold-price]')?.value),
                parseAmount(pair.querySelector('[data-silver-price]')?.value),
            );
            notice.hidden = notice.textContent === '';
        };

        productForm.addEventListener('input', (event) => {
            if (event.target.matches?.('[data-amount]')) {
                const unreadable = event.target.value.trim() !== '' && parseAmount(event.target.value) === null;
                event.target.setCustomValidity(unreadable ? 'Escribe solo el número, por ejemplo 45.000' : '');
                refreshPriceNotice(event.target.closest('[data-price-pair]'));
            }
        });
        productForm.addEventListener('focusout', (event) => {
            if (event.target.matches?.('[data-amount]')) {
                formatAmountField(event.target);
            }
        });
        productForm.querySelectorAll('[data-price-pair]').forEach(refreshPriceNotice);

        // The order travels in photo_order[] with the rest of the form.
        const photoList = productForm.querySelector('[data-photo-list]');

        photoList?.addEventListener('click', (event) => {
            const button = event.target.closest('[data-photo-move]');
            const photo = button?.closest('[data-photo]');
            const other = Number(button?.dataset.photoMove) < 0 ? photo?.previousElementSibling : photo?.nextElementSibling;

            if (!other) {
                return;
            }

            if (Number(button.dataset.photoMove) < 0) {
                other.before(photo);
            } else {
                other.after(photo);
            }

            button.focus();
            photoList.dispatchEvent(new Event('change', { bubbles: true }));
        });

        productForm.codexBeforeSubmit = () => validateProductUploads({ notify: true });

        photosInput?.addEventListener('change', () => {
            validateProductUploads();
        });

        documentInputs.forEach((input) => {
            input.addEventListener('change', () => {
                validateProductUploads();
            });
        });

        const variantToggle = productForm.querySelector('input[name="has_variants"][value="1"]');
        const variantSection = productForm.querySelector('[data-variant-section]');
        const variantRowsContainer = productForm.querySelector('[data-variant-rows]');
        const variantTemplate = productForm.querySelector('[data-variant-template]');
        const addVariantRowButton = productForm.querySelector('[data-variant-add-row]');
        const setVariantRequiredRules = (enabled) => {
            [goldPriceInput, silverPriceInput].forEach((input) => {
                if (input instanceof HTMLInputElement) {
                    input.required = !enabled;
                }
            });

            if (!variantRowsContainer) {
                return;
            }

            variantRowsContainer
                .querySelectorAll('input[name$="[value]"], input[name$="[price]"], input[name$="[silver_price]"]')
                .forEach((input) => {
                    if (input instanceof HTMLInputElement) {
                        input.required = enabled;
                    }
                });
        };

        const contapymeStockManaged = productForm.dataset.contapymeStockManaged === '1';

        const applyContaPymeVariantStockLocks = () => {
            if (!contapymeStockManaged || !variantRowsContainer) {
                return;
            }

            variantRowsContainer
                .querySelectorAll('[data-variant-stock-input], input[name$="[stock]"]')
                .forEach((input) => {
                    if (input instanceof HTMLInputElement) {
                        input.disabled = true;
                    }
                });
        };

        let variantIndex = 0;
        if (variantRowsContainer) {
            variantRowsContainer.querySelectorAll('input[name^="variants["]').forEach((input) => {
                const match = input.name.match(/^variants\[(\d+)\]/);
                if (!match) {
                    return;
                }

                const current = Number(match[1]);
                if (Number.isFinite(current)) {
                    variantIndex = Math.max(variantIndex, current + 1);
                }
            });
        }

        const appendVariantRow = () => {
            if (!variantRowsContainer || !variantTemplate) {
                return;
            }

            const rawHtml = (variantTemplate.innerHTML || '').trim();
            if (!rawHtml) {
                return;
            }

            const rowHtml = rawHtml.replaceAll('__INDEX__', String(variantIndex));
            variantIndex += 1;
            variantRowsContainer.insertAdjacentHTML('beforeend', rowHtml);

            const variantsEnabled = variantToggle instanceof HTMLInputElement ? variantToggle.checked : false;
            setVariantRequiredRules(variantsEnabled);
            applyContaPymeVariantStockLocks();
        };

        const refreshVariantSection = () => {
            const enabled = variantToggle instanceof HTMLInputElement ? variantToggle.checked : false;

            if (variantSection) {
                variantSection.classList.toggle('hidden', !enabled);
            }

            productForm.querySelector('[data-simple-prices]')?.classList.toggle('hidden', enabled);
            productForm.querySelector('[data-variant-prices-note]')?.toggleAttribute('hidden', !enabled);

            if (enabled && variantRowsContainer && variantRowsContainer.querySelectorAll('[data-variant-row]').length === 0) {
                appendVariantRow();
            }

            setVariantRequiredRules(enabled);
            applyContaPymeVariantStockLocks();
        };

        addVariantRowButton?.addEventListener('click', () => {
            appendVariantRow();
        });

        variantRowsContainer?.addEventListener('click', (event) => {
            const removeButton = event.target.closest('[data-variant-remove-row]');

            if (!removeButton) {
                return;
            }

            const row = removeButton.closest('[data-variant-row]');
            if (!row) {
                return;
            }

            const rows = variantRowsContainer.querySelectorAll('[data-variant-row]');
            if (rows.length <= 1) {
                row.remove();

                if (variantToggle instanceof HTMLInputElement) {
                    variantToggle.checked = false;
                }

                refreshVariantSection();
                return;
            }

            row.remove();
        });

        variantToggle?.addEventListener('change', refreshVariantSection);
        refreshVariantSection();

        const skuInput = productForm.querySelector('[data-sku-input]');
        const skuFeedback = productForm.querySelector('[data-sku-feedback]');
        const skuCheckUrl = productForm.dataset.skuCheckUrl;
        const skuIgnore = productForm.dataset.skuIgnore;
        let skuTimeout;
        let skuAbortController;

        const setSkuFeedback = (message, type = 'neutral') => {
            if (!skuFeedback) {
                return;
            }

            skuFeedback.textContent = message;
            skuFeedback.classList.remove('text-emerald-700', 'text-red-700', 'text-slate-500');

            if (type === 'ok') {
                skuFeedback.classList.add('text-emerald-700');
            } else if (type === 'error') {
                skuFeedback.classList.add('text-red-700');
            } else {
                skuFeedback.classList.add('text-slate-500');
            }
        };

        const runSkuCheck = async () => {
            if (!skuInput || !skuCheckUrl) {
                return;
            }

            const value = skuInput.value.trim();

            if (!value) {
                skuInput.setCustomValidity('');
                setSkuFeedback('', 'neutral');
                return;
            }

            if (skuAbortController) {
                skuAbortController.abort();
            }

            skuAbortController = new AbortController();

            const query = new URLSearchParams({ sku: value });
            if (skuIgnore) {
                query.set('ignore', skuIgnore);
            }

            try {
                const response = await fetch(`${skuCheckUrl}?${query.toString()}`, {
                    headers: { Accept: 'application/json' },
                    signal: skuAbortController.signal,
                });

                if (!response.ok) {
                    throw new Error('sku-check-failed');
                }

                const payload = await response.json();

                if (payload.available) {
                    skuInput.setCustomValidity('');
                    setSkuFeedback(payload.message || 'SKU disponible.', 'ok');
                } else {
                    skuInput.setCustomValidity('Este SKU ya está en uso.');
                    setSkuFeedback(payload.message || 'Este SKU ya está en uso.', 'error');
                }
            } catch (error) {
                if (error.name !== 'AbortError') {
                    skuInput.setCustomValidity('');
                    setSkuFeedback('No se pudo validar el SKU en este momento.', 'neutral');
                }
            }
        };

        if (skuInput) {
            skuInput.addEventListener('input', () => {
                skuInput.setCustomValidity('');
                window.clearTimeout(skuTimeout);
                skuTimeout = window.setTimeout(runSkuCheck, 450);
            });

            skuInput.addEventListener('blur', runSkuCheck);
        }

        const formsWithUnsavedGuard = document.querySelectorAll('form[data-unsaved-guard]');

        formsWithUnsavedGuard.forEach((form) => {
            let hasChanges = false;

            const markDirty = () => {
                hasChanges = true;
                form.dataset.dirty = '1';
                form.querySelector('[data-unsaved-note]')?.removeAttribute('hidden');
            };

            form.addEventListener('input', markDirty);
            form.addEventListener('change', markDirty);
            form.addEventListener('submit', () => {
                hasChanges = false;
            });

            window.addEventListener('beforeunload', (event) => {
                if (!hasChanges) {
                    return;
                }

                event.preventDefault();
                event.returnValue = '';
            });
        });
    }
}
