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
    const icons = {system: 0xf042, light: 0xf185, dark: 0xf186};
    function apply() {
        const mode = selected || root.dataset.defaultTheme || 'system';
        root.dataset.bsTheme = mode === 'system' ? (media.matches ? 'dark' : 'light') : mode;
    }
    apply();
    media.addEventListener('change', apply);
    document.addEventListener('DOMContentLoaded', () => {
        const picker = document.getElementById('personal-theme');
        if (!picker) return;
        const icon = picker.querySelector('[data-theme-icon]');
        const choices = picker.querySelectorAll('[data-theme-choice]');
        function updatePicker() {
            const mode = selected || root.dataset.defaultTheme || 'system';
            icon.textContent = String.fromCodePoint(icons[mode]);
            for (const choice of choices) {
                const active = choice.dataset.themeChoice === selected;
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
    });
})();
