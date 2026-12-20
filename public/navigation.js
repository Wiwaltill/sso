(() => {
    document.documentElement.classList.add('portal-navigation-ready');
    const toggle = () => document.querySelector('[data-portal-navigation-toggle]');
    function setOpen(button, open) {
        const navigation = document.getElementById(button.getAttribute('aria-controls'));
        if (!navigation) return;
        navigation.classList.toggle('show', open);
        button.setAttribute('aria-expanded', String(open));
        button.setAttribute('aria-label', open ? 'Navigation schließen' : 'Navigation öffnen');
        if (!open) navigation.querySelectorAll('details[open]').forEach(menu => { menu.open = false; });
    }
    document.addEventListener('click', event => {
        const button = event.target.closest('[data-portal-navigation-toggle]');
        if (button) setOpen(button, button.getAttribute('aria-expanded') !== 'true');
    });
    document.addEventListener('keydown', event => {
        const button = toggle();
        if (event.key !== 'Escape' || !button || button.getAttribute('aria-expanded') !== 'true') return;
        setOpen(button, false);
        button.focus();
    });
})();
