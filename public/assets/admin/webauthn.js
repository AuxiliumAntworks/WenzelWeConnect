(function () {
  'use strict';

  function base64urlToBuffer(base64url) {
    var padded = base64url.replace(/-/g, '+').replace(/_/g, '/');
    var padLength = (4 - (padded.length % 4)) % 4;
    padded += '='.repeat(padLength);
    var raw = window.atob(padded);
    var buffer = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i++) {
      buffer[i] = raw.charCodeAt(i);
    }
    return buffer.buffer;
  }

  function bufferToBase64url(buffer) {
    var bytes = new Uint8Array(buffer);
    var binary = '';
    for (var i = 0; i < bytes.byteLength; i++) {
      binary += String.fromCharCode(bytes[i]);
    }
    return window.btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  }

  function showError(elementId, message) {
    var el = document.getElementById(elementId);
    if (!el) {
      window.alert(message);
      return;
    }
    el.textContent = message;
    el.hidden = false;
  }

  function checkSupport(errorElementId) {
    if (!window.PublicKeyCredential || !navigator.credentials) {
      showError(errorElementId, 'Dieser Browser unterstützt keine Geräte-Authentifizierung (WebAuthn/Passkeys). Bitte einen aktuellen Browser (Chrome, Safari, Edge) verwenden.');
      return false;
    }
    return true;
  }

  async function postJson(url, payload, csrfToken) {
    payload = Object.assign({ csrf: csrfToken || '' }, payload);
    var response = await fetch(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken || '' },
      credentials: 'same-origin',
      body: JSON.stringify(payload),
    });
    var text = await response.text();
    try {
      return JSON.parse(text);
    } catch (e) {
      return { ok: false, error: 'Unerwartete Antwort vom Server (HTTP ' + response.status + '). Sitzung eventuell abgelaufen. Bitte Seite neu laden. Details: ' + text.slice(0, 200) };
    }
  }

  window.wenzelDevicePairingStart = async function (optionsJson, currentUrl, csrfToken) {
    if (!checkSupport('device-pairing-error')) return;
    try {
      var options = JSON.parse(optionsJson);
      options.challenge = base64urlToBuffer(options.challenge);
      options.user.id = base64urlToBuffer(options.user.id);
      (options.excludeCredentials || []).forEach(function (c) { c.id = base64urlToBuffer(c.id); });

      var credential = await navigator.credentials.create({ publicKey: options });
      var transports = (credential.response.getTransports && credential.response.getTransports()) || [];
      var payload = {
        credential: {
          id: credential.id,
          rawId: bufferToBase64url(credential.rawId),
          type: credential.type,
          authenticatorAttachment: credential.authenticatorAttachment || null,
          response: {
            clientDataJSON: bufferToBase64url(credential.response.clientDataJSON),
            attestationObject: bufferToBase64url(credential.response.attestationObject),
            transports: transports,
          },
        },
      };

      var result = await postJson(currentUrl, payload, csrfToken);
      if (result.ok) {
        window.location.href = result.redirect || '/system/login/';
      } else {
        showError('device-pairing-error', result.error || 'Registrierung fehlgeschlagen.');
      }
    } catch (err) {
      showError('device-pairing-error', 'Registrierung abgebrochen oder fehlgeschlagen: ' + (err && err.message ? err.message : err));
    }
  };

  window.wenzelDeviceVerifyStart = async function (optionsJson, currentUrl, csrfToken) {
    if (!checkSupport('device-verify-error')) return;
    try {
      var options = JSON.parse(optionsJson);
      options.challenge = base64urlToBuffer(options.challenge);
      (options.allowCredentials || []).forEach(function (c) { c.id = base64urlToBuffer(c.id); });

      var assertion = await navigator.credentials.get({ publicKey: options });
      var payload = {
        credential: {
          id: assertion.id,
          rawId: bufferToBase64url(assertion.rawId),
          type: assertion.type,
          response: {
            clientDataJSON: bufferToBase64url(assertion.response.clientDataJSON),
            authenticatorData: bufferToBase64url(assertion.response.authenticatorData),
            signature: bufferToBase64url(assertion.response.signature),
          },
        },
      };

      var result = await postJson(currentUrl, payload, csrfToken);
      if (result.ok) {
        window.location.href = result.redirect || '/system/';
      } else {
        showError('device-verify-error', result.error || 'Geräte-Bestätigung fehlgeschlagen.');
      }
    } catch (err) {
      showError('device-verify-error', 'Bestätigung abgebrochen oder fehlgeschlagen: ' + (err && err.message ? err.message : err));
    }
  };
})();
