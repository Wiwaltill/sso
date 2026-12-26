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
    const approvedForms = new WeakSet();
    const waitingForms = new WeakSet();
    // Capture before the async handler, including forms retained from older page fragments.
    document.addEventListener?.('submit', async event => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        const action = event.submitter?.name === 'action' ? event.submitter.value : form.querySelector('input[name="action"]')?.value;
        if (!['account_delete','saml_rotate'].includes(action)) return;
        if (approvedForms.has(form)) { approvedForms.delete(form); return; }
        event.preventDefault();
        event.stopImmediatePropagation();
        if (waitingForms.has(form)) return;
        waitingForms.add(form);
        const button = event.submitter;
        try {
            const name = form.dataset.deleteAccount || form.closest('article')?.querySelector('strong')?.textContent || 'dieses Nutzers';
            const decision = action === 'saml_rotate'
                ? await window.PortalConfirm('SAML-Zertifikat ersetzen?', 'Externe Anwendungen müssen danach die neuen IdP-Metadaten übernehmen. Laufende SAML-Anmeldungen müssen neu gestartet werden. Das bisherige Zertifikat wird ersetzt.', 'Zertifikat ersetzen')
                : await window.PortalConfirm('Konto löschen?', `Konto „${name}“ endgültig löschen? Profil, E-Mail, Freigaben und Anmeldelinks werden entfernt. Diese Aktion kann nicht rückgängig gemacht werden. Daten in externen Tools bleiben erhalten.`, 'Endgültig löschen');
            if (!decision || !form.isConnected) return;
            const confirmation = form.querySelector(action === 'saml_rotate' ? 'input[name="confirm_saml_rotate"]' : 'input[name="confirm_delete"]');
            if (!confirmation) return;
            confirmation.value = '1';
            approvedForms.add(form);
            form.requestSubmit(button || undefined);
            confirmation.value = '0';
        } finally { waitingForms.delete(form); }
    }, true);
})();

const accountBindings = new WeakSet();
const closingDialogs = new WeakSet();
function closeAccountDialog(dialog) {
    if (!dialog.open || closingDialogs.has(dialog)) return;
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches || !dialog.animate) {
        dialog.close();
        return;
    }
    closingDialogs.add(dialog);
    const drawer = dialog.classList.contains('account-drawer');
    const animation = dialog.animate([
        { opacity: 1, transform: 'none' },
        { opacity: 0, transform: drawer ? 'translateX(24px)' : 'translateY(8px) scale(.98)' },
    ], { duration: 140, easing: 'ease-in' });
    animation.finished.catch(() => {}).finally(() => {
        dialog.close();
        closingDialogs.delete(dialog);
    });
}

function initAccountUI() {
for (const trigger of document.querySelectorAll('[data-open-dialog]')) {
    if (accountBindings.has(trigger)) continue;
    accountBindings.add(trigger);
    trigger.addEventListener('click', () => {
        const dialog = document.getElementById(trigger.dataset.openDialog);
        if (dialog.id === 'team-dialog') {
            const account = trigger.dataset.account ? JSON.parse(trigger.dataset.account) : null;
            const form = dialog.querySelector('form');
            const fields = form.elements;
            form.querySelectorAll('[data-self-preserve]').forEach(input => input.remove());
            form.reset();
            fields.id.value = account?.id ?? '';
            fields.id.disabled = !account;
            form.querySelector('[data-account-role-fields]').hidden = Boolean(account);
            fields.username.readOnly = Boolean(account);
            fields.email.required = !account;
            fields.email.readOnly = Boolean(account?.self);
            const identityFields = form.querySelector('[data-account-identity-fields]'); if (identityFields) identityFields.hidden = Boolean(account?.self);
            const selfNote = form.querySelector('[data-self-account-note]'); if (selfNote) selfNote.hidden = !account?.self;
            for (const name of ['first_name', 'last_name', 'username', 'email']) fields[name].value = account?.[name] ?? '';
            for (const name of ['first_name', 'last_name']) fields[name].readOnly = Boolean(account?.self);
            for (const name of ['active', 'admin', 'stromplaner', 'production-cloud']) {
                if (!fields[name]) continue;
                fields[name].disabled = false;
                fields[name].checked = account ? Boolean(Number(account[name])) : name === 'active';
            }
            if (account?.self) {
                for (const name of ['active','admin']) {
                    fields[name].disabled = true;
                    const preserve = document.createElement('input'); preserve.type = 'hidden'; preserve.name = name; preserve.value = '1'; preserve.dataset.selfPreserve = ''; form.append(preserve);
                }
            }
            for (const tool of form.querySelectorAll('input[name="tools[]"]')) tool.checked = account?.tools?.includes(tool.value) ?? false;
            for (const role of form.querySelectorAll('input[data-role-tool]')) role.checked = account?.service_roles?.[role.dataset.roleTool]?.includes(role.value) ?? false;
            for (const link of form.querySelectorAll('input[name="links[]"]')) link.checked = account?.links?.includes(link.value) ?? false;
            for (const picker of form.querySelectorAll('[data-role-picker]')) picker.open = false;
            window.PortalServiceRoles?.refresh(form);
            dialog.querySelector('h2').textContent = account ? 'Teamkonto bearbeiten' : 'Konto anlegen';
            dialog.querySelector('[data-account-save-label]').textContent = account ? 'Änderungen speichern' : 'Konto anlegen';
        }
        dialog.showModal();
    });
}

for (const close of document.querySelectorAll('[data-close-dialog]')) {
    if (accountBindings.has(close)) continue;
    accountBindings.add(close);
    close.addEventListener('click', () => closeAccountDialog(close.closest('dialog')));
}
for (const dialog of document.querySelectorAll('.account-dialog')) {
    if (accountBindings.has(dialog)) continue;
    accountBindings.add(dialog);
    dialog.addEventListener('cancel', event => {
        event.preventDefault();
        closeAccountDialog(dialog);
    });
}
document.querySelector('[data-reopen]')?.showModal();

}
initAccountUI();
document.addEventListener?.('portal:updated', initAccountUI);
