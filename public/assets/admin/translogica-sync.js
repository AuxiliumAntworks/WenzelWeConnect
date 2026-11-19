/* Translogica-Abgleich (19.11.2026): Detailzeile je Eintrag auf- und zuklappen. Übersichtszeile oder Pfeil-Button (Maus/Tastatur), aufgeklappter Bereich nicht klickbar. */
(function () {
  'use strict';
  var table = document.querySelector('.wc-tl-sync__table');
  if (!table) return;
  function toggle(button) {
    var open = button.getAttribute('aria-expanded') !== 'true';
    var detail = document.getElementById(button.getAttribute('aria-controls') || '');
    button.setAttribute('aria-expanded', open ? 'true' : 'false');
    button.setAttribute('title', open ? 'Details ausblenden' : 'Details anzeigen');
    if (detail) detail.hidden = !open;
    var row = button.closest('tr');
    if (row) row.classList.toggle('is-open', open);
  }
  // Klick auf die Übersichtszeile oder den Pfeil-Button klappt auf/zu (Nutzer 19.11.2026). Der aufgeklappte Bereich
  // reagiert nicht auf Klicks; markierter Text klappt nicht um, damit Inhalte kopiert werden können.
  table.addEventListener('click', function (event) {
    var target = event.target;
    if (!(target instanceof Element)) return;
    var button = target.closest('[data-tl-sync-toggle]');
    if (button) { toggle(button); return; }
    var row = target.closest('tr.wc-tl-sync__row');
    if (!row || target.closest('a, button, summary, details, input, select, textarea, label')) return;
    var selection = window.getSelection ? String(window.getSelection()) : '';
    if (selection !== '') return;
    var rowButton = row.querySelector('[data-tl-sync-toggle]');
    if (rowButton) toggle(rowButton);
  });
})();
