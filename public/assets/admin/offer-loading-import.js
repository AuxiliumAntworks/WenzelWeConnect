(function (root) {
  'use strict';
  // A full-line match prevents silently importing only the understood part of a line.
  const number = '(?:[0-9]{1,3}(?:\\.[0-9]{3})+(?:,[0-9]{1,2})?|[0-9]+(?:[.,][0-9]{1,2})?)';
  const linePattern = new RegExp('^([0-9]+)\\s*[x×*]\\s*(' + number + ')\\s*[x×*]\\s*(' + number + ')\\s*[x×*]\\s*(' + number + ')\\s*cm\\s*[,;]\\s*(' + number + ')\\s*kg$', 'i');
  function decimal(value) {
    return Number(/^\d{1,3}(?:\.\d{3})+(?:,\d+)?$/.test(value) ? value.replace(/\./g, '').replace(',', '.') : value.replace(',', '.'));
  }
  function parse(text, weightMode) {
    const rows = [], errors = [];
    if (text.length > 20000) return {rows, errors: ['Der Text ist zu lang (maximal 20.000 Zeichen).']};
    // Backslashes copied from mail/Markdown may separate lines or end a line.
    const lines = text.replace(/\\[ \t]*(?:\r\n|\r|\n|$)/g, '\n').replace(/\\/g, '\n').split(/\r\n|\r|\n/);
    if (lines.filter(line => line.trim()).length > 100) return {rows, errors: ['Bitte höchstens 100 Positionen auf einmal importieren.']};
    lines.forEach(function (line, index) {
      if (!line.trim()) return;
      const match = line.trim().match(linePattern);
      if (!match) {
        errors.push('Zeile ' + (index + 1) + ': Format nicht erkannt. Beispiel: 1x 120 x 80 x 190 cm, 230 kg');
        return;
      }
      const [quantity, length, width, height, weight] = match.slice(1).map(decimal);
      const positionWeight = weightMode === 'unit' ? Math.round(weight * quantity * 100) / 100 : weight;
      if (![quantity, length, width, height, weight, positionWeight].every(value => Number.isFinite(value) && value > 0 && value <= Number.MAX_SAFE_INTEGER / 100)) {
        errors.push('Zeile ' + (index + 1) + ': Menge, Maße und Gewicht müssen gültige positive Zahlen sein.');
        return;
      }
      rows.push({quantity: String(quantity), dimensions: length + ' x ' + width + ' cm', height_cm: String(height), weight_kg: String(positionWeight)});
    });
    if (!rows.length && !errors.length) errors.push('Bitte mindestens eine Lademittelzeile einfügen.');
    return {rows, errors};
  }
  if (typeof module !== 'undefined' && module.exports) module.exports = {parse};
  if (!root.document) return;

  function field(row, name) { return row.querySelector('[name$="[' + name + ']"]'); }
  function blank(row) {
    return Array.from(row.querySelectorAll('input, select')).every(input => {
      if (input.type === 'checkbox') return !input.checked;
      if (input.name.endsWith('[quantity]')) return input.value === '' || input.value === '1';
      // A distributed price on the empty starter row is not user-entered data.
      if (input.name.endsWith('[price]') && input.readOnly) return true;
      return input.value.trim() === '';
    });
  }
  function apply(relation, rows, unit, refresh) {
    const mode = relation.querySelector('.js-ltl-weight-mode');
    if (mode && mode.value !== 'positions') {
      mode.value = 'positions';
      mode.dispatchEvent(new Event('change', {bubbles: true}));
    }
    const body = relation.querySelector('.js-ltl-positions');
    const existing = Array.from(body.querySelectorAll('.js-ltl-position'));
    let starter = existing.length === 1 && blank(existing[0]) ? existing[0] : null;
    rows.forEach(function (values) {
      let row = starter;
      starter = null;
      if (!row) {
        relation.querySelector('.js-add-ltl-position').click();
        row = body.lastElementChild;
      }
      Object.entries(values).forEach(([name, value]) => { field(row, name).value = value; });
      field(row, 'loading_unit_code').value = unit;
    });
    refresh();
    relation.dispatchEvent(new Event('input', {bubbles: true}));
    relation.dispatchEvent(new Event('change', {bubbles: true}));
  }
  function open(relation, options, refresh, trigger) {
    const dialog = document.getElementById('spotLoadingImportTemplate').content.firstElementChild.cloneNode(true);
    document.body.appendChild(dialog);
    const text = dialog.querySelector('[data-import-text]');
    const weight = dialog.querySelector('[data-import-weight]');
    const unit = dialog.querySelector('[data-import-unit]');
    const feedback = dialog.querySelector('[data-import-feedback]');
    const preview = dialog.querySelector('[data-import-preview]');
    const accept = dialog.querySelector('[data-import-apply]');
    unit.innerHTML = options;
    dialog.querySelector('[data-import-weight-notice]').hidden = relation.querySelector('.js-ltl-weight-mode')?.value !== 'total';
    function validate() {
      const result = parse(text.value, weight.value);
      feedback.textContent = result.errors.length ? result.errors.join('\n') : result.rows.length + ' Positionen erkannt.';
      feedback.classList.toggle('uk-text-danger', result.errors.length > 0);
      accept.disabled = result.errors.length > 0;
      preview.replaceChildren();
      if (result.rows.length) {
        const table = document.createElement('table');
        table.className = 'uk-table uk-table-small uk-table-divider';
        table.innerHTML = '<thead><tr><th>Anzahl</th><th>Länge × Breite</th><th>Höhe (cm)</th><th>Gewicht der Zeile (kg)</th></tr></thead><tbody></tbody>';
        result.rows.forEach(function (values) {
          const row = table.tBodies[0].insertRow();
          Object.values(values).forEach(value => { row.insertCell().textContent = value; });
        });
        preview.appendChild(table);
      }
      return result;
    }
    text.addEventListener('input', validate);
    weight.addEventListener('change', validate);
    dialog.querySelector('[data-import-cancel]').onclick = () => dialog.close();
    dialog.addEventListener('close', function () { dialog.remove(); trigger.focus(); });
    accept.onclick = function () {
      const result = validate();
      if (result.errors.length || !relation.isConnected) return;
      apply(relation, result.rows, unit.value, refresh);
      dialog.close();
    };
    dialog.showModal();
    text.focus();
  }
  root.WenzelLoadingImport = {
    bind: function (relation, options, refresh) {
      let button = relation.querySelector('.js-loading-import-open');
      if (!button) {
        button = document.createElement('button');
        button.type = 'button';
        button.className = 'uk-button uk-button-default uk-button-small js-loading-import-open';
        button.innerHTML = '<span uk-icon="upload" aria-hidden="true"></span> Lademittel importieren';
        relation.querySelector('.js-add-ltl-position').insertAdjacentElement('afterend', button);
      }
      button.onclick = () => open(relation, options, refresh, button);
    }
  };
})(typeof window === 'undefined' ? globalThis : window);
