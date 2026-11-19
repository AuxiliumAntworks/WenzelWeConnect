/*
 * Schutz vor stillem Datenverlust durch abgeschnittene Formulare (Nutzerauftrag 13.11.2026, alle Mandanten).
 * Zählt vor dem Absenden die Formularwerte wie der Server (jedes Name/Wert-Paar, gleichnamige Felder einzeln)
 * und hält das Absenden an, wenn PHP (max_input_vars) Werte verwerfen würde. Die Seite bleibt mit allen
 * Eingaben stehen. Die Serverprüfung App\Security\InputLimitGuard bleibt verbindlich.
 */
(function () {
  'use strict';

  var script = document.currentScript;
  var limit = parseInt(script && script.getAttribute('data-max-input-vars'), 10);
  if (!Number.isFinite(limit) || limit <= 0 || typeof FormData !== 'function') return;

  function method(form, submitter) {
    var value = submitter && submitter.hasAttribute && submitter.hasAttribute('formmethod') ? submitter.getAttribute('formmethod') : form.getAttribute('method');
    return String(value || 'get').toLowerCase();
  }

  function count(form, submitter) {
    var data;
    try { data = submitter ? new FormData(form, submitter) : new FormData(form); } catch (e) { data = new FormData(form); }
    var n = 0;
    data.forEach(function () { n++; });
    return n;
  }

  function formatted(value) {
    // Tausenderpunkt wie die Servermeldung (number_format … ',', '.').
    return String(Math.trunc(Number(value) || 0)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  }

  function report(total) {
    var message = 'Das Formular enthält ' + formatted(total) + ' Felder, der Server nimmt höchstens ' + formatted(limit)
      + ' an. Es wurde nichts gesendet und nichts gespeichert; die Eingaben bleiben auf der Seite. '
      + 'Bitte die Inhalte auf mehrere Speichervorgänge verteilen oder die Systembetreuung informieren.';
    if (window.WenzelToast && typeof window.WenzelToast.show === 'function') {
      window.WenzelToast.show({ status: 'danger', title: 'Formular zu groß', message: message, timeout: 30000 });
    } else {
      window.alert(message);
    }
  }

  /** true = Absenden zulässig. */
  function allowed(form, submitter) {
    if (!(form instanceof HTMLFormElement) || method(form, submitter) !== 'post') return true;
    var total = count(form, submitter);
    if (total <= limit) return true;
    report(total);
    return false;
  }

  window.addEventListener('submit', function (event) {
    if (allowed(event.target, event.submitter || null)) return;
    event.preventDefault();
    event.stopImmediatePropagation();
  }, true);

  // form.submit() löst kein submit-Ereignis aus (z. B. nach asynchroner Editor-Übernahme).
  var nativeSubmit = HTMLFormElement.prototype.submit;
  HTMLFormElement.prototype.submit = function () {
    if (!allowed(this, null)) return;
    return nativeSubmit.apply(this, arguments);
  };

  window.WenzelInputLimit = { limit: limit, count: count, allowed: allowed };
})();
