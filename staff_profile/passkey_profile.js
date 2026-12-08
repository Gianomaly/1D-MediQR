(() => {
  const panel = document.getElementById('passkey-panel');
  if (!panel) return;

  const csrf = panel.dataset.csrf;
  const notice = document.getElementById('passkey-notice');
  const registerButton = document.getElementById('register-passkey');
  const enabledToggle = document.getElementById('passkey-enabled');
  const statusText = document.getElementById('passkey-status-text');

  function showNotice(message, isError = false) {
    notice.textContent = message;
    notice.style.display = 'block';
    notice.classList.toggle('error', isError);
    if (!isError) notice.classList.remove('error');
  }

  function base64urlToBuffer(value) {
    const normalized = value.replace(/-/g, '+').replace(/_/g, '/');
    const padded = normalized + '='.repeat((4 - normalized.length % 4) % 4);
    const binary = atob(padded);
    const bytes = new Uint8Array(binary.length);
    for (let i = 0; i < binary.length; i++) bytes[i] = binary.charCodeAt(i);
    return bytes.buffer;
  }

  function bufferToBase64url(value) {
    const bytes = new Uint8Array(value);
    let binary = '';
    for (const byte of bytes) binary += String.fromCharCode(byte);
    return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/g, '');
  }

  async function postJson(url, payload) {
    const response = await fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-Token': csrf
      },
      body: JSON.stringify(payload)
    });
    const result = await response.json();
    if (!response.ok || !result.success) {
      throw new Error(result.message || 'The request could not be completed.');
    }
    return result;
  }

  function serializeRegistration(credential) {
    const transports = typeof credential.response.getTransports === 'function'
      ? credential.response.getTransports()
      : [];
    return {
      id: credential.id,
      rawId: bufferToBase64url(credential.rawId),
      type: credential.type,
      authenticatorAttachment: credential.authenticatorAttachment,
      response: {
        clientDataJSON: bufferToBase64url(credential.response.clientDataJSON),
        attestationObject: bufferToBase64url(credential.response.attestationObject),
        transports
      },
      clientExtensionResults: credential.getClientExtensionResults()
    };
  }

  async function registerPasskey() {
    if (!window.PublicKeyCredential || !navigator.credentials) {
      showNotice('This browser does not support passkey registration. Try a current version of Chrome, Edge, Safari, or Firefox.', true);
      return;
    }

    registerButton.disabled = true;
    registerButton.textContent = 'Preparing registration...';
    try {
      const optionResult = await postJson('../webauthn/registration_options.php', {});
      const publicKey = optionResult.options;
      publicKey.challenge = base64urlToBuffer(publicKey.challenge);
      if (publicKey.user && publicKey.user.id) {
        publicKey.user.id = base64urlToBuffer(publicKey.user.id);
      }
      if (Array.isArray(publicKey.excludeCredentials)) {
        publicKey.excludeCredentials = publicKey.excludeCredentials.map(item => ({
          ...item,
          id: base64urlToBuffer(item.id)
        }));
      }

      showNotice('Follow your device prompt to create and verify your passkey.');
      const credential = await navigator.credentials.create({ publicKey });
      if (!credential) throw new Error('No passkey was created.');

      await postJson('../webauthn/verify_registration.php', {
        credential: serializeRegistration(credential),
        deviceName: (navigator.platform || 'This device').slice(0, 150)
      });
      showNotice('Passkey registered successfully. Refreshing your profile...');
      window.location.reload();
    } catch (error) {
      showNotice(error.name === 'NotAllowedError'
        ? 'Passkey registration was cancelled or timed out. You can try again.'
        : (error.message || 'Unable to register this passkey.'), true);
    } finally {
      registerButton.disabled = false;
      registerButton.innerHTML = '<i class="fa-solid fa-plus"></i> Register this device';
    }
  }

  registerButton.addEventListener('click', registerPasskey);

  enabledToggle.addEventListener('change', async () => {
    const desired = enabledToggle.checked;
    enabledToggle.disabled = true;
    try {
      const result = await postJson('../webauthn/manage_credentials.php', {
        action: 'toggle',
        enabled: desired
      });
      showNotice(result.message);
      statusText.textContent = (result.enabled ? 'Enabled' : 'Disabled') + ' · ' + statusText.textContent.split('·').pop().trim();
    } catch (error) {
      enabledToggle.checked = !desired;
      showNotice(error.message, true);
    } finally {
      enabledToggle.disabled = false;
    }
  });

  document.querySelectorAll('.remove-passkey').forEach(button => {
    button.addEventListener('click', async () => {
      if (!window.confirm('Remove this passkey from your MediQR account? You will no longer be able to use it to sign in.')) return;
      button.disabled = true;
      try {
        const result = await postJson('../webauthn/manage_credentials.php', {
          action: 'remove',
          credentialId: button.dataset.id
        });
        showNotice(result.message);
        window.location.reload();
      } catch (error) {
        showNotice(error.message, true);
        button.disabled = false;
      }
    });
  });
})();