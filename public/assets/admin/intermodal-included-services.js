/* Einstellungen → Intermodal: Katalog „Enthaltene Leistungen“ (Zeilen hinzufügen/entfernen). */
(function () {
  'use strict';
  var form = document.querySelector('[data-included-services-form]');
  if (!form) return;
  var body = form.querySelector('[data-included-rows]');
  var template = form.querySelector('[data-included-template]');
  var empty = form.querySelector('[data-included-empty]');
  var counter = 1000;
  function sync() { if (empty) empty.hidden = body.querySelectorAll('[data-included-row]').length > 0; }
  form.addEventListener('click', function (ev) {
    if (ev.target.closest('[data-included-add]')) {
      body.insertAdjacentHTML('beforeend', template.innerHTML.replace(/__ROW__/g, String(counter++)));
      var row = body.lastElementChild;
      sync();
      if (row) row.querySelector('[name$="[label]"]').focus();
      return;
    }
    var remove = ev.target.closest('[data-included-remove]');
    if (remove) { remove.closest('tr').remove(); sync(); }
  });
  sync();
})();
