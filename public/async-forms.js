(() => {
    const pending = new WeakSet();
    const drafts = new WeakSet();
    for (const type of ['input','change']) document.addEventListener(type, event => {
        if (event.target.form) { drafts.add(event.target.form); event.target.form.querySelector('[data-saml-encryption-result]')?.replaceChildren(); }
    });
    const hasDraft = form => drafts.has(form) || pending.has(form) || [...form.elements].some(input => {
        if (input.type === 'file') return input.files?.length > 0;
        if (['checkbox','radio'].includes(input.type)) return input.checked !== input.defaultChecked;
        return 'defaultValue' in input && input.value !== input.defaultValue;
    });
    const structural = new Set(['mfa_setup','mfa_activate','mfa_disable','mfa_recovery','passkey_delete','session_revoke','account_delete','account','account_role','client_access','link_access','client_save','client_rotate','client_delete','saml_rotate','service_order','service','service_delete','sso_service','sso_remove','profile','remove_avatar','design']);
    const key = form => JSON.stringify([
        form.getAttribute('action'), form.id,
        ...[...form.querySelectorAll('input[type="hidden"]')].filter(el => ['id','client_id','service_id','action','app'].includes(el.name) && !(el.name === 'id' && form.querySelector('input[name="action"]')?.value === 'account')).map(el => [el.name,el.value]),
        ...[...form.querySelectorAll('button[name="action"]')].map(el => el.value),
    ]);
    function feedback(form, text, danger = false, warning = false) {
        window.PortalToast(text, danger ? 'danger' : warning ? 'warning' : 'success');
    }
    async function refresh(destination, submitted, action) {
        const response = await fetch(destination, { credentials: 'same-origin', cache: 'no-store' });
        if (!response.ok) throw Error('Gespeichert. Die Ansicht konnte nicht aktualisiert werden. Bitte später neu laden.');
        const fresh = new DOMParser().parseFromString(await response.text(), 'text/html');
        const next = fresh.querySelector('main');
        if (!next || fresh.querySelector('form[data-portal-login], input[name=action][value=mfa_verify]')) throw Error('Gespeichert. Bitte neu anmelden, um die Ansicht zu aktualisieren.');
        // Move untouched form nodes, retaining inputs, file selections and event listeners.
        const active=document.activeElement;
        const openDialogs = [...document.querySelectorAll('dialog[open]')].filter(el => !el.contains(submitted) || el.id === 'saml-idp-dialog').map(el => el.id);
        const retained = new Map([...document.querySelectorAll('main form')].filter(f => f !== submitted && hasDraft(f)).map(f => [key(f), f]));
        for (const form of next.querySelectorAll('form')) {
            const old = retained.get(key(form));
            if (old) {
                if (old.closest('details')?.open && form.closest('details')) form.closest('details').open = true;
                const oldAvatar = old.querySelector('.profile-avatar');
                const newAvatar = form.querySelector('.profile-avatar');
                if (oldAvatar && newAvatar) oldAvatar.replaceWith(newAvatar);
                const identity = key(form); form.replaceWith(old); retained.delete(identity);
            }
        }
        const opened = new Set([...document.querySelectorAll('main details[open]')].map(el => el.id).filter(Boolean));
        const scroll = window.scrollY;
        if(window.PortalUI)window.PortalUI.morph(document.querySelector('main'),next);else document.querySelector('main').replaceWith(next);
        if(active?.isConnected && document.querySelector('main').contains(active) && document.activeElement===document.body)active.focus({preventScroll:true});
        document.title = fresh.title;
        if (fresh.documentElement.dataset.defaultTheme) document.documentElement.dataset.defaultTheme = fresh.documentElement.dataset.defaultTheme;
        const nav = fresh.querySelector('nav.portal-navbar');
        if (nav) {const current=document.querySelector('nav.portal-navbar');if(current&&window.PortalUI)window.PortalUI.morph(current,nav);else current?.replaceWith(nav);}
        for (const id of opened) { const el = document.getElementById(id); if (el) el.open = true; }
        const style = document.querySelector('style[nonce]');
        if (style && fresh.querySelector('style')) style.textContent = fresh.querySelector('style').textContent;
        document.dispatchEvent(new Event('portal:updated'));
        for (const id of openDialogs) document.getElementById(id)?.showModal();
        window.scrollTo({ top: scroll, behavior: 'instant' });
        return [...(window.PortalUI?document.querySelector('main'):next).querySelectorAll('form')].find(f => key(f) === key(submitted));
    }
    document.addEventListener('submit', async event => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || form.method.toLowerCase() !== 'post') return;
        const url = new URL(form.getAttribute('action') || location.href, document.baseURI);
        if (url.origin !== location.origin || !['index.php','password.php'].includes(url.pathname.split('/').pop())) return;
        event.preventDefault();
        if (pending.has(form)) return;
        const button = event.submitter;
        const data = new FormData(form);
        if (button?.name) data.set(button.name, button.value);
        const action = data.get('action');
        if (action === 'account_delete' && data.get('confirm_delete') !== '1') {
            feedback(form, 'Die Sicherheitsabfrage ist noch nicht geladen. Bitte lade die Teamseite neu.', true);
            return;
        }
        if (action === 'saml_encryption_test') form.querySelector('[data-saml-encryption-result]')?.replaceChildren();
        pending.add(form);
        form.setAttribute('aria-busy','true');
        const progress = document.createElement('div');
        progress.className = 'small text-body-secondary';
        progress.setAttribute('role','status');
        progress.textContent = 'Wird verarbeitet …';
        form.append(progress);
        const buttons = [...form.querySelectorAll('button[type="submit"],button:not([type])')];
        const disabled = buttons.map(b => b.disabled);
        buttons.forEach(b => { b.disabled = true; });
        let output = form;
        try {
            const response = await fetch(url, { method:'POST', body:data, credentials:'same-origin', headers:{ 'X-Portal-Async':'1', 'Accept':'application/json' } });
            if (!(response.headers.get('content-type') || '').includes('application/json')) throw Error('Die Antwort konnte nicht verarbeitet werden. Deine Eingaben bleiben erhalten. Bitte vor erneutem Speichern den Status prüfen.');
            const result = await response.json();
            if (!response.ok) throw Error(result.message || 'Die Anfrage ist fehlgeschlagen.');
            if (result.encryption_test) {
                const target = form.querySelector('[data-saml-encryption-result]');
                if (target) {
                    const title = document.createElement('p'); title.className = 'fw-semibold text-success mb-2'; title.textContent = 'Portalprüfung erfolgreich';
                    const list = document.createElement('ul'); list.className = 'small mb-2';
                    for (const check of result.encryption_test.checks) { const item = document.createElement('li'); item.textContent = check; list.append(item); }
                    const fingerprint = document.createElement('p'); fingerprint.className = 'small text-break mb-2'; fingerprint.textContent = 'Geprüftes SP-Zertifikat · SHA-256: ' + result.encryption_test.fingerprint;
                    const scope = document.createElement('p'); scope.className = 'small text-body-secondary mb-0'; scope.textContent = result.encryption_test.scope;
                    target.replaceChildren(title,list,fingerprint,scope);
                }
            }
            if (result.setup_url) {
                const link = document.createElement('a'); link.className = 'btn btn-outline-primary';
                link.href = result.setup_url; link.target = '_blank'; link.rel = 'noopener noreferrer'; link.textContent = 'Einrichtung im Tool fortsetzen';
                form.querySelector('[data-tool-preview]').replaceChildren(link); link.focus();
            }
            if (result.metadata) {
                const preview = form.querySelector('[data-metadata-preview]');
                const label = document.createElement('label'); label.className = 'form-label d-block';
                label.textContent = 'Gefundener Dienst und ACS-Adresse – Auswahl übernehmen:';
                const select = document.createElement('select'); select.className = 'form-select';
                for (const [index, item] of result.metadata.entries()) {
                    const option = document.createElement('option'); option.value = String(index);
                    option.textContent = item.entity + ' → ' + item.callback; select.append(option);
                }
                const apply = () => {
                    const item = result.metadata[Number(select.value)];
                    form.querySelector('[data-saml-encryption-result]')?.replaceChildren();
                    let logoutField=form.querySelector('input[name=saml_logout_metadata]');
                    if(!logoutField){logoutField=document.createElement('input');logoutField.type='hidden';logoutField.name='saml_logout_metadata';form.append(logoutField);}
                    logoutField.value=JSON.stringify({entity:item.entity,single_logout:item.single_logout||{},signing_certificates:item.signing_certificates||[]});
                    const previousEntity = form.elements.saml_entity_id.value;
                    form.elements.saml_entity_id.value = item.entity;
                    form.elements.callback.value = item.callback;
                    form.elements.external_saml.checked = true;
                    form.elements.callback.closest('details').open = true;
                    const field = form.elements.saml_sp_certificate;
                    if (field) {
                        const declared = item.encryption_certificates || [];
                        const signingOnly = !declared.length && Boolean(item.signing_certificates?.length);
                        const certificates = declared.length ? declared : (item.signing_certificates || []);
                        if (previousEntity !== item.entity) field.value = '';
                        if (declared.length) field.value = declared[0].certificate;
                        preview.querySelector('[data-encryption-choice]')?.remove();
                        const choice = document.createElement('div'); choice.className = 'small text-break'; choice.dataset.encryptionChoice = '';
                        const explanation = document.createElement('p'); explanation.className = 'mb-2';
                        explanation.textContent = signingOnly
                            ? 'Das SP-Zertifikat ist in den Metadaten nur zur Signatur ausgewiesen. WordPress kann es so veröffentlichen, solange „Reject Unencrypted Assertions“ ausgeschaltet ist. Nur übernehmen, wenn die Anwendung dasselbe Schlüsselpaar auch zur Entschlüsselung verwendet.'
                            : declared.length ? 'Öffentliches SP-Verschlüsselungszertifikat übernommen. Vor dem Speichern prüfen.' : 'Kein Verschlüsselungszertifikat in diesen Metadaten. Ein vorhandenes Zertifikat derselben SP-Entity-ID bleibt erhalten; alternativ das öffentliche SP-Zertifikat manuell eintragen.';
                        choice.append(explanation);
                        if (certificates.length) {
                            const certSelect = document.createElement('select'); certSelect.className = 'form-select form-select-sm'; certSelect.setAttribute('aria-label',signingOnly ? 'SP-Signaturzertifikat auswählen' : 'SP-Verschlüsselungszertifikat auswählen');
                            certificates.forEach((cert,index) => {
                                const option = document.createElement('option'); option.value = String(index);
                                option.textContent = `SHA-256 ${cert.fingerprint} · gültig bis ${new Date(cert.expires * 1000).toLocaleDateString('de-DE')}${cert.valid_now === false ? ' · aktuell nicht gültig' : ''}`;
                                certSelect.append(option);
                            });
                            const adopt = () => { field.value = certificates[Number(certSelect.value)].certificate; field.closest('details').open = true; drafts.add(form); form.querySelector('[data-saml-encryption-result]')?.replaceChildren(); };
                            certSelect.addEventListener('change', () => { if (!signingOnly) adopt(); });
                            choice.append(certSelect);
                            if (signingOnly) {
                                const button = document.createElement('button'); button.type = 'button'; button.className = 'btn btn-sm btn-outline-secondary mt-2'; button.dataset.adoptSigningCertificate = '';
                                button.textContent = 'Zertifikat auch für Verschlüsselung übernehmen';
                                button.addEventListener('click', () => { adopt(); explanation.textContent = 'Öffentliches SP-Zertifikat ausdrücklich zur Verschlüsselung übernommen. Änderungen erst nach dem Speichern wirksam.'; });
                                choice.append(button);
                            } else field.closest('details').open = true;
                        }
                        preview.append(choice);
                    }
                    const logoutNote=document.createElement('p');logoutNote.className='small text-body-secondary mt-2';
                    const endpoint=item.single_logout?.redirect||item.single_logout?.post;
                    logoutNote.textContent=endpoint?`Zentrale SAML-Abmeldung: ${endpoint}. Wird mit dem Dienst gespeichert.`:'Diese Metadaten enthalten keinen SAML-Abmelde-Endpunkt. Die externe Sitzung kann damit nicht zentral beendet werden.';
                    preview.append(logoutNote);
                    drafts.add(form);
                };
                select.addEventListener('change', apply); label.append(select); preview.replaceChildren(label); apply();
                select.focus();
            }
            if (result.navigate) { location.assign(result.destination); return; }
            for (const csrf of document.querySelectorAll('input[name="csrf"]')) csrf.value = result.csrf;
            if (structural.has(action)) {
                try { output = await refresh(result.destination, form, action) || document.querySelector('main'); }
                catch (error) { feedback(form, error.message, true); return; }
            }
            feedback(output, result.message, false, result.warning);
            if (action === 'password') form.querySelectorAll('input[type="password"]').forEach(input => { input.value = ''; });
            if (action === 'mail_settings') {
                form.elements.mail_password.required = false;
            }
        } catch (error) {
            if (action === 'saml_encryption_test') {
                const target = form.querySelector('[data-saml-encryption-result]');
                if (target) { const message = document.createElement('p'); message.className = 'small text-danger mb-0'; message.textContent = error.message || 'Die Portalprüfung ist fehlgeschlagen.'; target.replaceChildren(message); }
            }
            feedback(output, error.message || 'Verbindungsfehler. Deine Eingaben bleiben erhalten. Bitte vor erneutem Speichern den Status prüfen.', true);
        } finally {
            progress.remove();
            pending.delete(form);
            form.removeAttribute('aria-busy');
            buttons.forEach((b,i) => { b.disabled = disabled[i]; });
        }
    });
})();
