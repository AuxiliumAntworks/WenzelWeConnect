(function(){
  'use strict';
    var config = document.currentScript;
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
    var out = '';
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
    var type = row.type || fallbackType;
    if (!defs[type]) type = fallbackType;
    var title = row.title || defaultTitleForType(type);
    var titleAuto = (!row.title || isKnownDefaultTitle(row.title)) ? '1' : '0';
    var hint = (defs[type] && defs[type].hint) || '';
    return [
      '<div class="w-warehouse-module uk-card uk-card-default uk-card-body" data-warehouse-module style="border-left:4px solid #82BC21;margin-bottom:12px;">',
        '<div class="uk-flex uk-flex-between uk-flex-middle uk-margin-small-bottom">',
          '<strong>Modul <span data-module-no></span></strong>',
          '<button type="button" class="uk-button uk-button-default uk-button-small" data-remove-warehouse-module><span uk-icon="trash"></span> Entfernen</button>',
        '</div>',
        '<div class="uk-grid-small" uk-grid>',
          '<div class="uk-width-1-3@m"><label>Modulart</label><select class="uk-select" name="warehouse_module_type[]" data-warehouse-module-type>' + typeOptions(type) + '</select><div class="w-small w-muted" data-module-hint>' + esc(hint) + '</div></div>',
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
      '</div>'
    ].join('');
  }

  function renumberWarehouseModules() {
    document.querySelectorAll('[data-warehouse-module]').forEach(function(el, index) {
      var label = el.querySelector('[data-module-no]');
      if (label) label.textContent = String(index + 1);
    });
    if (window.UIkit && typeof UIkit.update === 'function') UIkit.update();
  }

  document.addEventListener('click', function(event) {
    var addButton = event.target.closest('[data-add-warehouse-module]');
    if (addButton) {
      event.preventDefault();
      event.stopPropagation();
      var box = document.getElementById('warehouseModules');
      if (!box) return;
      box.insertAdjacentHTML('beforeend', moduleCard({type:fallbackType}));
      renumberWarehouseModules();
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
    var type = select.value || fallbackType;
    var def = defs[type] || defs[fallbackType] || {};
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

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', renumberWarehouseModules);
  } else {
    renumberWarehouseModules();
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
})();
