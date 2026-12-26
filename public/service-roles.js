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
        row.querySelector('summary').textContent = value.value || 'Kennung · automatisch';
    });
})();

(() => {
    function sync(row) {
        const grant=row.querySelector('[data-service-grant]'), picker=row.querySelector('[data-role-picker]');
        if(!grant||!picker)return;
        picker.hidden=!grant.checked;
        if(!grant.checked)picker.open=false;
        const roles=[...picker.querySelectorAll('input[type="checkbox"]')];
        for(const role of roles)role.disabled=!grant.checked;
        const labels=roles.filter(role=>role.checked).map(role=>role.dataset.roleLabel);
        picker.querySelector('[data-role-caption]').textContent=labels.length>1?`${labels.length} Rollen`:(labels[0]||'Rollen auswählen');
        picker.querySelector('summary').setAttribute('aria-label','Dienstrollen auswählen'+(labels.length?': '+labels.join(', '):''));
    }
    function refresh(root=document){for(const row of root.querySelectorAll('[data-role-access]'))sync(row);}
    function place(picker){
        if(!picker.open||picker.hidden)return;
        const source=picker.querySelector('summary'), panel=picker.querySelector('.dropdown-menu'), rect=source.getBoundingClientRect();
        const width=document.documentElement.clientWidth;
        panel.style.left=Math.max(8,Math.min(rect.right-panel.offsetWidth,width-panel.offsetWidth-8))+'px';
        panel.style.top=(rect.bottom+4)+'px';
        window.PortalUI?.menu(panel,source,false);
    }
    document.addEventListener('change',event=>{const row=event.target.closest?.('[data-role-access]');if(row)sync(row);});
    document.addEventListener('toggle',event=>{
        const picker=event.target;if(!picker.matches?.('[data-role-picker]'))return;
        picker.querySelector('summary').setAttribute('aria-expanded',String(picker.open));
        if(picker.open){for(const other of document.querySelectorAll('[data-role-picker][open]'))if(other!==picker)other.open=false;requestAnimationFrame(()=>place(picker));}
    },true);
    document.addEventListener('click',event=>{for(const picker of document.querySelectorAll('[data-role-picker][open]'))if(!picker.contains(event.target))picker.open=false;});
    // Safari focuses the enclosing dialog before activating a checkbox; keep its menu open.
    document.addEventListener('focusin',event=>{for(const picker of document.querySelectorAll('[data-role-picker][open]'))if(!picker.contains(event.target)&&!event.target.contains?.(picker))picker.open=false;});
    document.addEventListener('keydown',event=>{const picker=event.target.closest?.('[data-role-picker]')||document.querySelector('[data-role-picker][open]');if(event.key==='Escape'&&picker?.open){event.preventDefault();event.stopPropagation();picker.open=false;picker.querySelector('summary').focus();}},true);
    window.addEventListener('resize',()=>{for(const picker of document.querySelectorAll('[data-role-picker][open]'))place(picker);});
    document.addEventListener('scroll',event=>{if(event.target.closest?.('.portal-role-options'))return;for(const picker of document.querySelectorAll('[data-role-picker][open]'))place(picker);},true);
    window.PortalServiceRoles={refresh};refresh();document.addEventListener('portal:updated',()=>refresh());
})();
