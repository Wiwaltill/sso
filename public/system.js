const systemBindings = new WeakSet();
function initBrandUI() {
const brandForm = document.getElementById('brand-form');
if (!brandForm || systemBindings.has(brandForm)) return;
systemBindings.add(brandForm);
const preview = document.getElementById('brand-preview');
const previewLogo = preview.querySelector('img');
const savedLogo = previewLogo.getAttribute('src');
const logoInput = brandForm.elements.logo;
let previewUrl;

const hexColor = /^#[0-9a-f]{6}$/i;

function rgb(hex) {
    return hex.slice(1).match(/../g).map(channel => parseInt(channel, 16) / 255);
}

function luminance(hex) {
    const [r, g, b] = rgb(hex).map(value =>
        value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4
    );
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

function contrast(first, second) {
    const a = luminance(first);
    const b = luminance(second);
    return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
}

function ink(hex) {
    return contrast(hex, '#ffffff') >= 4.5 ? '#ffffff' : '#111111';
}

function toHsl(hex) {
    const [r, g, b] = rgb(hex);
    const max = Math.max(r, g, b);
    const min = Math.min(r, g, b);
    const delta = max - min;
    const l = (max + min) / 2;
    if (!delta) return {h: 0, s: 0, l: l * 100};
    const hue = max === r ? (g - b) / delta : max === g ? (b - r) / delta + 2 : (r - g) / delta + 4;
    return {h: (hue * 60 + 360) % 360, s: delta / (1 - Math.abs(2 * l - 1)) * 100, l: l * 100};
}

function toHex(h, s, l) {
    const lightness = l / 100;
    const amplitude = s / 100 * Math.min(lightness, 1 - lightness);
    const channels = [0, 8, 4].map(offset => {
        const k = (offset + h / 30) % 12;
        const value = lightness - amplitude * Math.max(-1, Math.min(k - 3, 9 - k, 1));
        return Math.round(255 * value).toString(16).padStart(2, '0');
    });
    return '#' + channels.join('').toUpperCase();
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
    const name = brandForm.elements.company_name.value.trim();
    preview.querySelector('strong').textContent = name ? name + ' · Produktionsportal' : 'Produktionsportal';
    const logo = previewUrl || (brandForm.elements.remove_logo?.checked ? null : savedLogo);
    previewLogo.hidden = !logo;
    if (logo) previewLogo.setAttribute('src', logo);
    else previewLogo.removeAttribute('src');
}

for (const field of brandForm.querySelectorAll('[data-color-field]')) {
    const hex = field.querySelector('[data-color-hex]');
    const details = field.querySelector('details');
    const chip = field.querySelector('[data-color-chip]');
    const label = field.querySelector('[data-color-label]');
    const status = field.querySelector('[data-color-contrast]');
    const sliders = [...field.querySelectorAll('[data-color-channel]')];

    function syncPicker(syncSliders = true) {
        const value = hex.value;
        if (!hexColor.test(value)) return;
        label.textContent = value.toUpperCase();
        chip.style.backgroundColor = value;
        status.replaceChildren();
        if (syncSliders) {
            const hsl = toHsl(value);
            for (const slider of sliders) slider.value = Math.round(hsl[slider.dataset.colorChannel]);
        }
        const primary = hex.name === 'primary_color';
        const textLabel = primary ? 'Buttontext' : 'Headertext';
        const results = [[textLabel, contrast(value, ink(value))]];
        if (primary) results.push(['Links auf Weiß', contrast(value, '#ffffff')], ['Links auf Dunkelgrau', contrast(value, '#212529')]);
        for (const [name, ratio] of results) {
            const readable = ratio >= 4.5;
            const line = document.createElement('div');
            line.className = readable ? 'text-body-secondary' : 'text-warning-emphasis';
            line.textContent = `${name}: ${ratio.toFixed(2).replace('.', ',')}:1 – ${readable ? 'gut lesbar' : 'geringer Kontrast'}`;
            const symbol = document.createElement('i');
            symbol.className = `bi ${readable ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill'} me-1`;
            symbol.setAttribute('aria-hidden', 'true');
            line.prepend(symbol);
            status.append(line);
        }
        if (results.some(([, ratio]) => ratio < 4.5)) {
            const hint = document.createElement('div');
            hint.className = 'text-body-secondary';
            hint.textContent = 'Richtwert: 4,5:1 für normalen Text. Speichern bleibt möglich.';
            status.append(hint);
        }
    }

    function setColor(color) {
        hex.value = color.toUpperCase();
        syncPicker();
        updatePreview();
    }

    hex.addEventListener('input', () => syncPicker());
    hex.addEventListener('invalid', () => { details.open = true; });
    for (const slider of sliders) {
        slider.addEventListener('input', () => {
            hex.value = toHex(...sliders.map(control => Number(control.value)));
            syncPicker(false);
        });
    }
    field.querySelector('[data-color-reset]').addEventListener('click', () => setColor(field.dataset.colorDefault));
    for (const swatch of field.querySelectorAll('[data-color-swatch]')) {
        swatch.style.backgroundColor = swatch.dataset.colorSwatch;
        swatch.addEventListener('click', () => setColor(swatch.dataset.colorSwatch));
    }
    syncPicker();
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

}
function initSystemActions() {
for (const button of document.querySelectorAll('[data-remove-service]')) {
    if (systemBindings.has(button)) continue;
    systemBindings.add(button);
    button.addEventListener('click', event => {
        if (!confirm('Diesen Dienst aus dem Portal entfernen?')) event.preventDefault();
    });
}

for (const picker of document.querySelectorAll('[data-service-icon-picker]')) {
    if (systemBindings.has(picker)) continue;
    systemBindings.add(picker);
    picker.addEventListener('change', event => {
        const tile = event.target.closest('.service-icon-option');
        if (!tile) return;
        picker.querySelector('[data-icon-preview]').textContent = tile.querySelector('.service-font-icon').textContent;
        picker.querySelector('[data-icon-label]').textContent = tile.querySelector('[data-icon-name]').textContent;
    });
}

for (const button of document.querySelectorAll('[data-rotate-service]')) {
    if (systemBindings.has(button)) continue;
    systemBindings.add(button);
    button.addEventListener('click', event => {
        if (!confirm('Schlüssel ersetzen? Der bisherige Schlüssel wird sofort ungültig.')) event.preventDefault();
    });
}

}
function initSystemUI() { initBrandUI(); initSystemActions(); }
initSystemUI();
document.addEventListener('portal:updated', initSystemUI);
