(() => {
    const markChanged = editor => editor.querySelector('[name="role_rows_present"]').dispatchEvent(new Event('input', { bubbles: true }));
    const update = editor => {
        const count = editor.querySelectorAll('[data-role-list] > [data-role-row]').length;
        editor.querySelector('[data-role-empty]').hidden = count > 0;
        editor.querySelector('[data-role-add]').disabled = count >= 50;
    };
    document.addEventListener('click', event => {
        const button = event.target instanceof Element ? event.target.closest('[data-role-add], [data-role-remove]') : null;
        const editor = button?.closest('[data-role-editor]');
        if (!editor || button.disabled) return;
        if (button.hasAttribute('data-role-add')) {
            if (editor.querySelectorAll('[data-role-row]').length >= 50) return;
            const row = editor.querySelector('[data-role-template]').content.firstElementChild.cloneNode(true);
            editor.querySelector('[data-role-list]').append(row);
            row.querySelector('[data-role-label]').focus();
        } else {
            const row = button.closest('[data-role-row]');
            const next = row.nextElementSibling || row.previousElementSibling;
            row.remove();
            (next?.querySelector('[data-role-label]') || editor.querySelector('[data-role-add]')).focus();
        }
        update(editor); markChanged(editor);
    });
    document.addEventListener('input', event => {
        const field = event.target;
        if (!(field instanceof HTMLInputElement)) return;
        const row = field.closest('[data-role-row]');
        if (!row) return;
        const value = row.querySelector('[data-role-value]');
        if (field.hasAttribute('data-role-value')) value.dataset.manual = '1';
        if (field.hasAttribute('data-role-label') && !value.readOnly && !value.dataset.manual) {
            const slug = field.value.normalize('NFKD').replace(/[\u0300-\u036f]/g, '').replace(/ß/g, 'ss').toUpperCase().replace(/[^A-Z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 110);
            let candidate = field.value.trim() ? `ROLE_${slug || 'NEU'}` : '';
            const used = [...field.closest('[data-role-editor]').querySelectorAll('[data-role-value]')].filter(el => el !== value).map(el => el.value);
            const base = candidate; let suffix = 2;
            while (candidate && used.includes(candidate)) candidate = `${base}_${suffix++}`;
            value.value = candidate;
        }
        row.querySelector('summary').textContent = value.value ? `SAML-Kennung: ${value.value}` : 'SAML-Kennung · wird automatisch erstellt';
    });
})();
