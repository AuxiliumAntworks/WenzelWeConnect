/* Nutzerauftrag 11.11.2026: Tauschgebühren-Zeilen hinzufügen/entfernen und Pflichtfelder prüfen. */
(function () {
  'use strict';
  var PRICE = /^\s*(?:\d{1,3}(?:\.\d{3})+(?:,\d{1,3})?|\d{1,9}(?:[.,]\d{1,3})?)\s*$/;

  function clearError(field) {
    field.removeAttribute('aria-invalid');
    field.removeAttribute('aria-describedby');
    var message = field.parentNode.querySelector('[data-swap-fee-message]');
    if (message) message.remove();
  }

  function setError(field, text) {
    clearError(field);
    var message = document.createElement('div');
    message.className = 'wc-field__error';
    message.id = 'swapFeeError' + Math.random().toString(36).slice(2);
    message.setAttribute('data-swap-fee-message', '');
    message.textContent = text;
    field.setAttribute('aria-invalid', 'true');
    field.setAttribute('aria-describedby', message.id);
    field.parentNode.appendChild(message);
  }

  function init(container) {
    var body = container.querySelector('[data-swap-fee-rows]');
    var template = container.querySelector('[data-swap-fee-template]');
    var form = container.closest('form');
    if (!body || !template || !form) return;
    var next = body.querySelectorAll('[data-swap-fee-row]').length;

    function addRow() {
      var holder = document.createElement('tbody');
      holder.innerHTML = template.innerHTML.replace(/__INDEX__/g, String(next++));
      var row = holder.firstElementChild;
      body.appendChild(row);
      row.querySelector('[data-swap-fee-field="loading_unit"]').focus();
    }

    container.querySelector('[data-swap-fee-add]').addEventListener('click', addRow);
    body.addEventListener('click', function (event) {
      var button = event.target.closest('[data-swap-fee-remove]');
      if (!button) return;
      var row = button.closest('[data-swap-fee-row]');
      if (body.querySelectorAll('[data-swap-fee-row]').length > 1) {
        row.remove();
      } else {
        row.querySelectorAll('[data-swap-fee-field]').forEach(function (field) { field.value = ''; clearError(field); });
      }
    });
    body.addEventListener('input', function (event) {
      if (event.target.matches('[data-swap-fee-field]')) clearError(event.target);
    });

    // Capture: runs before the shared Editor.js submit handler.
    form.addEventListener('submit', function (event) {
      var first = null;
      body.querySelectorAll('[data-swap-fee-row]').forEach(function (row) {
        var unit = row.querySelector('[data-swap-fee-field="loading_unit"]');
        var price = row.querySelector('[data-swap-fee-field="price"]');
        var note = row.querySelector('[data-swap-fee-field="note"]');
        [unit, price].forEach(clearError);
        if (!unit.value.trim() && !price.value.trim() && !note.value.trim()) return;
        if (!unit.value.trim()) { setError(unit, 'Bitte das Lademittel angeben.'); first = first || unit; }
        if (!PRICE.test(price.value)) {
          setError(price, 'Bitte einen Preis mit höchstens drei Nachkommastellen angeben.');
          first = first || price;
        }
      });
      if (!first) return;
      event.preventDefault();
      event.stopImmediatePropagation();
      first.scrollIntoView({ block: 'center' });
      first.focus();
    }, true);
  }

  document.querySelectorAll('[data-swap-fees]').forEach(init);
})();
