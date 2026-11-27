/* Baustein „Projekt- u. Sondertransporte“ (Nutzerauftrag 26.11.2026): Transporte, Adressübernahme und Listenpunkte
   im Angebot sowie Katalog unter Einstellungen. Speichern über die vorhandenen Formularaktionen. */
(function () {
  'use strict';
  document.querySelectorAll('[data-special-transport-form]').forEach(function (root) {
    if (root.dataset.specialTransportReady === '1') return;
    root.dataset.specialTransportReady = '1';
    var counter = 1000;
    var customerId = root.dataset.specialTransportCustomer || '0';

    function transports() { return Array.prototype.slice.call(root.querySelectorAll('[data-special-transport-list] > [data-special-transport-item]')); }

    function value(scope, field) {
      var el = scope.querySelector('[name$="[' + field + ']"]');
      return el ? String(el.value || '').trim() : '';
    }

    function syncTitles() {
      transports().forEach(function (item, idx) {
        var title = item.querySelector('[data-special-transport-title]');
        if (title) title.textContent = 'Transport ' + (idx + 1);
      });
    }

    // Akkordeonkopf: Ort (sonst Standortname) der Lade- → Entladestelle · Betrag.
    function syncSummary(item) {
      var target = item.querySelector('[data-special-transport-summary]');
      if (!target) return;
      var from = value(item, 'loading_city') || value(item, 'loading_name');
      var to = value(item, 'unloading_city') || value(item, 'unloading_name');
      var parts = [];
      if (from || to) parts.push(from + ' → ' + to);
      var price = value(item, 'price');
      if (price) parts.push('€ ' + price);
      target.textContent = parts.length ? parts.join(' · ') : 'Noch nicht erfasst';
    }

    function replaceUid(scope) {
      var uid = 'st' + Math.random().toString(16).slice(2, 10);
      scope.querySelectorAll('[id*="__UID__"],[for*="__UID__"],[aria-describedby*="__UID__"],[aria-labelledby*="__UID__"]').forEach(function (el) {
        ['id', 'for', 'aria-describedby', 'aria-labelledby'].forEach(function (attr) {
          var v = el.getAttribute(attr);
          if (v && v.indexOf('__UID__') !== -1) el.setAttribute(attr, v.replace(/__UID__/g, uid));
        });
      });
    }

    // Adressübernahme: Adressen des Angebotskunden zuerst, mit Suchbegriff zusätzlich alle Unternehmen.
    async function searchAddresses(q, signal) {
      async function load(id) {
        var params = new URLSearchParams({customer_id: id, q: q});
        var response = await fetch('/system/customer-addresses/search?' + params, {credentials: 'same-origin', headers: {Accept: 'application/json'}, signal: signal});
        if (!response.ok) throw new Error('Address search failed');
        var data = await response.json();
        if (data.ok === false) throw new Error('Address search failed');
        return data.items || [];
      }
      var items = customerId !== '0' ? await load(customerId) : [];
      if (q.trim() !== '' || customerId === '0') {
        var seen = {};
        items.forEach(function (item) { seen[String(item.id)] = true; });
        (await load('0')).forEach(function (item) { if (!seen[String(item.id)]) items.push(item); });
      }
      return items.slice(0, 40).map(function (address) {
        return Object.assign({}, address, {address: address, name: address.name || address.customer_name || 'Adresse',
          subline: [address.display, address.subline].filter(Boolean).join(' · ')});
      });
    }

    function initAddresses(scope) {
      if (!window.WenzelCompanyPicker) return;
      scope.querySelectorAll('[data-special-transport-address]').forEach(function (box) {
        if (box.closest('template')) return;
        var input = box.querySelector('[data-special-transport-address-search]');
        var hidden = box.querySelector('[data-special-transport-address-value]');
        var stop = box.dataset.specialTransportAddress;
        if (!input || !hidden || input.companyPicker) return;
        var applying = false;
        var fields = ['name', 'street', 'zip', 'city', 'country'];
        var field = function (name) { return box.querySelector('[name$="[' + stop + '_' + name + ']"]'); };
        var picker = window.WenzelCompanyPicker.mount({
          input: input, value: hidden, kind: 'address', minLength: 0, requireSelection: false,
          label: 'Adresse übernehmen', search: searchAddresses,
          onSelect: function (item) {
            var a = item.address || {};
            var name = a.name || a.customer_name || '';
            if (a.label && a.label !== name) name = name ? name + ' – ' + a.label : a.label;
            var values = {name: name, street: a.street || '', zip: a.zip || '', city: a.city || '', country: a.country || ''};
            applying = true;
            try {
              fields.forEach(function (key) {
                var el = field(key);
                if (!el) return;
                el.value = values[key];
                el.dispatchEvent(new Event('input', {bubbles: true}));
                el.dispatchEvent(new Event('change', {bubbles: true}));
              });
            } finally { applying = false; }
          }
        });
        // Übernommene Werte sind ein frei änderbarer Stand ohne Adressbezug: Änderungen lösen nur die Markierung.
        fields.forEach(function (key) {
          var el = field(key);
          var clear = function () { if (applying || !hidden.value) return; hidden.value = ''; input.value = ''; if (picker) picker.refresh(); };
          if (el) { el.addEventListener('input', clear); el.addEventListener('change', clear); }
        });
      });
    }

    function prepare(scope) {
      replaceUid(scope);
      if (scope.matches('[data-special-transport-item]')) syncSummary(scope);
      initAddresses(scope);
      if (window.WenzelEditorJs) window.WenzelEditorJs.init(scope);
    }

    function addTransport(after) {
      var template = root.querySelector('[data-special-transport-template]');
      var list = root.querySelector('[data-special-transport-list]');
      if (!template || !list) return null;
      var box = document.createElement('div');
      box.innerHTML = template.innerHTML.replace(/__INDEX__/g, String(counter++)).trim();
      var item = box.firstElementChild;
      if (after && after.parentNode === list) after.insertAdjacentElement('afterend', item); else list.appendChild(item);
      return item;
    }

    function editorValue(textarea) {
      var editor = textarea && textarea._wenzelEditorJS;
      if (!editor) return Promise.resolve(textarea ? textarea.value : '');
      return editor.isReady.then(function () { return editor.save(); }).then(function (data) { return JSON.stringify(data); })
        .catch(function () { return textarea.value; });
    }

    function duplicate(source) {
      var editors = ['goods', 'notes'].map(function (f) { return source.querySelector('textarea[name$="[' + f + ']"]'); });
      Promise.all(editors.map(editorValue)).then(function (texts) {
        var copy = addTransport(source);
        if (!copy) return;
        source.querySelectorAll('input[name^="special_transport_transports["], select[name^="special_transport_transports["]').forEach(function (el) {
          var name = el.name.replace(/^special_transport_transports\[[^\]]+\]/, '');
          var target = copy.querySelector('[name$="' + name + '"]');
          if (target) target.value = el.value;
        });
        ['goods', 'notes'].forEach(function (f, i) {
          var target = copy.querySelector('textarea[name$="[' + f + ']"]');
          if (target) target.value = texts[i];
        });
        prepare(copy);
        syncTitles();
        copy.open = true;
        var first = copy.querySelector('input[name$="[loading_name]"]');
        if (first) first.focus();
      });
    }

    function syncItems(section) {
      var empty = section.querySelector('[data-special-transport-items-empty]');
      if (empty) empty.hidden = section.querySelectorAll('[data-special-transport-item-row]').length > 0;
      var body = section.querySelector('[data-special-transport-item-rows]');
      // Sortieren wie Zusatzleistungen; die Reihenfolge der Felder im Formular ist die gespeicherte Reihenfolge.
      if (body && window.WcAccordionSort) window.WcAccordionSort.bind(body, {itemSelector: '[data-special-transport-item-row]', onChange: function () {}}).refresh();
    }

    // Akkordeonkopf eines Punkts: Bezeichnung, Aufpreis und Zustand („nicht im PDF“ / „kein Standard“).
    function syncItemSummary(row) {
      var title = row.querySelector('[data-special-transport-item-title]');
      var head = row.querySelector('[data-special-transport-item-summary-title]');
      var text = title && title.value.trim() ? title.value.trim() : 'Neuer Punkt';
      if (head) head.textContent = text;
      var box = row.querySelector('[data-special-transport-item-enabled]');
      var catalog = row.dataset.specialTransportCatalogRow === '1';
      if (box) box.setAttribute('aria-label', (catalog ? 'Standard: in neuen Angeboten angehakt' : 'Im PDF ausgeben') + ': ' + text);
      var parts = [];
      var surcharge = row.querySelector('[data-special-transport-item-surcharge]');
      var amount = surcharge ? surcharge.value.trim() : '';
      var unit = row.querySelector('[data-special-transport-item-unit]');
      var option = unit && unit.selectedIndex >= 0 ? unit.options[unit.selectedIndex] : null;
      var template = option ? (option.getAttribute('data-template') || '{betrag}') : '€ {betrag}';
      // Ausgabetext der gewählten Einheit (Einstellungen → Einheiten); ohne {betrag} gilt er auch ohne Betrag.
      if (template.indexOf('{betrag}') === -1) parts.push(template);
      else if (amount) parts.push(template.replace('{betrag}', amount));
      if (box && !box.checked) parts.push(catalog ? 'kein Standard' : 'nicht im PDF');
      var summary = row.querySelector('[data-special-transport-item-summary]');
      if (summary) summary.textContent = parts.join(' · ');
    }

    function addItem(section) {
      var template = section.querySelector('[data-special-transport-item-template]');
      var body = section.querySelector('[data-special-transport-item-rows]');
      if (!template || !body) return;
      var box = document.createElement('div');
      box.innerHTML = template.innerHTML.replace(/__ROW__/g, String(counter++)).trim();
      var row = box.firstElementChild;
      body.appendChild(row);
      prepare(row);
      syncItems(section);
      syncItemSummary(row);
      var title = row.querySelector('[data-special-transport-item-title]');
      if (title) title.focus();
    }

    // „Bausteinstandard ohne Preise laden“ (Nutzerauftrag 26.11.2026): Katalogpunkte aus dem aktuellen Katalog,
    // eingetragene Aufpreise (Betrag + Einheit) je Punkt erhalten, eigene Punkte am Ende; gespeichert wird beim Speichern.
    function reloadItems(section) {
      var template = section.querySelector('[data-special-transport-library-template]');
      var body = section.querySelector('[data-special-transport-item-rows]');
      if (!template || !body) return;
      var prices = {};
      var custom = [];
      Array.prototype.slice.call(body.querySelectorAll(':scope > [data-special-transport-item-row]')).forEach(function (row) {
        var flag = row.querySelector('input[name$="[custom]"]');
        if (flag && flag.value === '1') { custom.push(row); return; }
        var code = row.querySelector('input[name$="[code]"]');
        var amount = row.querySelector('[data-special-transport-item-surcharge]');
        var unit = row.querySelector('[data-special-transport-item-unit]');
        if (code && code.value && amount && amount.value.trim() !== '') prices[code.value] = {amount: amount.value, unit: unit ? unit.value : ''};
        row.remove();
      });
      var box = document.createElement('div');
      box.innerHTML = template.innerHTML;
      var fresh = Array.prototype.slice.call(box.children).filter(function (el) { return el.matches('[data-special-transport-item-row]'); });
      fresh.forEach(function (row) {
        var html = row.outerHTML.replace(/__ROW__/g, String(counter++));
        var holder = document.createElement('div');
        holder.innerHTML = html;
        var item = holder.firstElementChild;
        var code = item.querySelector('input[name$="[code]"]');
        var price = code ? prices[code.value] : null;
        if (price) {
          item.querySelector('[data-special-transport-item-surcharge]').value = price.amount;
          var select = item.querySelector('[data-special-transport-item-unit]');
          if (select && price.unit && select.querySelector('option[value="' + price.unit + '"]')) select.value = price.unit;
        }
        body.insertBefore(item, custom[0] || null);
        prepare(item);
        syncItemSummary(item);
      });
      custom.forEach(function (row) { body.appendChild(row); });
      syncItems(section);
    }

    function confirmReload(section) {
      var message = 'Punkte aus dem aktuellen Katalog laden? Bezeichnung, Text und Haken werden ersetzt; eingetragene Aufpreise und eigene Punkte bleiben erhalten. Übernommen wird beim Speichern.';
      if (window.UIkit && UIkit.modal && UIkit.modal.confirm) {
        UIkit.modal.confirm(message, {labels: {ok: 'Laden', cancel: 'Abbrechen'}}).then(function () { reloadItems(section); }, function () {});
      } else if (window.confirm(message)) {
        reloadItems(section);
      }
    }

    function clearError(field) {
      if (!field.getAttribute || field.getAttribute('aria-invalid') !== 'true') return;
      field.removeAttribute('aria-invalid');
      var message = field.closest('.wc-field') && field.closest('.wc-field').querySelector('.wc-field__error');
      if (message) message.remove();
      var described = (field.getAttribute('aria-describedby') || '').split(/\s+/).filter(function (id) { return id && !/-error$/.test(id); });
      if (described.length) field.setAttribute('aria-describedby', described.join(' ')); else field.removeAttribute('aria-describedby');
    }

    root.addEventListener('click', function (ev) {
      var button = ev.target.closest('button');
      if (!button || !root.contains(button)) return;
      if (button.matches('[data-special-transport-add]')) {
        var item = addTransport(null);
        if (item) { prepare(item); syncTitles(); var first = item.querySelector('input[name$="[loading_name]"]'); if (first) first.focus(); }
      } else if (button.matches('[data-special-transport-duplicate]')) {
        duplicate(button.closest('[data-special-transport-item]'));
      } else if (button.matches('[data-special-transport-remove]')) {
        var remove = button.closest('[data-special-transport-item]');
        if (remove) { remove.remove(); syncTitles(); }
      } else if (button.matches('[data-special-transport-reload-items]')) {
        confirmReload(button.closest('[data-special-transport-items]'));
      } else if (button.matches('[data-special-transport-add-item]')) {
        addItem(button.closest('[data-special-transport-items]'));
      } else if (button.matches('[data-special-transport-add-unit]')) {
        var unitTemplate = root.querySelector('[data-special-transport-unit-template]');
        var unitBody = root.querySelector('[data-special-transport-unit-rows]');
        if (unitTemplate && unitBody) {
          unitBody.insertAdjacentHTML('beforeend', unitTemplate.innerHTML.replace(/__ROW__/g, String(counter++)));
          replaceUid(unitBody.lastElementChild);
          var label = unitBody.lastElementChild.querySelector('input[name$="[label]"]');
          if (label) label.focus();
        }
      } else if (button.matches('[data-special-transport-remove-unit]')) {
        var unitRow = button.closest('[data-special-transport-unit-row]');
        if (unitRow) unitRow.remove();
      } else if (button.matches('[data-special-transport-remove-item]')) {
        var section = button.closest('[data-special-transport-items]');
        var row = button.closest('[data-special-transport-item-row]');
        if (row) row.remove();
        if (section) syncItems(section);
      }
    });

    root.addEventListener('input', function (ev) {
      clearError(ev.target);
      var item = ev.target.closest('[data-special-transport-item]');
      if (item && ev.target.matches('[data-special-transport-route], [data-special-transport-price]')) syncSummary(item);
      var row = ev.target.closest('[data-special-transport-item-row]');
      if (row) syncItemSummary(row);
    });

    root.addEventListener('change', function (ev) {
      var row = ev.target.closest('[data-special-transport-item-row]');
      if (row) syncItemSummary(row);
    });

    // Prüfungsfehler im eingeklappten Punkt: vor dem Fokussieren öffnen.
    root.addEventListener('invalid', function (ev) {
      var row = ev.target.closest && ev.target.closest('[data-special-transport-item-row]');
      if (row && !row.open) row.open = true;
    }, true);

    // Browserprüfung: eingeklappten Transport vor dem Fokussieren öffnen.
    root.addEventListener('invalid', function (ev) {
      var item = ev.target.closest && ev.target.closest('[data-special-transport-item]');
      if (item && !item.open) item.open = true;
    }, true);

    // Serverfehler: betroffenes Feld markiert ausgeben, Transport öffnen, hinscrollen und fokussieren.
    var invalid = root.querySelector('[aria-invalid="true"]');
    if (invalid) {
      var owner = invalid.closest('[data-special-transport-item]') || invalid.closest('[data-special-transport-item-row]');
      if (owner) owner.open = true;
      setTimeout(function () {
        var target = invalid.offsetParent === null && invalid.nextElementSibling ? invalid.nextElementSibling : invalid;
        target.scrollIntoView({block: 'center'});
        if (typeof invalid.focus === 'function') invalid.focus();
      }, 0);
    } else if (root.querySelector('[data-special-transport-error]')) {
      root.querySelector('[data-special-transport-error]').scrollIntoView({block: 'center'});
    }

    transports().forEach(syncSummary);
    initAddresses(root);
    root.querySelectorAll('[data-special-transport-items]').forEach(syncItems);
    syncTitles();
  });
})();
