(() => {
  const button = document.getElementById('biometric-trigger');
  const identifierInput = document.getElementById('passkey-identifier');
  const status = document.getElementById('passkey-status');
  const hub = document.querySelector('.scanner-hub');

  function setStatus(message, state = '') {
    status.textContent = message;
    status.classList.remove('loading', 'granted', 'error');
    if (state) status.classList.add(state);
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

  function serializeAssertion(credential) {
    return {
      id: credential.id,
      rawId: bufferToBase64url(credential.rawId),
      type: credential.type,
      authenticatorAttachment: credential.authenticatorAttachment,
      response: {
        clientDataJSON: bufferToBase64url(credential.response.clientDataJSON),
        authenticatorData: bufferToBase64url(credential.response.authenticatorData),
        signature: bufferToBase64url(credential.response.signature),
        userHandle: credential.response.userHandle ? bufferToBase64url(credential.response.userHandle) : null
      },
      clientExtensionResults: credential.getClientExtensionResults()
    };
  }

  async function signIn() {
    if (!window.PublicKeyCredential || !navigator.credentials) {
      setStatus('This browser does not support passkeys. Please use your password instead.', 'error');
      return;
    }
    const identifier = identifierInput.value.trim();
    if (!identifier) {
      setStatus('Enter your username or staff ID first.', 'error');
      identifierInput.focus();
      return;
    }

    button.disabled = true;
    hub.classList.add('scanning');
    setStatus('Preparing secure passkey verification...', 'loading');

    try {
      const optionsResponse = await fetch('../webauthn/authentication_options.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify({ identifier })
      });
      const optionsResult = await optionsResponse.json();
      if (!optionsResponse.ok || !optionsResult.success) {
        throw new Error(optionsResult.message || 'Unable to start passkey sign-in.');
      }

      const publicKey = optionsResult.options;
      publicKey.challenge = base64urlToBuffer(publicKey.challenge);
      if (Array.isArray(publicKey.allowCredentials)) {
        publicKey.allowCredentials = publicKey.allowCredentials.map(item => ({
          ...item,
          id: base64urlToBuffer(item.id)
        }));
      }

      setStatus('Follow your device prompt to verify your identity.', 'loading');
      const assertion = await navigator.credentials.get({ publicKey });
      if (!assertion) throw new Error('No passkey response was received.');

      setStatus('Verifying your passkey securely...', 'loading');
      const verifyResponse = await fetch('../webauthn/verify_authentication.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify({ credential: serializeAssertion(assertion) })
      });
      const verifyResult = await verifyResponse.json();
      if (!verifyResponse.ok || !verifyResult.success) {
        throw new Error(verifyResult.message || 'Passkey verification failed.');
      }

      hub.classList.remove('scanning');
      hub.classList.add('success');
      setStatus('Identity verified! Opening MediQR...', 'granted');
      window.location.assign(verifyResult.redirect || '../dashboard/dashboard.php');
    } catch (error) {
      hub.classList.remove('scanning');
      const message = error && error.name === 'NotAllowedError'
        ? 'Passkey verification was cancelled or timed out. Try again.'
        : (error.message || 'Passkey sign-in failed. Please use your password instead.');
      setStatus(message, 'error');
    } finally {
      button.disabled = false;
    }
  }

  button.addEventListener('click', signIn);
  identifierInput.addEventListener('keydown', event => {
    if (event.key === 'Enter') signIn();
  });
})();