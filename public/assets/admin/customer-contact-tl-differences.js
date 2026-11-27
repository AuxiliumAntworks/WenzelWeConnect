// Abweichungen aus Translogica (Nutzerentscheidung 20.11.2026): „Übernehmen / Ablehnen“ lädt die Seite neu. Sind im
// Bearbeitungsformular ungespeicherte Eingaben vorhanden, wird vorher nachgefragt, damit sie nicht unbemerkt verloren gehen.
(function () {
  'use strict';
  var actionForm = document.querySelector('[data-contact-tl-difference-form]');
  var editForm = document.querySelector('form.w-contact-edit-form');
  if (!actionForm || !editForm) return;
  var snapshot = function () {
    return Array.from(new FormData(editForm).entries()).map(function (entry) { return entry[0] + '=' + String(entry[1]); }).join('&');
  };
  var initial = snapshot();
  actionForm.addEventListener('submit', function (event) {
    if (snapshot() === initial) return;
    if (!window.confirm('Im Formular gibt es ungespeicherte Änderungen. Sie gehen verloren, wenn Sie jetzt fortfahren. Fortfahren?')) event.preventDefault();
  });
})();
