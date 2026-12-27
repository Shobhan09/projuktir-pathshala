/* The button "Back" of the admin area (app/Site/AddBackButton.php). It goes to the page above this one, the last link
   of "Dashboard / Courses / …". When only the dashboard is above, it goes to the page the admin came from.
   A form with changes that are not saved asks first, as with every other link. */
(function () {
    'use strict';

    const KEY = 'site-back';
    const button = document.querySelector('[data-site-back]');
    if (!button) return;

    const here = location.pathname.replace(/\/$/, '');
    const readPath = (address) => {
        const url = new URL(address, location.href);
        return url.origin === location.origin ? url.pathname.replace(/\/$/, '') : null;
    };

    const dashboard = button.href;
    const above = [...document.querySelectorAll('.section-header-breadcrumb .breadcrumb-item a[href]')]
        .map((link) => link.href)
        .filter((address) => !address.includes('#') && ![null, here].includes(readPath(address)))
        .at(-1);

    // Who came here with "Back" does not go forward again with the next "Back"
    const isFromBack = sessionStorage.getItem(KEY) === here;
    sessionStorage.removeItem(KEY);
    const before = document.referrer && !isFromBack ? readPath(document.referrer) : null;
    const isPageBefore = Boolean(before?.startsWith('/admin/')) && before !== here && !before.startsWith(`${here}/`);

    const hasPageAbove = Boolean(above) && readPath(above) !== readPath(dashboard);
    if (hasPageAbove) button.href = above;
    else if (isPageBefore) button.href = document.referrer;
    const target = readPath(button.href);

    button.addEventListener('click', (event) => {
        if (event.ctrlKey || event.metaKey || event.shiftKey) return; // a new tab
        if (isPageBefore && before === target && history.length > 1) {
            event.preventDefault();
            history.back(); // the page as it was: the same place, the same search
        } else {
            sessionStorage.setItem(KEY, target);
        }
    });
})();
