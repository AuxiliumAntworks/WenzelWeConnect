(function () {
  'use strict';
  const form = document.getElementById('device-request-form');
  if (!form) return;
  form.addEventListener('submit', async function (event) {
    event.preventDefault();
    const button = form.querySelector('button[type="submit"]');
    const error = document.getElementById('device-pairing-error');
    const csrf = form.querySelector('input[name="_csrf"]').value;
    button.disabled = true;
    error.hidden = true;
    try {
      const response = await fetch(form.action, {
        method: 'POST', credentials: 'same-origin',
        headers: {'Content-Type': 'application/json', 'X-CSRF-Token': csrf},
        body: JSON.stringify({action: 'options', label: form.elements.label.value, csrf: csrf})
      });
      if (!response.headers.get('Content-Type')?.includes('application/json')) {
        throw new Error('Die Sitzung ist abgelaufen. Bitte erneut anmelden.');
      }
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.error || 'Der Antrag konnte nicht gestartet werden.');
      await window.wenzelDevicePairingStart(JSON.stringify(result.options), form.action, csrf);
    } catch (failure) {
      error.textContent = failure.message || 'Der Antrag konnte nicht gestartet werden.';
      error.hidden = false;
    } finally {
      button.disabled = false;
    }
  });
})();
