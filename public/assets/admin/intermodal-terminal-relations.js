(function () {
  'use strict';
  // Relationen auf /system/settings/intermodal-terminals (Nutzerauftrag 25.11.2026):
  // Feldfehler nach der globalen Pflichtfeldregel; die Prüfung am Server bleibt verbindlich.
  var form = document.querySelector('[data-relation-form]');
  if (!form) return;

  function errorFor(field) {
    return document.getElementById('relation-' + field.name + '-error');
  }

  function setError(field, message) {
    var error = errorFor(field);
    if (!error) {
      error = document.createElement('div');
      error.className = 'wc-field__error';
      error.id = 'relation-' + field.name + '-error';
      error.setAttribute('role', 'alert');
      field.insertAdjacentElement('afterend', error);
    }
    error.textContent = message;
    error.hidden = false;
    field.setAttribute('aria-invalid', 'true');
    field.setAttribute('aria-describedby', error.id);
  }

  function clearError(field) {
    var error = errorFor(field);
    if (error) error.hidden = true;
    field.removeAttribute('aria-invalid');
    field.removeAttribute('aria-describedby');
  }

  function focusFirstError() {
    var first = form.querySelector('[aria-invalid="true"]');
    if (!first) return;
    first.scrollIntoView({ block: 'center', behavior: 'auto' });
    first.focus({ preventScroll: true });
  }

  var from = form.elements.from_terminal_id;
  var to = form.elements.to_terminal_id;

  form.querySelectorAll('[data-relation-required], input.uk-input').forEach(function (field) {
    field.addEventListener('change', function () {
      if (field.getAttribute('aria-invalid') !== 'true') return;
      if (field.value !== '' && !(field === to && from && from.value !== '' && from.value === to.value)) clearError(field);
    });
  });

  // Capture-Phase: läuft vor dem Editor.js-Absendehandler des Formulars.
  document.addEventListener('submit', function (event) {
    if (event.target !== form) return;
    if (event.submitter && event.submitter.hasAttribute('data-relation-delete')) return;
    // Servermeldungen (z. B. Duplikat) neu prüfen lassen, statt das Absenden zu blockieren.
    form.querySelectorAll('[aria-invalid="true"]').forEach(clearError);
    if (from && from.value === '') setError(from, 'Bitte einen Start-Umschlagplatz wählen.');
    if (to && to.value === '') setError(to, 'Bitte einen Ziel-Umschlagplatz wählen.');
    else if (to && from && from.value !== '' && to.value === from.value) setError(to, 'Start und Ziel müssen verschiedene Umschlagplätze sein.');
    if (form.querySelector('[aria-invalid="true"]')) {
      event.preventDefault();
      event.stopImmediatePropagation();
      focusFirstError();
    }
  }, true);

  focusFirstError();
})();
