'use strict';
(() => {
    const transfer = document.querySelector('[data-portal-transfer]');
    const cancel = document.getElementById('portal-transfer-cancel');
    if (!transfer || !cancel) return;

    // Keep the handoff briefly visible and allow cancellation before navigation starts.
    const pending = setTimeout(() => {
        if (transfer instanceof HTMLFormElement) transfer.requestSubmit();
        else location.replace(transfer.href);
    }, 900);
    const stop = () => clearTimeout(pending);
    cancel.addEventListener('pointerdown', stop);
    cancel.addEventListener('focus', stop);
    cancel.addEventListener('click', stop);
    transfer.addEventListener('focusin', stop);
    transfer.addEventListener('pointerdown', stop);
    transfer.addEventListener('click', stop);
    transfer.addEventListener('submit', stop);
    window.addEventListener('pagehide', stop, {once: true});
})();
