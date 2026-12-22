import checkSvg from '../../icons/check.svg?raw';
import closeSvg from '../../icons/close.svg?raw';
import successSvg from '../../icons/success.svg?raw';
import errorSvg from '../../icons/error.svg?raw';
import infoSvg from '../../icons/info.svg?raw';
import companySvg from '../../icons/company.svg?raw';
import searchSvg from '../../icons/search.svg?raw';
import filterSvg from '../../icons/filter.svg?raw';
import cartSvg from '../../icons/cart.svg?raw';

const sources = {
    check: checkSvg,
    close: closeSvg,
    success: successSvg,
    error: errorSvg,
    info: infoSvg,
    company: companySvg,
    search: searchSvg,
    filter: filterSvg,
    cart: cartSvg,
};

/** Same icons as <x-ui.icon>, for markup built in JavaScript. */
export const icon = (name, className = '') =>
    sources[name].trim().replace('<svg', `<svg class="${className}" aria-hidden="true" focusable="false"`);
