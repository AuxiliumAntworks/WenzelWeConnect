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

  // Preispositionen abwechselnd weiß/grau (Nutzerauftrag 27.11.2026); nach einer sichtbaren Zwischenzeile (nur bei
  // „Tabelle“) beginnt der Wechsel wieder mit weiß.
  function stripePrices(rel) {
    var table = root.dataset.intermodalPdfLayoutCurrent === 'table' && variant() !== 'neutral';
    var index = 0;
    var number = 0;
    rel.querySelectorAll('[data-intermodal-price-rows] > [data-intermodal-price-row], [data-intermodal-price-rows] > [data-intermodal-separator]').forEach(function (item) {
      if (item.hasAttribute('data-intermodal-separator')) { if (table) index = 0; return; }
      item.classList.toggle('w-intermodal-price--alt', index % 2 === 1);
      index++;
      // Zeilennummer durchgehend je Relation, Zwischenzeilen zählen nicht (Nutzerauftrag 27.11.2026).
      var label = item.querySelector('[data-intermodal-price-number]');
      if (label) label.textContent = String(++number);
    });
  }

  // Höchstzahl Preise je Relation wie beim Speichern (IntermodalRelationData::MAX_PRICES).
  var MAX_PRICES = 12;

  function syncPrices(rel) {
    stripePrices(rel);
    var rows = rel.querySelectorAll('[data-intermodal-price-row]');
    rel.querySelectorAll('[data-intermodal-duplicate-price]').forEach(function (button) { button.disabled = rows.length >= MAX_PRICES; });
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

  // Akkordeonkopf: Terminalpaar · Lademittel · Preisanzahl.
  function syncSummary(rel) {
    var target = rel.querySelector('[data-intermodal-relation-summary]');
    if (!target) return;
    var parts = [];
    var from = terminalName(rel, 'from');
    var to = terminalName(rel, 'to');
    if (from && to) parts.push(from + ' → ' + to);
    var equipment = rel.querySelector('.w-intermodal-relation__equipment select');
    var option = equipment && equipment.selectedIndex >= 0 ? equipment.options[equipment.selectedIndex] : null;
    if (option && option.value) parts.push(option.textContent.trim());
    var prices = rel.querySelectorAll('[data-intermodal-price-row]').length;
    if (prices) parts.push(prices + ' ' + (prices === 1 ? 'Preis' : 'Preise'));
    target.textContent = parts.length ? parts.join(' · ') : 'Noch nicht erfasst';
  }

  function addRow(rel, templateSelector, bodySelector) {
    var template = rel.querySelector(templateSelector);
    var body = rel.querySelector(bodySelector);
    var prefix = relationPrefix(rel);
    if (!template || !body || !prefix) return null;
    var html = template.innerHTML
      .replace(/spot_request_ftl_relations\[[^\]]+\]/g, prefix)
      .replace(/__ROW__/g, String(rowCounter++));
    var last = body.lastElementChild;
    body.insertAdjacentHTML('beforeend', html);
    // Erste neue Zeile zurückgeben; Preiszeilen bestehen aus zwei Tabellenzeilen (Nutzerauftrag 26.11.2026).
    return last ? last.nextElementSibling : body.firstElementChild;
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

  // Feste Seite bei „Tabelle“ (Nutzerentscheidung 26.11.2026): abgewählte Adresskarte hellgrau und nicht bearbeitbar.
  // „inert“ statt „disabled“, damit die Felder weiter gesendet werden und die Werte erhalten bleiben.
  // „Beide“ (Nutzerentscheidung 27.11.2026): beide Adresskarten bearbeitbar.
  function fixedSideValue(value) {
    return value === 'recipient' || value === 'both' ? value : 'sender';
  }
  function syncFixedSide(rel) {
    stripePrices(rel);
    var table = root.dataset.intermodalPdfLayoutCurrent === 'table' && variant() !== 'neutral';
    var fixed = fixedSideValue(rel.dataset.intermodalFixedSide);
    // Lademittel und Start-/Zielterminal nur bei Neutral Pflicht (Nutzerentscheidungen 27.11.2026); Stern blendet das CSS aus.
    rel.querySelectorAll('[data-intermodal-equipment-required], [data-intermodal-table-optional]').forEach(function (select) { select.required = variant() === 'neutral'; });
    rel.querySelectorAll('.w-spot-stop-editor[data-stop-side]').forEach(function (editor) {
      var column = editor.parentElement;
      if (!column) return;
      var inactive = table && fixed !== 'both' && editor.dataset.stopSide !== fixed;
      column.inert = inactive;
      column.classList.toggle('w-intermodal-side-inactive', inactive);
      if (inactive) column.setAttribute('aria-disabled', 'true'); else column.removeAttribute('aria-disabled');
    });
  }

  function prepareRelation(rel) {
    syncFixedSide(rel);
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
    syncSummary(rel);
    if (window.WenzelEditorJs) window.WenzelEditorJs.init(rel);
    syncDefaultButtons(rel);
  }

  // Nutzerauftrag 05.11.2026: „Bausteinstandard laden“ in der Editorleiste (neben „Variablen“) übernimmt nur das
  // betroffene Feld dieser Relation aus der Bausteinvorbelegung; andere Felder und Relationen bleiben unverändert.
  function fieldDefault(field) {
    var value = String(root.getAttribute('data-intermodal-default-' + field) || '').trim();
    // Ein leer gespeicherter Editor ({"blocks":[]}) gilt als keine Vorbelegung.
    try { var parsed = JSON.parse(value); if (parsed && Array.isArray(parsed.blocks) && parsed.blocks.length === 0) return ''; } catch (e) {}
    return value;
  }

  function editorData(value) {
    try {
      var parsed = JSON.parse(value);
      if (parsed && Array.isArray(parsed.blocks)) return parsed;
    } catch (e) {}
    return { time: Date.now(), blocks: value.split(/\n{2,}/).map(function (part) {
      return { type: 'paragraph', data: { text: part.replace(/\n/g, '<br>') } };
    }) };
  }

  function fieldLabel(textarea) {
    var label = textarea.labels && textarea.labels[0];
    return label ? label.textContent.trim() : 'Feld';
  }

  function mountDefaultButton(textarea) {
    var editor = textarea._wenzelEditorJS;
    if (!editor || textarea.dataset.intermodalDefaultMounted === '1') return;
    textarea.dataset.intermodalDefaultMounted = '1';
    // Nach der Variablenleiste einhängen (wird ebenfalls nach isReady erzeugt).
    editor.isReady.then(function () { setTimeout(function () {
      var holder = textarea.nextElementSibling;
      if (!holder || !holder.classList.contains('w-editorjs-holder')) return;
      var toolbar = holder.querySelector(':scope > .w-editor-variable-toolbar');
      if (!toolbar) { toolbar = document.createElement('div'); toolbar.className = 'w-editor-variable-toolbar'; holder.prepend(toolbar); }
      var field = textarea.getAttribute('data-intermodal-default-field');
      var button = document.createElement('button');
      button.type = 'button';
      button.className = 'w-editor-variable-button w-intermodal-default-button';
      button.setAttribute('data-intermodal-load-default', field);
      button.textContent = 'Bausteinstandard laden';
      var empty = fieldDefault(field) === '';
      button.disabled = empty;
      button.title = empty ? 'Keine Vorbelegung in den Bausteineinstellungen hinterlegt'
        : 'Nur „' + fieldLabel(textarea) + '“ dieser Relation aus den Bausteineinstellungen laden';
      toolbar.appendChild(button);
    }, 0); });
  }

  function syncDefaultButtons(scope) {
    (scope || root).querySelectorAll('textarea[data-intermodal-default-field]').forEach(function (textarea) {
      if (textarea.closest('template')) return;
      mountDefaultButton(textarea);
    });
  }

  function loadFieldDefault(rel, button) {
    var field = button.getAttribute('data-intermodal-load-default');
    var value = fieldDefault(field);
    var textarea = rel.querySelector('textarea[data-intermodal-default-field="' + field + '"]');
    if (!value || !textarea) return;
    var editor = textarea._wenzelEditorJS;
    var current = editor ? editor.isReady.then(function () { return editor.save(); }).then(function (data) { return data.blocks.length > 0; })
      : Promise.resolve(textarea.value.trim() !== '');
    current.then(function (filled) {
      if (filled && !window.confirm('„' + fieldLabel(textarea) + '“ dieser Relation wird durch den Bausteinstandard aus den Bausteineinstellungen ersetzt. Fortfahren?')) return;
      textarea.value = value;
      if (editor) editor.render(editorData(value));
    });
  }

  // Nutzerauftrag 05.11.2026: „Relation duplizieren“ legt direkt unter der Relation eine Kopie mit allen aktuellen
  // Eingaben an (inkl. Editorinhalten, Preis-/Leistungszeilen, Vor-/Nachlauf). Gespeichert wird erst mit dem Baustein.
  function renumberRelations() {
    relations().forEach(function (rel, idx) {
      var prefix = 'spot_request_ftl_relations[' + idx + ']';
      rel.querySelectorAll('[name^="spot_request_ftl_relations["]').forEach(function (el) {
        el.name = el.name.replace(/^spot_request_ftl_relations\[[^\]]+\]/, prefix);
      });
      rel.querySelectorAll('template').forEach(function (tpl) {
        tpl.innerHTML = tpl.innerHTML.replace(/spot_request_ftl_relations\[(?!__FTL_INDEX__)[^\]]+\]/g, prefix);
      });
    });
  }

  function duplicateRelation(rel) {
    var textareas = Array.prototype.slice.call(rel.querySelectorAll('textarea'));
    Promise.all(textareas.map(function (textarea) {
      var editor = textarea._wenzelEditorJS;
      if (!editor || textarea.closest('template')) return Promise.resolve(textarea.value);
      return editor.isReady.then(function () { return editor.save(); }).then(function (data) { return JSON.stringify(data); }, function () { return textarea.value; });
    })).then(function (values) {
      var copy = rel.cloneNode(true);
      // Aktuelle Feldzustände ausdrücklich übernehmen (cloneNode übernimmt z. B. die Auswahl von <select> nicht).
      var sourceFields = rel.querySelectorAll('input,select'), copyFields = copy.querySelectorAll('input,select');
      Array.prototype.forEach.call(copyFields, function (field, i) {
        var source = sourceFields[i];
        if (!source) return;
        if (field.type === 'checkbox' || field.type === 'radio') field.checked = source.checked;
        else if (field.type !== 'file') field.value = source.value;
      });
      // Editor.js neu aufbauen: alte Editorflächen entfernen, aktuelle Inhalte in die Textareas übernehmen.
      copy.querySelectorAll('.w-editorjs-holder').forEach(function (holder) { holder.remove(); });
      Array.prototype.slice.call(copy.querySelectorAll('textarea')).forEach(function (textarea, i) {
        textarea.value = values[i];
        textarea.style.display = '';
        delete textarea.dataset.editorjsInitialized;
        delete textarea.dataset.intermodalDefaultMounted;
      });
      // Länderauswahl: Kombinationsfeld zurückbauen, die Komponente initialisiert das Feld nach dem Einfügen neu.
      copy.querySelectorAll('.w-country-combobox').forEach(function (wrapper) {
        var select = wrapper.querySelector('select');
        if (!select) { wrapper.remove(); return; }
        // Die Komponente lenkt Labels auf ihr Suchfeld um; vor dem Zurückbauen wieder auf das Auswahlfeld setzen.
        var search = wrapper.querySelector('input[id]');
        if (search && select.id) copy.querySelectorAll('label[for]').forEach(function (label) { if (label.htmlFor === search.id) label.htmlFor = select.id; });
        select.classList.remove('w-country-original-select');
        select.removeAttribute('tabindex');
        delete select.dataset.countryEnhanced;
        wrapper.replaceWith(select);
      });
      // Eindeutige IDs und Verweise.
      var suffix = '-d' + Math.random().toString(16).slice(2, 8), ids = {};
      copy.querySelectorAll('[id]').forEach(function (el) { ids[el.id] = el.id + suffix; el.id = ids[el.id]; });
      copy.querySelectorAll('[for],[aria-describedby],[aria-controls],[aria-labelledby]').forEach(function (el) {
        ['for', 'aria-describedby', 'aria-controls', 'aria-labelledby'].forEach(function (attr) {
          var value = el.getAttribute(attr);
          if (value) el.setAttribute(attr, value.split(/\s+/).map(function (id) { return ids[id] || id; }).join(' '));
        });
      });
      copy.open = true;
      rel.after(copy);
      renumberRelations();
      prepareRelation(copy);
      syncTitles();
      if (window.UIkit && window.UIkit.update) window.UIkit.update(copy);
      copy.scrollIntoView({ block: 'start', behavior: 'smooth' });
      var summary = copy.querySelector('summary');
      if (summary) summary.focus({ preventScroll: true });
    });
  }

  document.addEventListener('click', function (ev) {
    if (!root.contains(ev.target)) return;
    var rel = ev.target.closest('[data-intermodal-relation]');
    if (ev.target.closest('.js-spot-ftl-add-relation')) {
      // Das gemeinsame Spot-Script hat die Relation bereits eingefügt (früher registriert).
      var list = relations();
      if (list.length) {
        // Neue Relation: „Merkmale im PDF“ nach aktueller Variante vorbelegen (Neutral aus, Direkt ein).
        var added = list[list.length - 1];
        var features = added.querySelector('[data-intermodal-pdf-features]');
        if (features) features.checked = variant() !== 'neutral';
        prepareRelation(added);
      }
      syncTitles();
      return;
    }
    if (ev.target.closest('.js-spot-ftl-remove-relation')) { setTimeout(syncTitles, 0); return; }
    if (!rel) return;
    if (ev.target.closest('[data-intermodal-duplicate-relation]')) { duplicateRelation(rel); return; }
    var loadDefault = ev.target.closest('[data-intermodal-load-default]');
    if (loadDefault) { loadFieldDefault(rel, loadDefault); return; }
    // Zwischenzeile der PDF-Tabelle am Ende der Preisliste (Nutzerauftrag 26.11.2026).
    if (ev.target.closest('[data-intermodal-add-separator]')) {
      addRow(rel, '[data-intermodal-separator-template]', '[data-intermodal-price-rows]');
      syncPrices(rel);
      return;
    }
    // Preiszeile duplizieren: Kopie aller Werte direkt unter der Quelle (Nutzerauftrag 27.11.2026).
    var duplicate = ev.target.closest('[data-intermodal-duplicate-price]');
    if (duplicate) {
      var source = duplicate.closest('[data-intermodal-price-row]');
      if (!source || rel.querySelectorAll('[data-intermodal-price-row]').length >= MAX_PRICES) return;
      var copyRow = addRow(rel, '[data-intermodal-price-template]', '[data-intermodal-price-rows]');
      if (!copyRow) return;
      source.after(copyRow);
      var fieldKey = function (name) { var m = /\[([^\[\]]+)\]$/.exec(name || ''); return m ? m[1] : ''; };
      source.querySelectorAll('input[name], select[name]').forEach(function (field) {
        var target = Array.prototype.find.call(copyRow.querySelectorAll('input[name], select[name]'), function (el) { return fieldKey(el.name) === fieldKey(field.name); });
        if (!target || target.type === 'hidden') return;
        target.value = field.value;
        if (target.tagName === 'SELECT') target.dispatchEvent(new Event('change', { bubbles: true }));
      });
      syncPrices(rel);
      syncSummary(rel);
      copyRow.querySelector('input').focus();
      return;
    }
    if (ev.target.closest('[data-intermodal-add-price]')) {
      var priceRow = addRow(rel, '[data-intermodal-price-template]', '[data-intermodal-price-rows]');
      syncPrices(rel);
      syncSummary(rel);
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
      // Preisposition (Formularkarte), Zwischenzeile bzw. Tabellenzeile der enthaltenen Leistungen entfernen.
      var row = remove.closest('[data-intermodal-price-row]') || remove.closest('[data-intermodal-separator]') || remove.closest('tr');
      if (row) row.remove();
      syncPrices(rel);
      syncServices(rel);
      syncSummary(rel);
    }
  });

  // Zahlenformat beim Verlassen des Feldes (Nutzerentscheidung 26.11.2026): Preis „1.390,00“, Mengen „1.104“.
  // Nicht eindeutig lesbare Eingaben bleiben unverändert; die serverseitige Prüfung meldet sie.
  function parseDecimal(raw) {
    var value = String(raw || '').replace(/€|EUR/gi, '').replace(/[\s\u00a0]/g, '');
    if (value === '') return null;
    if (/^-?\d{1,3}(\.\d{3})+(,\d{1,2})?$/.test(value)) value = value.replace(/\./g, '').replace(',', '.');
    else if (/^-?\d+(,\d{1,2})?$/.test(value)) value = value.replace(',', '.');
    else if (!/^-?\d+(\.\d{1,2})?$/.test(value)) return null;
    var number = Number(value);
    return isFinite(number) ? number : null;
  }
  function formatField(field) {
    if (field.matches('[data-intermodal-money]')) {
      var amount = parseDecimal(field.value);
      if (amount !== null) field.value = amount.toLocaleString('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    } else if (field.matches('[data-intermodal-quantity]')) {
      var digits = String(field.value || '').replace(/[.\s\u00a0]/g, '');
      if (/^\d{1,6}$/.test(digits)) field.value = Number(digits).toLocaleString('de-DE', { maximumFractionDigits: 0 });
    }
  }

  root.addEventListener('change', function (ev) {
    if (ev.target.matches('[data-intermodal-money], [data-intermodal-quantity]')) formatField(ev.target);
    // Ausgabe im PDF: Felder nur für „Tabelle“ sofort ein-/ausblenden (Nutzerentscheidung 26.11.2026).
    if (ev.target.matches('[data-intermodal-pdf-layout]')) { root.dataset.intermodalPdfLayoutCurrent = ev.target.value === 'table' ? 'table' : 'detail'; relations().forEach(syncFixedSide); return; }
    // Feste Seite je Relation: andere Adressseite und Beschriftung sofort umschalten (Nutzerentscheidung 26.11.2026).
    if (ev.target.matches('[data-intermodal-fixed-side-choice]')) {
      var fixedRel = ev.target.closest('[data-intermodal-relation]');
      if (fixedRel) { fixedRel.dataset.intermodalFixedSide = fixedSideValue(ev.target.value); syncFixedSide(fixedRel); }
      return;
    }
    if (ev.target.matches('[data-intermodal-variant-choice]')) {
      applyVariant(root);
      // Wechsel auf Neutral: „Merkmale im PDF“ aller Relationen ausschalten (Nutzerentscheidung 10.11.2026).
      if (variant() === 'neutral') root.querySelectorAll('[data-intermodal-pdf-features]').forEach(function (el) { el.checked = false; });
      // „Mögliche Relationen im PDF“: Wechsel auf Direkt aus, auf Neutral ein; danach von Hand änderbar (Nutzerauftrag 26.11.2026).
      root.querySelectorAll('[data-intermodal-catalog-pdf]').forEach(function (el) { el.checked = variant() === 'neutral'; });
      relations().forEach(syncFixedSide);
      return;
    }
    var rel = ev.target.closest('[data-intermodal-relation]');
    if (!rel) return;
    if (ev.target.matches('[data-intermodal-fixed-slot]')) syncPrices(rel);
    if (ev.target.matches('[data-intermodal-adr-toggle]')) syncAdr(rel);
    if (ev.target.matches('select[name$="_terminal_id]"]')) { syncSummary(rel); }
    if (ev.target.matches('.w-intermodal-relation__equipment select')) syncSummary(rel);
  });

  // Pflichtfeldfehler: eingeklappte Relation vor dem Fokussieren des Felds öffnen.
  root.addEventListener('invalid', function (ev) {
    var rel = ev.target.closest && ev.target.closest('[data-intermodal-relation]');
    if (rel && !rel.open) rel.open = true;
  }, true);

  // Speicherfehler des Servers („Relation N: …“): betroffene Relation öffnen, sonst alle.
  function openForServerError() {
    var alert = document.querySelector('[data-intermodal-error]');
    if (!alert) return;
    var match = alert.textContent.trim().match(/^Relation (\d+):/);
    var list = relations();
    var target = match ? list[Number(match[1]) - 1] : null;
    (target ? [target] : list).forEach(function (rel) { rel.open = true; });
  }

  // Geöffnete Relationen über das Speichern hinweg (Nutzerauftrag 27.11.2026): beim Absenden im Browser-Tab merken,
  // nach dem Neuladen mit „saved=1“ wieder öffnen und zur zuletzt geöffneten springen. Speicherfehler behält Vorrang.
  var openStateKey = (function () {
    var params = new URLSearchParams(window.location.search);
    return 'wc-intermodal-open:' + window.location.pathname + ':' + (params.get('offer_id') || '') + ':' + (params.get('id') || '');
  })();
  var lastOpened = -1;
  root.addEventListener('toggle', function (ev) {
    if (ev.target.matches && ev.target.matches('[data-intermodal-relation]') && ev.target.open) lastOpened = relations().indexOf(ev.target);
  }, true);
  // „toggle“ kommt asynchron; Klick auf den Kopf (auch Enter/Leertaste) sofort erfassen, falls direkt danach gespeichert wird.
  root.addEventListener('click', function (ev) {
    var summary = ev.target.closest && ev.target.closest('summary');
    var rel = summary && summary.parentElement;
    if (rel && rel.matches('[data-intermodal-relation]') && !rel.open) lastOpened = relations().indexOf(rel);
  }, true);
  var form = root.closest('form');
  if (form) form.addEventListener('submit', function () {
    var list = relations();
    var open = list.map(function (rel, idx) { return rel.open ? idx : -1; }).filter(function (idx) { return idx >= 0; });
    var last = open.indexOf(lastOpened) >= 0 ? lastOpened : (open.length ? open[open.length - 1] : -1);
    try { window.sessionStorage.setItem(openStateKey, JSON.stringify({ open: open, last: last })); } catch (e) { /* ohne Speicher kein Wiederherstellen */ }
  });
  function restoreOpenRelations() {
    var state = null;
    try { state = JSON.parse(window.sessionStorage.getItem(openStateKey) || 'null'); window.sessionStorage.removeItem(openStateKey); } catch (e) { state = null; }
    if (!state || !Array.isArray(state.open) || document.querySelector('[data-intermodal-error]')) return;
    if (new URLSearchParams(window.location.search).get('saved') !== '1') return;
    var list = relations();
    state.open.forEach(function (idx) { if (list[idx]) list[idx].open = true; });
    var target = list[state.last];
    if (!target) return;
    lastOpened = state.last;
    target.scrollIntoView({ block: 'start' });
    // Editoren und Länderauswahl ändern nach dem Laden noch die Höhe: Sprung wiederholen, solange nicht selbst gescrollt wurde.
    var userScrolled = false;
    var markScrolled = function () { userScrolled = true; };
    ['wheel', 'touchstart', 'keydown', 'mousedown'].forEach(function (type) { window.addEventListener(type, markScrolled, { once: true, passive: true }); });
    var again = function () { if (!userScrolled) target.scrollIntoView({ block: 'start' }); };
    if (document.readyState === 'complete') setTimeout(again, 0); else window.addEventListener('load', function () { setTimeout(again, 0); });
  }

  relations().forEach(function (rel) { syncPrices(rel); syncServices(rel); syncAdr(rel); syncSummary(rel); syncFixedSide(rel); });
  restoreOpenRelations();
  // Editoren werden von editorjs-init.js bei DOMContentLoaded erzeugt; Button danach einhängen.
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { setTimeout(function () { syncDefaultButtons(root); }, 0); });
  else setTimeout(function () { syncDefaultButtons(root); }, 0);
  openForServerError();
  applyVariant(root);
  syncTitles();
})();
