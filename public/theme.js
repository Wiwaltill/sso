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
    document.addEventListener('DOMContentLoaded', () => {
        const picker = document.getElementById('personal-theme');
        if (!picker) return;
        picker.value = selected;
        picker.addEventListener('change', () => {
            selected = picker.value;
            try {
                localStorage.setItem(key, selected);
            } catch {
                // Apply the choice for this page even without storage.
            }
            apply();
        });
    });
})();
