(function(){
  'use strict';
    var config = document.currentScript;
    var sorter;
    var defs = JSON.parse(config.getAttribute('data-warehouse-definitions') || '{}');
    var storageOptions = JSON.parse(config.getAttribute('data-warehouse-storage-options') || '{}');
    var fallbackType = Object.keys(defs || {})[0] || 'storage';

  function esc(value) {
    return String(value == null ? '' : value).replace(/[&<>"']/g, function(c) {
      return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c] || c;
    });
  }

  function selected(current, expected) {
    return String(current || '') === String(expected || '') ? ' selected' : '';
  }

  function unitOptions(type, selectedUnit) {
    if (!type) return '<option value="" selected>Bitte zuerst Modulart wählen</option>';
    var def = defs[type] || defs[fallbackType] || {};
    var units = def.units || {};
    var keys = Object.keys(units);
    if (!keys.length && defs[fallbackType] && defs[fallbackType].units) {
      units = defs[fallbackType].units;
      keys = Object.keys(units);
    }
    var out = '';
    keys.forEach(function(key) {
      out += '<option value="' + esc(key) + '"' + selected(selectedUnit, key) + '>' + esc(units[key]) + '</option>';
    });
    return out;
  }

  function typeOptions(selectedType) {
    var out = '<option value="" disabled' + selected(selectedType, '') + '>Bitte wählen</option>';
    Object.keys(defs || {}).forEach(function(key) {
      var label = (defs[key] && defs[key].label) ? defs[key].label : key;
      out += '<option value="' + esc(key) + '"' + selected(selectedType, key) + '>' + esc(label) + '</option>';
    });
    return out;
  }

  function storageOptionsHtml(selectedType) {
    var out = '';
    Object.keys(storageOptions || {}).forEach(function(key) {
      out += '<option value="' + esc(key) + '"' + selected(selectedType, key) + '>' + esc(storageOptions[key]) + '</option>';
    });
    return out;
  }

  function defaultTitleForType(type) {
    if (!type) return '';
    var def = defs[type] || defs[fallbackType] || {};
    return def.label || 'Lagerlogistik-Modul';
  }

  function normalizeTitleCompare(value) {
    return String(value || '').trim().toLowerCase().replace(/\s+/g, ' ');
  }

  function isKnownDefaultTitle(value) {
    var current = normalizeTitleCompare(value);
    if (!current) return false;
    return Object.keys(defs || {}).some(function(key) {
      return current === normalizeTitleCompare((defs[key] && defs[key].label) ? defs[key].label : key);
    });
  }

  function shouldAutofillTitle(titleInput) {
    if (!titleInput) return false;
    var value = String(titleInput.value || '').trim();
    var previousDefault = titleInput.getAttribute('data-default-title') || '';
    return titleInput.getAttribute('data-warehouse-title-auto') === '1' || value === '' || normalizeTitleCompare(value) === normalizeTitleCompare(previousDefault) || isKnownDefaultTitle(value);
  }

  function moduleCard(row) {
    row = row || {};
    var type = row.type && defs[row.type] ? row.type : '';
    var title = row.title || defaultTitleForType(type);
    var titleAuto = (!row.title || isKnownDefaultTitle(row.title)) ? '1' : '0';
    var hint = (defs[type] && defs[type].hint) || '';
    return [
      '<details class="w-warehouse-module wc-accordion" data-warehouse-module open>',
        '<summary class="wc-accordion__summary"><button type="button" class="wc-accordion__handle" data-accordion-sort-handle disabled aria-label="Reihenfolge ändern" aria-pressed="false" title="Reihenfolge ändern: ziehen oder Pfeiltasten verwenden; Escape bricht ab"><span class="wc-accordion__icon" uk-icon="database" aria-hidden="true"></span></button><span class="wc-accordion__heading"><span class="wc-accordion__title uk-text-break" data-warehouse-summary-title>' + esc(title || 'Neues Modul') + '</span><span class="wc-accordion__subtitle uk-text-break" data-warehouse-summary-price></span></span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary>',
        '<div class="wc-accordion__body">',
        '<div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap uk-margin-small-bottom">',
          '<strong class="uk-text-nowrap">Modul <span data-module-no></span></strong>',
          '<div class="wc-actions"><button type="button" class="uk-button uk-button-default uk-button-small" data-duplicate-warehouse-module title="Kopie dieses Moduls mit allen Eingaben direkt darunter anlegen"><span uk-icon="copy" aria-hidden="true"></span> Duplizieren</button>',
          '<button type="button" class="uk-button uk-button-default uk-button-small" data-remove-warehouse-module><span uk-icon="trash"></span> Entfernen</button></div>',
        '</div>',
        '<div class="uk-grid-small" uk-grid>',
          '<div class="uk-width-1-3@m"><label>Modulart</label><select class="uk-select" name="warehouse_module_type[]" data-warehouse-module-type required aria-label="Modulart">' + typeOptions(type) + '</select><div class="w-small w-muted" data-module-hint>' + esc(hint) + '</div></div>',
          '<div class="uk-width-2-3@m"><label>Bezeichnung im Angebot</label><input class="uk-input" name="warehouse_module_title[]" value="' + esc(title) + '" placeholder="z. B. Einlagern" data-warehouse-module-title data-warehouse-title-auto="' + esc(titleAuto) + '" data-default-title="' + esc(defaultTitleForType(type)) + '"></div>',
          '<div class="uk-width-1-4@m"><label>Einheit / Berechnung</label><select class="uk-select" name="warehouse_module_unit[]" data-warehouse-module-unit>' + unitOptions(type, row.unit || '') + '</select></div>',
          '<div class="uk-width-1-4@m"><label>Preis in EUR</label><input class="uk-input" name="warehouse_module_price_value[]" value="' + esc(row.price_value || '') + '" placeholder="z. B. 12,50"></div>',
          '<div class="uk-width-1-4@m"><label>Menge / Basis optional</label><input class="uk-input" name="warehouse_module_quantity[]" value="' + esc(row.quantity || '') + '" placeholder="z. B. 20"></div>',
          '<div class="uk-width-1-4@m"><label>Lademittel optional</label><input class="uk-input" name="warehouse_module_loading_unit[]" value="' + esc(row.loading_unit || '') + '" placeholder="Palette, Gitterbox …"></div>',
          '<div class="uk-width-1-4@m"><label>Art der Lagerung</label><select class="uk-select" name="warehouse_module_storage_type[]">' + storageOptionsHtml(row.storage_type || '') + '</select></div>',
          '<div class="uk-width-3-4@m"><label>Lagerbereich / Halle optional</label><input class="uk-input" name="warehouse_module_storage_location[]" value="' + esc(row.storage_location || '') + '" placeholder="z. B. Halle 2, Regalfeld A"></div>',
          '<div class="uk-width-1-1"><label>Beschreibung / Leistungsumfang</label><textarea class="uk-textarea" data-editorjs="off" rows="3" name="warehouse_module_description[]">' + esc(row.description || '') + '</textarea></div>',
          '<input type="hidden" name="warehouse_module_active[]" value="1">',
        '</div>',
      '</div></details>'
    ].join('');
  }

  function updateModuleSummary(item) {
    if (!item) return;
    var title = item.querySelector('[data-warehouse-module-title]');
    var type = item.querySelector('[data-warehouse-module-type]');
    var price = item.querySelector('[name="warehouse_module_price_value[]"]');
    var unit = item.querySelector('[data-warehouse-module-unit]');
    var heading = item.querySelector('[data-warehouse-summary-title]');
    var summary = item.querySelector('[data-warehouse-summary-price]');
    var value = price ? price.value.trim() : '';
    var option = unit && unit.options[unit.selectedIndex];
    if (heading) heading.textContent = (title && title.value.trim()) || defaultTitleForType(type && type.value) || 'Neues Modul';
    if (summary) summary.textContent = value === '' ? 'auf Anfrage' : 'EUR ' + value + (option && unit.value ? ' ' + option.textContent : '');
  }

  function renumberWarehouseModules() {
    document.querySelectorAll('[data-warehouse-module]').forEach(function(el, index) {
      var label = el.querySelector('[data-module-no]');
      if (label) label.textContent = String(index + 1);
      updateModuleSummary(el);
    });
    if (sorter) sorter.refresh();
    if (window.UIkit && typeof UIkit.update === 'function') UIkit.update();
  }

  function fieldValue(item, name) {
    var field = item.querySelector('[name="' + name + '[]"]');
    return field ? field.value : '';
  }

  // Kopie mit den aktuellen Eingaben direkt unter dem Quellmodul; gespeichert wird erst mit dem Formular.
  function duplicateWarehouseModule(source) {
    if (!source) return;
    var sourceTitle = source.querySelector('[data-warehouse-module-title]');
    var row = {
      type: fieldValue(source, 'warehouse_module_type'),
      title: fieldValue(source, 'warehouse_module_title'),
      unit: fieldValue(source, 'warehouse_module_unit'),
      price_value: fieldValue(source, 'warehouse_module_price_value'),
      quantity: fieldValue(source, 'warehouse_module_quantity'),
      loading_unit: fieldValue(source, 'warehouse_module_loading_unit'),
      storage_type: fieldValue(source, 'warehouse_module_storage_type'),
      storage_location: fieldValue(source, 'warehouse_module_storage_location'),
      description: fieldValue(source, 'warehouse_module_description')
    };
    var box = source.parentNode;
    if (box) box.querySelectorAll('[data-warehouse-module]').forEach(function(item) { item.open = false; });
    source.insertAdjacentHTML('afterend', moduleCard(row));
    var copy = source.nextElementSibling;
    var copyTitle = copy && copy.querySelector('[data-warehouse-module-title]');
    if (copyTitle && sourceTitle) {
      copyTitle.value = sourceTitle.value;
      copyTitle.setAttribute('data-warehouse-title-auto', sourceTitle.getAttribute('data-warehouse-title-auto') || '0');
    }
    renumberWarehouseModules();
  }

  document.addEventListener('click', function(event) {
    var addButton = event.target.closest('[data-add-warehouse-module]');
    if (addButton) {
      event.preventDefault();
      event.stopPropagation();
      var box = document.getElementById('warehouseModules');
      if (!box) return;
      box.querySelectorAll('[data-warehouse-module]').forEach(function(item) { item.open = false; });
      box.insertAdjacentHTML('beforeend', moduleCard({}));
      renumberWarehouseModules();
      return;
    }

    var duplicateButton = event.target.closest('[data-duplicate-warehouse-module]');
    if (duplicateButton) {
      event.preventDefault();
      event.stopPropagation();
      duplicateWarehouseModule(duplicateButton.closest('[data-warehouse-module]'));
      return;
    }

    var removeButton = event.target.closest('[data-remove-warehouse-module]');
    if (removeButton) {
      event.preventDefault();
      event.stopPropagation();
      var item = removeButton.closest('[data-warehouse-module]');
      if (item && document.querySelectorAll('[data-warehouse-module]').length > 1) {
        item.remove();
        renumberWarehouseModules();
      }
    }
  });

  document.addEventListener('change', function(event) {
    var select = event.target.closest('[data-warehouse-module-type]');
    if (!select) return;
    var item = select.closest('[data-warehouse-module]');
    if (!item) return;
    var type = select.value;
    var def = defs[type] || {};
    var unitSelect = item.querySelector('[data-warehouse-module-unit]');
    var hint = item.querySelector('[data-module-hint]');
    var title = item.querySelector('[data-warehouse-module-title]');
    var nextTitle = defaultTitleForType(type);
    if (unitSelect) unitSelect.innerHTML = unitOptions(type, '');
    if (hint) hint.textContent = def.hint || '';
    if (title) {
      if (shouldAutofillTitle(title)) {
        title.value = nextTitle;
        title.setAttribute('data-warehouse-title-auto', '1');
      }
      title.setAttribute('data-default-title', nextTitle);
    }
  });

  document.addEventListener('input', function(event) {
    var title = event.target.closest('[data-warehouse-module-title]');
    if (!title) return;
    title.setAttribute('data-warehouse-title-auto', String(title.value || '').trim() === '' ? '1' : '0');
  });

  // Run after type/title autofill so the summary always reflects the current fields.
  ['input', 'change'].forEach(function(name) {
    document.addEventListener(name, function(event) {
      updateModuleSummary(event.target.closest('[data-warehouse-module]'));
      if (sorter) sorter.refresh();
    });
  });
  document.addEventListener('toggle', function(event) {
    if (event.target.matches('[data-warehouse-module]')) updateModuleSummary(event.target);
  }, true);
  document.addEventListener('invalid', function(event) {
    var item = event.target.closest('[data-warehouse-module]');
    if (item) item.open = true;
  }, true);

  function initializeSorting() {
    renumberWarehouseModules();
    if (window.WcAccordionSort) {
      sorter = window.WcAccordionSort.bind(document.getElementById('warehouseModules'), {
        itemSelector: '[data-warehouse-module]', onChange: renumberWarehouseModules
      });
    }
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeSorting);
  } else {
    initializeSorting();
  }

  function updateWarehouseOrderMail(){
    var select = document.getElementById('warehouseLocationSelect');
    var email = document.getElementById('warehouseOrderEmailPreview');
    var name = document.getElementById('warehouseOrderNamePreview');
    if(!select){return;}
    var opt = select.options[select.selectedIndex];
    var orderEmail = opt ? (opt.getAttribute('data-order-email') || '') : '';
    var orderName = opt ? (opt.getAttribute('data-order-name') || '') : '';
    if(!orderName && select.value && orderEmail){ orderName = 'Auftragsbuchung ' + select.value; }
    if(email){ email.value = orderEmail; }
    if(name){ name.value = orderName; }
  }
  var warehouseLocationSelect = document.getElementById('warehouseLocationSelect');
  if(warehouseLocationSelect){
    warehouseLocationSelect.addEventListener('change', updateWarehouseOrderMail);
    updateWarehouseOrderMail();
  }
  document.querySelectorAll('[data-warehouse-location-picker]').forEach(function(picker){
    var search=picker.querySelector('[data-location-search]');
    var choices=Array.from(picker.querySelectorAll('[data-location-choice]'));
    function filter(){
      var query=search.value.trim().toLocaleLowerCase('de');
      choices.forEach(function(row){row.hidden=query!=='' && !row.textContent.toLocaleLowerCase('de').includes(query);});
      picker.querySelector('[data-location-no-results]').hidden=choices.length===0 || choices.some(function(row){return !row.hidden;});
    }
    picker.addEventListener('change',function(event){
      if(!event.target.matches('[data-location-check]'))return;
      var options=event.target.closest('[data-location-choice]').querySelector('[data-location-mail-options]');
      if(options){options.hidden=!event.target.checked;options.querySelectorAll('input').forEach(function(input){input.disabled=!event.target.checked;});}
    });
    search.addEventListener('input',filter);
  });
})();
