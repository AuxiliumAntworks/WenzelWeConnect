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

/* Translogica-Import (Paket C, 19.11.2026): Bestätigung vor schreibenden Aktionen, Livesuche „Zuordnen“, Pflichtauswahl. */
(function () {
  'use strict';
  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!(form instanceof HTMLFormElement)) return;
    var submitter = event.submitter;
    var message = submitter && submitter.getAttribute('data-tl-confirm');
    if (message && !window.confirm(message)) { event.preventDefault(); return; }
    if (form.hasAttribute('data-tl-assign')) {
      var value = form.querySelector('[data-tl-assign-value]');
      var search = form.querySelector('[data-tl-assign-search]');
      if (value && search && !value.value) {
        event.preventDefault();
        search.setAttribute('aria-invalid', 'true');
        search.closest('.wc-field') && search.closest('.wc-field').classList.add('wc-field--error');
        search.setCustomValidity('Bitte ein Unternehmen aus der Trefferliste auswählen.');
        search.reportValidity();
        search.focus();
        return;
      }
    }
    if (submitter && submitter.tagName === 'BUTTON') {
      window.setTimeout(function () { submitter.disabled = true; }, 0);
    }
  }, true);
  function mount(form) {
    if (!window.WenzelCompanyPicker || form.dataset.tlAssignReady) return;
    var search = form.querySelector('[data-tl-assign-search]');
    var value = form.querySelector('[data-tl-assign-value]');
    if (!search || !value) return;
    form.dataset.tlAssignReady = '1';
    window.WenzelCompanyPicker.mount({
      input: search, value: value, label: 'Zuordnen zu Unternehmen',
      search: function (q, signal) {
        return fetch('/system/customers/search?q=' + encodeURIComponent(q), {credentials: 'same-origin', cache: 'no-store', signal: signal, headers: {Accept: 'application/json'}})
          .then(function (r) { if (!r.ok) throw new Error('Suche fehlgeschlagen'); return r.json(); })
          .then(function (data) { return (data && data.items) || []; });
      },
      onSelect: function () {
        search.removeAttribute('aria-invalid'); search.setCustomValidity('');
        search.closest('.wc-field') && search.closest('.wc-field').classList.remove('wc-field--error');
      }
    });
  }
  // Livesuche erst beim Aufklappen der Detailzeile einrichten (viele Zeilen je Seite).
  document.addEventListener('click', function (event) {
    var target = event.target;
    if (!(target instanceof Element)) return;
    var row = target.closest('tr.wc-tl-sync__row');
    var detail = row && row.nextElementSibling;
    if (detail) window.setTimeout(function () { detail.querySelectorAll('[data-tl-assign]').forEach(mount); }, 0);
  });
  if (location.hash.indexOf('#tl-') === 0) {
    var row = document.getElementById(decodeURIComponent(location.hash.slice(1)));
    var toggle = row && row.querySelector('[data-tl-sync-toggle]');
    if (toggle && toggle.getAttribute('aria-expanded') !== 'true') toggle.click();
  }
})();
