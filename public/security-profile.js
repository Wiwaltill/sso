(() => {
    const show = () => document.querySelectorAll('[data-recovery-download]').forEach(button => { button.hidden = false; });
    document.addEventListener('portal:updated', show);
    document.addEventListener('DOMContentLoaded', show);
    document.addEventListener('click', event => {
        const button = event.target.closest('[data-recovery-download]');
        if (!button) return;
        const panel = button.closest('[data-recovery-codes]');
        const codes = [...panel.querySelectorAll('code')].map(code => code.textContent.trim());
        if (!codes.length) return;
        const text = ['Produktionsportal – Wiederherstellungscodes', `Konto: ${panel.dataset.account}`, '', ...codes, '', 'Jeder Code ist nur einmal gültig. Bewahre diese Datei sicher auf.', 'Neu erstellte Codes ersetzen alle bisherigen Codes.', ''].join('\r\n');
        const url = URL.createObjectURL(new Blob([text], {type:'text/plain;charset=utf-8'}));
        const link = document.createElement('a'); link.href = url;
        link.download = 'produktionsportal-wiederherstellungscodes.txt';
        document.body.append(link); link.click(); link.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    });
})();
