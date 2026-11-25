async function request(url, options) {
    const response = await fetch(url, options);
    if (response.redirected) {
        window.location.assign(response.url);
        return;
    }
    if (response.status === 204) return {};
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        throw new Error(Object.values(data.errors ?? {}).flat()[0] ?? data.message ?? 'La operación con la passkey no se pudo completar.');
    }
    return data;
}

for (const form of document.querySelectorAll('[data-passkey]')) {
    const status = form.querySelector('[data-passkey-status]');
    const button = form.querySelector('button');
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const registering = form.dataset.passkey === 'register';
        const method = registering ? 'parseCreationOptionsFromJSON' : 'parseRequestOptionsFromJSON';
        const parser = window.PublicKeyCredential?.[method];
        if (!window.isSecureContext || !parser) {
            status.textContent = 'Este navegador no admite passkeys aquí.';
            return;
        }
        button.disabled = true;
        status.textContent = 'Esperando confirmación del dispositivo…';
        try {
            const data = await request(form.dataset.options, {headers: {Accept: 'application/json'}});
            if (!data) return;
            const publicKey = parser.call(PublicKeyCredential, data.options);
            const credential = await navigator.credentials[registering ? 'create' : 'get']({publicKey});
            if (!credential) throw new Error('No se recibió una passkey.');
            const payload = {credential: credential.toJSON()};
            if (registering) payload.name = form.elements.name.value;
            if (form.dataset.passkey === 'login') payload.remember = Boolean(document.querySelector('[name="remember"]')?.checked);
            const result = await request(form.action, {
                method: 'POST',
                headers: {Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': form.elements._token.value},
                body: JSON.stringify(payload),
            });
            if (!result) return;
            if (registering) window.location.reload();
            else window.location.assign(result.redirect ?? '/dashboard');
        } catch (error) {
            status.textContent = error.name === 'NotAllowedError' ? 'Se canceló la operación con la passkey.' : error.message;
        } finally {
            button.disabled = false;
        }
    });
}
