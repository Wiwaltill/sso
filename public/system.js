const brandForm = document.getElementById('brand-form');
const preview = document.getElementById('brand-preview');
const previewLogo = preview.querySelector('img');
const savedLogo = previewLogo.getAttribute('src');
const logoInput = brandForm.elements.logo;
let previewUrl;

function ink(hex) {
    const [r, g, b] = hex.slice(1).match(/../g).map(channel => {
        const value = parseInt(channel, 16) / 255;
        return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
    });
    return 1.05 / (0.2126 * r + 0.7152 * g + 0.0722 * b + 0.05) >= 4.5 ? '#fff' : '#111';
}

function updatePreview() {
    const color = brandForm.elements.header_color.value;
    if (/^#[0-9a-f]{6}$/i.test(color)) {
        preview.style.setProperty('--portal-header', color);
        preview.style.setProperty('--portal-header-ink', ink(color));
    }
    const primary = brandForm.elements.primary_color.value;
    if (/^#[0-9a-f]{6}$/i.test(primary)) {
        preview.style.setProperty('--portal-primary', primary);
        preview.style.setProperty('--portal-primary-ink', ink(primary));
    }
    const background = brandForm.elements.background_color.value;
    if (/^#[0-9a-f]{6}$/i.test(background)) {
        preview.style.setProperty('--portal-background', background);
        preview.style.setProperty('--portal-background-ink', ink(background));
    } else if (background === '') {
        preview.style.setProperty('--portal-background', 'var(--bs-tertiary-bg)');
        preview.style.setProperty('--portal-background-ink', 'var(--bs-body-color)');
    }
    const name = brandForm.elements.company_name.value.trim();
    preview.querySelector('strong').textContent = name ? name + ' · Produktionsportal' : 'Produktionsportal';
    const logo = previewUrl || (brandForm.elements.remove_logo?.checked ? null : savedLogo);
    previewLogo.hidden = !logo;
    if (logo) previewLogo.setAttribute('src', logo);
    else previewLogo.removeAttribute('src');
}

for (const field of brandForm.querySelectorAll('[data-color-field]')) {
    const picker = field.querySelector('[data-color-picker]');
    const hex = field.querySelector('[data-color-hex]');
    picker.addEventListener('input', () => { hex.value = picker.value; });
    hex.addEventListener('input', () => {
        if (/^#[0-9a-f]{6}$/i.test(hex.value)) picker.value = hex.value.toLowerCase();
    });
    function setColor(color) {
        hex.value = color;
        picker.value = color || '#f8f9fa';
        updatePreview();
    }
    field.querySelector('[data-color-reset]').addEventListener('click', () => setColor(field.dataset.colorDefault));
    for (const swatch of field.querySelectorAll('[data-color-swatch]')) {
        swatch.style.backgroundColor = swatch.dataset.colorSwatch;
        swatch.hidden = false;
        swatch.addEventListener('click', () => setColor(swatch.dataset.colorSwatch));
    }
}
brandForm.addEventListener('input', updatePreview);
logoInput.addEventListener('change', () => {
    if (previewUrl) URL.revokeObjectURL(previewUrl);
    const file = logoInput.files[0];
    previewUrl = file && ['image/png', 'image/jpeg', 'image/webp'].includes(file.type)
        ? URL.createObjectURL(file)
        : null;
    updatePreview();
});
for (const button of document.querySelectorAll('[data-remove-service]')) {
    button.addEventListener('click', event => {
        if (!confirm('Diesen Dienst aus dem Portal entfernen?')) event.preventDefault();
    });
}
