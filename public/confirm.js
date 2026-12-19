(() => {
    let active = false;
    window.PortalConfirm = (title, message, confirmLabel = 'Bestätigen') => {
        if (active) return Promise.resolve(false);
        active = true;
        return new Promise(resolve => {
            const previousFocus = document.activeElement;
            const dialog = document.createElement('dialog');
            dialog.className = 'account-dialog portal-confirm shadow';
            dialog.setAttribute('role','alertdialog');
            dialog.setAttribute('aria-labelledby','portal-confirm-title');
            dialog.setAttribute('aria-describedby','portal-confirm-message');
            dialog.innerHTML = '<div class="d-flex justify-content-between align-items-center gap-3 border-bottom p-3"><h2 id="portal-confirm-title" class="h5 mb-0"></h2><button class="btn-close" type="button" aria-label="Schließen" data-confirm-close></button></div><div class="p-3" id="portal-confirm-message"></div><div class="d-flex justify-content-end gap-2 border-top p-3"><button class="btn btn-outline-secondary" type="button" data-confirm-cancel autofocus>Abbrechen</button><button class="btn btn-danger" type="button" data-confirm-ok></button></div>';
            dialog.querySelector('h2').textContent = title;
            dialog.querySelector('#portal-confirm-message').textContent = message;
            dialog.querySelector('[data-confirm-ok]').textContent = confirmLabel;
            let decided = false;
            const finish = value => {
                if (decided) return;
                decided = true;
                dialog.close(); dialog.remove(); active = false;
                if (previousFocus?.isConnected) previousFocus.focus();
                resolve(value);
            };
            for (const selector of ['[data-confirm-close]','[data-confirm-cancel]']) dialog.querySelector(selector).addEventListener('click', () => finish(false));
            dialog.querySelector('[data-confirm-ok]').addEventListener('click', () => finish(true));
            dialog.addEventListener('cancel', event => { event.preventDefault(); finish(false); });
            dialog.addEventListener('close', () => finish(false));
            document.body.append(dialog);
            dialog.showModal();
            dialog.querySelector('[data-confirm-cancel]').focus();
        });
    };
})();
