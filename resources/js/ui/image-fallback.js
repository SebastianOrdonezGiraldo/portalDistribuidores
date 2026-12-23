/**
 * Hide broken images and reveal their fallback sibling.
 * Also covers images that already failed before this script ran.
 */
export function initImageFallback() {
    const showFallback = (image) => {
        image.classList.add('hidden');
        image.nextElementSibling?.removeAttribute('hidden');
        image.nextElementSibling?.classList.remove('hidden');
    };

    document.querySelectorAll('[data-image-fallback]').forEach((image) => {
        if (image.tagName !== 'IMG') {
            return;
        }

        if (image.complete && image.naturalWidth === 0 && image.getAttribute('src')) {
            showFallback(image);
            return;
        }

        image.addEventListener('error', () => showFallback(image), { once: true });
    });
}
