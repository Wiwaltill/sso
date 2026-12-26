(() => {
    function render() {
        for (const image of document.querySelectorAll('img[data-totp-qr]')) {
            if (image.dataset.totpRendered === image.dataset.totpUri) continue;
            try {
                const code = qrcode(0, 'M');
                code.addData(image.dataset.totpUri);
                code.make();
                image.src = code.createDataURL(6);
                image.dataset.totpRendered = image.dataset.totpUri;
                image.hidden = false;
            } catch {
                image.removeAttribute('src');
                image.hidden = true;
            }
        }
    }
    document.addEventListener('portal:updated', render);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', render);
    else render();
})();
