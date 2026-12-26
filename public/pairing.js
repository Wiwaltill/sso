(() => {
    const next = document.querySelector('[data-pairing-continue]');
    if (next) location.replace(next.href);
    const copying = new WeakSet();
    document.addEventListener('click', async event => {
        const button = event.target instanceof Element ? event.target.closest('[data-copy-target]') : null;
        if (!button || button.disabled || copying.has(button)) return;
        const field = document.getElementById(button.dataset.copyTarget);
        if (!(field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement)) return;
        copying.add(button); button.disabled = true;
        try {
            if (!navigator.clipboard?.writeText) throw Error('Clipboard unavailable');
            await navigator.clipboard.writeText(field.value);
            window.PortalToast(`${button.dataset.copyLabel} kopiert.`);
        } catch {
            field.focus(); field.select();
            window.PortalToast('Automatisches Kopieren ist nicht verfügbar. Der Wert ist markiert; kopiere ihn mit Strg+C oder ⌘C.', 'warning');
        } finally { copying.delete(button); button.disabled = false; }
    });
})();
