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
            form.reset();
            fields.id.value = account?.id ?? '';
            fields.id.disabled = !account;
            fields.username.readOnly = Boolean(account);
            fields.email.required = !account;
            for (const name of ['first_name', 'last_name', 'username', 'email']) fields[name].value = account?.[name] ?? '';
            for (const name of ['active', 'admin', 'stromplaner', 'production-cloud']) {
                if (!fields[name]) continue;
                fields[name].checked = account ? Boolean(Number(account[name])) : name === 'active';
            }
            for (const tool of form.querySelectorAll('input[name="tools[]"]')) tool.checked = account?.tools?.includes(tool.value) ?? false;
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
