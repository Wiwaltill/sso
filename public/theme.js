(() => {
    const media = matchMedia('(prefers-color-scheme: dark)');
    const root = document.documentElement;
    const key = 'production-portal-theme';
    let selected = '';
    try {
        selected = localStorage.getItem(key) || '';
    } catch {
        // The portal theme is available without browser storage.
    }
    if (!['system', 'light', 'dark'].includes(selected)) selected = '';
    function apply() {
        const mode = selected || root.dataset.defaultTheme || 'system';
        root.dataset.bsTheme = mode === 'system' ? (media.matches ? 'dark' : 'light') : mode;
    }
    apply();
    media.addEventListener('change', apply);
    const boundPickers = new WeakSet();
    function initPicker() {
        const picker = document.getElementById('personal-theme');
        if (!picker || boundPickers.has(picker)) return;
        boundPickers.add(picker);
        const icon = picker.querySelector('summary [data-theme-icon]');
        const choices = picker.querySelectorAll('[data-theme-choice]');
        function updatePicker() {
            const mode = selected || root.dataset.defaultTheme || 'system';
            icon.dataset.themeIcon = mode;
            for (const choice of choices) {
                const active = choice.dataset.themeChoice === mode;
                choice.classList.toggle('active', active);
                choice.setAttribute('aria-pressed', String(active));
            }
        }
        updatePicker();
        for (const choice of choices) {
            choice.addEventListener('click', () => {
                selected = choice.dataset.themeChoice;
                try {
                    localStorage.setItem(key, selected);
                } catch {
                    // Apply the choice for this page even without storage.
                }
                apply();
                updatePicker();
            });
        }
    }
    document.addEventListener('DOMContentLoaded', initPicker);
    document.addEventListener('portal:updated', () => { apply(); initPicker(); });
})();
