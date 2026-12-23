import './bootstrap';
import Alpine from 'alpinejs';
import { initBulkTable } from './admin/bulk-table';
import { initProductForm } from './admin/product-form';
import { initProductLists } from './admin/product-list';
import { initCartForms } from './cart/cart-forms';
import { initCartFeedback } from './cart/feedback';
import { initCartPage } from './cart/cart-page';
import { initCartQtyControlsOnPage } from './cart/qty-controls';
import { initPortalTour } from './features/portal-tour';
import { initStockAlerts } from './features/stock-alerts';
import { registerVerificationCode } from './features/verification-code';
import { initCookieBanner } from './layout/cookie-banner';
import { initSidebar } from './layout/sidebar';
import { initCheckout } from './orders/checkout';
import { initPaymentPanel } from './payments/payment-panel';
import { initReceiptQrCodes } from './payments/receipt-qr';
import { initPaymentStatusPolling } from './payments/status-poll';
import { initActionMenus } from './ui/action-menus';
import { initConfirmAndLoadingForms } from './ui/confirm-forms';
import { initDialogsAndToasts } from './ui/dialogs';
import { initImageFallback } from './ui/image-fallback';
import { initLoginRequiredModal } from './ui/login-required-modal';

window.Alpine = Alpine;
registerVerificationCode(Alpine);
Alpine.start();

// Each module only binds to elements present on the current page; keep the
// order, since later modules reuse helpers returned by earlier ones.
document.addEventListener('DOMContentLoaded', () => {
    initImageFallback();

    const sidebar = initSidebar();
    initCookieBanner();
    initPortalTour(sidebar);

    initDialogsAndToasts();
    const showLoginRequiredModal = initLoginRequiredModal();
    const cartFeedback = initCartFeedback();
    initActionMenus();
    initCartPage(cartFeedback);
    initCheckout();
    initConfirmAndLoadingForms();
    initCartForms({ ...cartFeedback, showLoginRequiredModal });
    initCartQtyControlsOnPage();
    initStockAlerts({ showLoginRequiredModal, showInlineToast: cartFeedback.showInlineToast });

    initBulkTable();
    initProductLists();
    initProductForm({ showInlineToast: cartFeedback.showInlineToast });

    initPaymentPanel();
    initReceiptQrCodes();
    initPaymentStatusPolling();
});
