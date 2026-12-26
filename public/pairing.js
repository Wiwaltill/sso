(() => {
    const next = document.querySelector('[data-pairing-continue]');
    if (next) location.replace(next.href);
})();
