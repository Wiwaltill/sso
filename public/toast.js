(() => {
    function container() {
        let element = document.querySelector('[data-toast-container]');
        if (element) {
            const parent = typeof element.showPopover === 'function' ? document.body : (document.querySelector('dialog[open]') || document.body);
            if (element.parentElement !== parent) parent.append(element);
            return element;
        }
        element = document.createElement('div');
        element.className = 'toast-container position-fixed top-0 start-50 translate-middle-x p-3 portal-toasts';
        element.dataset.toastContainer = '';
        // A manual popover also appears above native account dialogs.
        if (typeof element.showPopover === 'function') element.setAttribute('popover','manual');
        (typeof element.showPopover === 'function' ? document.body : (document.querySelector('dialog[open]') || document.body)).append(element);
        return element;
    }
    window.PortalToast = (message, type = 'success') => {
        if (!message) return;
        const tone = { danger:'danger', warning:'warning', success:'success', info:'primary' }[type] || 'primary';
        const element = document.createElement('div');
        element.className = `toast show align-items-center border-0 text-bg-${tone}`;
        element.setAttribute('role', type === 'danger' ? 'alert' : 'status');
        element.setAttribute('aria-live', type === 'danger' ? 'assertive' : 'polite');
        element.setAttribute('aria-atomic','true');
        const row = document.createElement('div'); row.className = 'd-flex';
        const body = document.createElement('div'); body.className = 'toast-body fw-semibold'; body.textContent = message;
        const close = document.createElement('button'); close.type = 'button'; close.className = 'btn-close btn-close-white me-2 m-auto'; close.setAttribute('aria-label','Schließen');
        const host = container();
        let timer;
        const dismiss = () => { clearTimeout(timer); element.remove(); if (!host.children.length) host.remove(); };
        const schedule = () => { clearTimeout(timer); timer = setTimeout(dismiss, type === 'danger' ? 7000 : type === 'warning' ? 5500 : 3500); };
        close.addEventListener('click', dismiss);
        element.addEventListener('pointerenter', () => clearTimeout(timer));
        element.addEventListener('pointerleave', schedule);
        element.addEventListener('focusin', () => clearTimeout(timer));
        element.addEventListener('focusout', schedule);
        row.append(body,close); element.append(row); host.append(element);
        if (host.hasAttribute('popover') && !host.matches(':popover-open')) host.showPopover();
        schedule();
    };
    function initial() {
        document.querySelectorAll('[data-initial-toast]').forEach(element => {
            window.PortalToast(element.textContent, element.dataset.type); element.remove();
        });
    }
    initial();
    document.addEventListener('portal:updated', initial);
})();
