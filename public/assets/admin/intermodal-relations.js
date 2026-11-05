/* Intermodal-Baustein: Variante, Preiszeilen, Fixplätze, ADR und enthaltene Leistungen je Relation.
   Hinzufügen/Entfernen ganzer Relationen sowie Adressen bleibt beim gemeinsamen Spot-Formularscript. */
(function () {
  'use strict';
  var root = document.querySelector('[data-intermodal-form]');
  if (!root) return;
  var rowCounter = 1000;

  function relations() { return Array.prototype.slice.call(root.querySelectorAll('[data-intermodal-relation]')); }

  function relationPrefix(rel) {
    var field = rel.querySelector('[name^="spot_request_ftl_relations["]');
    var match = field && field.name.match(/^spot_request_ftl_relations\[[^\]]+\]/);
    return match ? match[0] : null;
  }

  function variant() {
    var checked = root.querySelector('[data-intermodal-variant-choice]:checked');
    return checked && checked.value === 'neutral' ? 'neutral' : 'direct';
  }

  function applyVariant(scope) {
    var neutral = variant() === 'neutral';
    root.dataset.intermodalVariant = neutral ? 'neutral' : 'direct';
    (scope || root).querySelectorAll('[data-intermodal-direct-only]').forEach(function (area) {
      area.hidden = neutral;
      // Neutral: Vor- und Nachlauf entfallen; deaktivierte Felder werden nicht gespeichert.
      area.querySelectorAll('input,select,textarea,button').forEach(function (el) { el.disabled = neutral; });
    });
  }

  function syncTitles() {
    relations().forEach(function (rel, idx) {
      var title = rel.querySelector('[data-intermodal-relation-title]');
      if (title) title.textContent = 'Relation ' + (idx + 1);
    });
  }

  function syncPrices(rel) {
    var rows = rel.querySelectorAll('[data-intermodal-price-row]');
    var empty = rel.querySelector('[data-intermodal-prices-empty]');
    if (empty) empty.hidden = rows.length > 0;
    var fixed = Array.prototype.some.call(rel.querySelectorAll('[data-intermodal-fixed-slot]'), function (el) { return el.value === '1'; });
    var slots = rel.querySelector('[data-intermodal-fixed-slots]');
    if (slots) slots.hidden = !fixed;
  }

  function syncServices(rel) {
    var empty = rel.querySelector('[data-intermodal-services-empty]');
    if (empty) empty.hidden = rel.querySelectorAll('[data-intermodal-service-row]').length > 0;
  }

  function syncAdr(rel) {
    var toggle = rel.querySelector('[data-intermodal-adr-toggle]');
    var fields = rel.querySelector('[data-intermodal-adr-fields]');
    if (toggle && fields) fields.hidden = !toggle.checked;
  }

  function terminalName(rel, side) {
    var select = rel.querySelector('select[name$="[' + side + '_terminal_id]"]');
    var option = select && select.selectedIndex >= 0 ? select.options[select.selectedIndex] : null;
    return option && option.value ? option.textContent.replace(/\s*\(gespeichert\)$/, '').trim() : '';
  }

  function syncDirections(rel) {
    var from = terminalName(rel, 'from');
    var to = terminalName(rel, 'to');
    var labels = { export: [from, to], import: [to, from] };
    rel.querySelectorAll('[data-intermodal-direction]').forEach(function (span) {
      var pair = labels[span.dataset.intermodalDirection] || [];
      span.textContent = pair[0] && pair[1] ? pair[0] + ' → ' + pair[1] : '';
    });
  }

  function addRow(rel, templateSelector, bodySelector) {
    var template = rel.querySelector(templateSelector);
    var body = rel.querySelector(bodySelector);
    var prefix = relationPrefix(rel);
    if (!template || !body || !prefix) return null;
    var html = template.innerHTML
      .replace(/spot_request_ftl_relations\[[^\]]+\]/g, prefix)
      .replace(/__ROW__/g, String(rowCounter++));
    body.insertAdjacentHTML('beforeend', html);
    return body.lastElementChild;
  }

  function addService(rel, source, quantity, text) {
    var row = addRow(rel, '[data-intermodal-service-template]', '[data-intermodal-service-rows]');
    if (!row) return;
    row.querySelector('[data-intermodal-service-source]').value = source || '0';
    row.querySelector('[data-intermodal-service-quantity]').value = quantity || '';
    row.querySelector('[data-intermodal-service-text]').value = text || '';
    syncServices(rel);
    (text ? row.querySelector('[data-intermodal-service-quantity]') : row.querySelector('[data-intermodal-service-text]')).focus();
  }

  function prepareRelation(rel) {
    var uid = 'im' + Math.random().toString(16).slice(2, 10);
    rel.querySelectorAll('[id*="__UID__"],[for*="__UID__"],[aria-describedby*="__UID__"]').forEach(function (el) {
      ['id', 'for', 'aria-describedby'].forEach(function (attr) {
        var value = el.getAttribute(attr);
        if (value && value.indexOf('__UID__') !== -1) el.setAttribute(attr, value.replace(/__UID__/g, uid));
      });
    });
    applyVariant(rel);
    syncPrices(rel);
    syncServices(rel);
    syncAdr(rel);
    syncDirections(rel);
    if (window.WenzelEditorJs) window.WenzelEditorJs.init(rel);
  }

  document.addEventListener('click', function (ev) {
    if (!root.contains(ev.target)) return;
    var rel = ev.target.closest('[data-intermodal-relation]');
    if (ev.target.closest('.js-spot-ftl-add-relation')) {
      // Das gemeinsame Spot-Script hat die Relation bereits eingefügt (früher registriert).
      var list = relations();
      if (list.length) prepareRelation(list[list.length - 1]);
      syncTitles();
      return;
    }
    if (ev.target.closest('.js-spot-ftl-remove-relation')) { setTimeout(syncTitles, 0); return; }
    if (!rel) return;
    if (ev.target.closest('[data-intermodal-add-price]')) {
      var priceRow = addRow(rel, '[data-intermodal-price-template]', '[data-intermodal-price-rows]');
      syncPrices(rel);
      if (priceRow) priceRow.querySelector('input').focus();
      return;
    }
    if (ev.target.closest('[data-intermodal-add-service]')) { addService(rel, '0', '', ''); return; }
    if (ev.target.closest('[data-intermodal-add-catalog-service]')) {
      var select = rel.querySelector('[data-intermodal-catalog]');
      var option = select && select.selectedIndex > 0 ? select.options[select.selectedIndex] : null;
      if (!option) { if (select) select.focus(); return; }
      addService(rel, option.value, option.dataset.quantity, option.dataset.text);
      select.value = '';
      return;
    }
    var remove = ev.target.closest('[data-intermodal-remove-row]');
    if (remove) {
      var row = remove.closest('tr');
      if (row) row.remove();
      syncPrices(rel);
      syncServices(rel);
    }
  });

  root.addEventListener('change', function (ev) {
    if (ev.target.matches('[data-intermodal-variant-choice]')) { applyVariant(root); return; }
    var rel = ev.target.closest('[data-intermodal-relation]');
    if (!rel) return;
    if (ev.target.matches('[data-intermodal-fixed-slot]')) syncPrices(rel);
    if (ev.target.matches('[data-intermodal-adr-toggle]')) syncAdr(rel);
    if (ev.target.matches('select[name$="_terminal_id]"]')) syncDirections(rel);
  });

  relations().forEach(function (rel) { syncPrices(rel); syncServices(rel); syncAdr(rel); syncDirections(rel); });
  applyVariant(root);
  syncTitles();
})();
