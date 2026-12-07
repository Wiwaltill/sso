for (const trigger of document.querySelectorAll('[data-open-dialog]')) {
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
            fields.password.required = !account;
            for (const name of ['first_name', 'last_name', 'username']) fields[name].value = account?.[name] ?? '';
            for (const name of ['active', 'stromplaner', 'production-cloud']) {
                if (!fields[name]) continue;
                fields[name].checked = account ? Boolean(Number(account[name])) : name === 'active';
            }
            dialog.querySelector('h2').textContent = account ? 'Teamkonto bearbeiten' : 'Konto anlegen';
            dialog.querySelector('[data-account-password-label]').textContent = account ? 'Neues Passwort (optional)' : 'Passwort';
            dialog.querySelector('[data-account-save-label]').textContent = account ? 'Änderungen speichern' : 'Konto anlegen';
        }
        dialog.showModal();
    });
}

for (const close of document.querySelectorAll('[data-close-dialog]')) {
    close.addEventListener('click', () => close.closest('dialog').close());
}
document.querySelector('[data-reopen]')?.showModal();
