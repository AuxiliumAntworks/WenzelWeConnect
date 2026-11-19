/*
 * Funktionspostfach in den Kunden-Ansprechpartner-Masken (Nutzerauftrag 19.11.2026, Layout freigegeben):
 * Checkbox „Funktionspostfach“ blendet Anrede, Titel, Vor- und Nachname sowie den Bereich „Details“ aus und zeigt
 * das Pflichtfeld „Bezeichnung“. Ausgeblendete Werte bleiben im Formular erhalten. Fehlermarkierung nach dem
 * globalen Pflichtfeldmuster (aria-invalid, Meldung am Feld); die Prüfung im Browser ersetzt nicht die Serverprüfung.
 */
(function () {
  'use strict';

  function setup(form) {
    var toggle = form.querySelector('[data-function-mailbox-toggle]');
    if (!toggle || toggle.dataset.functionMailboxReady === '1') return;
    toggle.dataset.functionMailboxReady = '1';
    var labelWrap = form.querySelector('[data-function-mailbox-field]');
    var labelInput = labelWrap ? labelWrap.querySelector('input') : null;
    var message = labelWrap ? labelWrap.querySelector('[data-function-mailbox-error]') : null;
    var personFields = Array.prototype.slice.call(form.querySelectorAll('[data-contact-person-field]'));
    var personOnly = Array.prototype.slice.call(form.querySelectorAll('[data-contact-person-only]'));
    var requiredControls = [];
    personFields.forEach(function (field) {
      Array.prototype.forEach.call(field.querySelectorAll('input,select,textarea'), function (control) {
        if (control.required) { requiredControls.push(control); }
      });
    });

    function setInvalid(invalid) {
      if (!labelInput) return;
      if (invalid) {
        labelInput.setAttribute('aria-invalid', 'true');
        if (message) message.hidden = false;
      } else {
        labelInput.removeAttribute('aria-invalid');
        if (message) message.hidden = true;
      }
    }

    function apply() {
      var mailbox = toggle.checked;
      personFields.forEach(function (field) { field.hidden = mailbox; });
      personOnly.forEach(function (field) { field.hidden = mailbox; });
      requiredControls.forEach(function (control) { control.required = !mailbox; });
      if (labelWrap) labelWrap.hidden = !mailbox;
      if (labelInput) {
        labelInput.required = mailbox;
        if (!mailbox) setInvalid(false);
      }
    }

    toggle.addEventListener('change', apply);
    if (labelInput) {
      labelInput.addEventListener('invalid', function () { setInvalid(true); });
      labelInput.addEventListener('input', function () { if (labelInput.value.trim() !== '') setInvalid(false); });
    }
    form.addEventListener('submit', function (event) {
      if (!toggle.checked || !labelInput || labelInput.value.trim() !== '') return;
      event.preventDefault();
      setInvalid(true);
      labelInput.scrollIntoView({ block: 'center' });
      labelInput.focus();
    });
    apply();
  }

  function init() {
    Array.prototype.forEach.call(document.querySelectorAll('form'), function (form) {
      if (form.querySelector('[data-function-mailbox-toggle]')) setup(form);
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
