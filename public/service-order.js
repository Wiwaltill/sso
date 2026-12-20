(() => {
    let dragged = null;
    function update(form, changed = false) {
        const rows = [...form.querySelectorAll('[data-order-item]')];
        const input = form.querySelector('input[name="order"]');
        input.value = JSON.stringify(rows.map(row => row.dataset.orderItem));
        rows.forEach((row, index) => {
            row.querySelector('[data-order-move="up"]').disabled = index === 0;
            row.querySelector('[data-order-move="down"]').disabled = index === rows.length - 1;
        });
        if (changed) {
            input.dispatchEvent(new Event('input', { bubbles: true }));
            form.querySelector('[data-order-status]').textContent = 'Reihenfolge geändert. Zum Übernehmen bitte speichern.';
        }
    }
    const initialize = () => document.querySelectorAll('[data-service-order]').forEach(form => update(form));
    initialize();
    document.addEventListener('portal:updated', initialize);
    document.addEventListener('click', event => {
        const button = event.target.closest('[data-order-move]');
        const form = button?.closest('[data-service-order]');
        if (!form) return;
        const row = button.closest('[data-order-item]');
        if (button.dataset.orderMove === 'up' && row.previousElementSibling) row.parentNode.insertBefore(row, row.previousElementSibling);
        else if (button.dataset.orderMove === 'down' && row.nextElementSibling) row.parentNode.insertBefore(row.nextElementSibling, row);
        else return;
        update(form, true);
        (button.disabled ? row.querySelector('[data-order-move]:not(:disabled)') : button)?.focus();
    });
    document.addEventListener('dragstart', event => {
        const handle = event.target.closest('[data-order-handle]');
        if (!handle?.closest('[data-service-order]')) return;
        dragged = handle.closest('[data-order-item]');
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', dragged.dataset.orderItem);
        dragged.classList.add('opacity-50');
    });
    document.addEventListener('dragover', event => {
        const row = event.target.closest('[data-order-item]');
        if (!dragged || !row || row === dragged || row.parentNode !== dragged.parentNode) return;
        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';
        const after = event.clientY > row.getBoundingClientRect().top + row.getBoundingClientRect().height / 2;
        row.parentNode.insertBefore(dragged, after ? row.nextElementSibling : row);
        update(row.closest('form'), true);
    });
    document.addEventListener('drop', event => {
        if (dragged && event.target.closest('[data-service-order]') === dragged.closest('form')) event.preventDefault();
    });
    document.addEventListener('dragend', () => { dragged?.classList.remove('opacity-50'); dragged = null; });
})();
