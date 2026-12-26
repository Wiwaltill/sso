'use strict';
(() => {
    const decode = value => {
        const base64 = value.replace(/-/g, '+').replace(/_/g, '/');
        return Uint8Array.from(atob(base64 + '='.repeat((4 - base64.length % 4) % 4)), c => c.charCodeAt(0));
    };
    const encode = value => btoa(String.fromCharCode(...new Uint8Array(value))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    document.addEventListener('click', async event => {
        const button = event.target.closest('[data-passkey]');
        if (!button || button.disabled) return;
        const form = button.closest('form');
        const status = form.querySelector('[data-passkey-status]');
        const primary = button.hasAttribute('data-passkey-login');
        const report = message => { status.textContent = message; };
        if (!window.PublicKeyCredential || !navigator.credentials) { report(primary?'Dieser Browser unterstützt keine Passkeys. Nutze Benutzername und Passwort.':'Dieser Browser unterstützt keine Passkeys. Nutze einen Authenticator- oder Wiederherstellungscode.'); return; }
        button.disabled = true;
        try {
            // Named controls can shadow form.action. Read the actual HTML attribute.
            const target = new URL(form.getAttribute('action') || location.href, document.baseURI);
            if (target.origin !== location.origin) throw new Error('Die Passkey-Anfrage muss innerhalb des Portals bleiben.');
            const send = async data => {
                const response = await fetch(target.href, {method: 'POST', credentials: 'same-origin', redirect: 'error', headers: {'X-Portal-Async': '1'}, body: data});
                if (!response.headers.get('content-type')?.includes('application/json')) throw new Error('Die Passkey-Anfrage konnte nicht verarbeitet werden. Bitte lade die Seite neu.');
                const result = await response.json();
                if (!response.ok) throw new Error(result.message || 'Die Passkey-Prüfung ist fehlgeschlagen.');
                return result;
            };
            const data = primary ? new FormData() : new FormData(form);
            if(primary){for(const name of ['csrf','return_to'])data.set(name,form.elements[name].value);if(form.elements.remember.checked)data.set('remember','1');}
            data.set('action',primary?'passkey_login_options':'passkey_options');
            const args = await send(data);
            const key = args.options.publicKey;
            key.challenge = decode(key.challenge);
            if (key.user) key.user.id = decode(key.user.id);
            for (const list of [key.allowCredentials, key.excludeCredentials]) for (const entry of list || []) entry.id = decode(entry.id);
            report('Bitte bestätige die Anfrage auf deinem Gerät.');
            const credential = args.register ? await navigator.credentials.create({publicKey: key}) : await navigator.credentials.get({publicKey: key});
            const verify = new FormData();
            verify.set('csrf', args.csrf); verify.set('action',primary?'passkey_login_verify':'passkey_verify');
            verify.set('rawId', encode(credential.rawId));
            verify.set('clientDataJSON', encode(credential.response.clientDataJSON));
            for (const field of ['attestationObject', 'authenticatorData', 'signature']) if (credential.response[field]) verify.set(field, encode(credential.response[field]));
            if(credential.response.userHandle)verify.set('userHandle',encode(credential.response.userHandle));
            verify.set('key_name', data.get('key_name') || 'Passkey');
            const result = await send(verify);
            location.assign(result.destination || 'index.php?page=profile');
        } catch (error) {
            report(error.name === 'NotAllowedError' ? 'Passkey-Anfrage abgebrochen. Du kannst es erneut versuchen.' : error.message);
        } finally { button.disabled = false; }
    });
})();
