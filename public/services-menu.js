let menuListeners;
function initServicesMenu() {
menuListeners?.abort();
menuListeners = new AbortController();
for (const dropdown of document.querySelectorAll('[data-header-dropdown]')) {
    const toggle = dropdown.querySelector('summary');

    document.addEventListener('click', event => {
        if (!dropdown.contains(event.target)) dropdown.open = false;
    }, { signal: menuListeners.signal });

    dropdown.addEventListener('focusout', event => {
        if (event.relatedTarget && !dropdown.contains(event.relatedTarget)) dropdown.open = false;
    });

    dropdown.addEventListener('keydown', event => {
        if (event.key === 'Escape' && dropdown.open) {
            dropdown.open = false;
            toggle.focus();
        }
    });

    dropdown.querySelector('.dropdown-menu').addEventListener('click', event => {
        if (event.target.closest('a, button')) {
            dropdown.open = false;
            toggle.focus();
        }
    });
}

}
initServicesMenu();
document.addEventListener('portal:updated', initServicesMenu);
