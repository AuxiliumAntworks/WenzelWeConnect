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
      field(row, 'loading_unit_code').value = values.loading_unit_code ?? unit;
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
    const addresses = dialog.querySelector('[data-import-addresses]');
    const accept = dialog.querySelector('[data-import-apply]');
    const ai = dialog.querySelector('[data-import-ai]');
    const form = relation.closest('form');
    const customer = document.getElementById('spotOfferCustomerId');
    const aiConfigured = !ai.disabled;
    let aiResult = null, request = null, revision = 0, aiMode = false, addressSnapshot = '', recognizedContext = '';
    unit.innerHTML = options;
    dialog.querySelector('[data-import-weight-notice]').hidden = relation.querySelector('.js-ltl-weight-mode')?.value !== 'total';
    function status(message, error) {
      feedback.textContent = message;
      feedback.classList.toggle('uk-text-danger', !!error);
    }
    function contextSnapshot() {
      return JSON.stringify([customer?.value, form?.querySelector('[name="offer_id"]')?.value, form?.querySelector('[name="id"]')?.value]);
    }
    function stopSnapshot() {
      return JSON.stringify(Array.from(relation.querySelectorAll('.w-spot-stop-editor input,.w-spot-stop-editor select')).map(el => [el.name, el.value]));
    }
    function cancelRequest() {
      revision++;
      if (request) request.abort();
      request = null;
      ai.disabled = !aiConfigured;
      ai.textContent = 'Mit KI erkennen';
    }
    function reset() {
      cancelRequest();
      aiResult = null;
      preview.replaceChildren(); addresses.replaceChildren();
      accept.disabled = true;
    }
    function localPreview() {
      reset(); aiMode = false; weight.disabled = false; unit.disabled = false;
      const result = parse(text.value, weight.value);
      status(result.errors.length ? result.errors.join('\n') : result.rows.length + ' Positionen erkannt.', result.errors.length);
      accept.disabled = result.errors.length > 0;
      if (result.rows.length) {
        const table = document.createElement('table');
        table.className = 'uk-table uk-table-small uk-table-divider';
        table.innerHTML = '<thead><tr><th>Anzahl</th><th>Länge × Breite</th><th>Höhe (cm)</th><th>Gewicht der Zeile (kg)</th></tr></thead><tbody></tbody>';
        result.rows.forEach(values => {
          const row = table.tBodies[0].insertRow();
          Object.values(values).forEach(value => { row.insertCell().textContent = value; });
        });
        preview.appendChild(table);
      }
      return result;
    }
    function aiRows() {
      return Array.from(preview.querySelectorAll('[data-ai-row]')).map(row => {
        const values = {};
        row.querySelectorAll('[data-ai-field]').forEach(input => { values[input.dataset.aiField] = input.value.trim(); });
        const {length_cm, width_cm, ...rest} = values;
        return {...rest, dimensions: length_cm && width_cm ? length_cm + ' x ' + width_cm + ' cm' : ''};
      });
    }
    function checkAi() {
      const inputs = Array.from(preview.querySelectorAll('input'));
      let valid = aiRows().length > 0 && inputs.every(input => input.checkValidity());
      preview.querySelectorAll('[data-ai-row]').forEach(row => {
        const length = row.querySelector('[data-ai-field="length_cm"]');
        const width = row.querySelector('[data-ai-field="width_cm"]');
        if (!!length.value !== !!width.value) valid = false;
      });
      addresses.querySelectorAll('[data-ai-address-apply]:checked').forEach(checkbox => {
        if (!checkbox.closest('[data-ai-address]').querySelector('[data-ai-address-field="country"]').value) valid = false;
      });
      accept.disabled = !valid;
      return valid;
    }
    function renderAddresses(data) {
      ['sender','recipient'].forEach(side => {
        const stop = data[side];
        if (!stop || !['name','street','country','zip','city'].some(key => stop[key])) return;
        const editor = relation.querySelector('[data-stop-side="' + side + '"].w-spot-stop-editor');
        if (!editor) return;
        const existing = editor.querySelector('.js-spot-stop');
        const occupied = existing && ['name','street','zip','city'].some(key => field(existing, key)?.value.trim());
        const box = document.createElement('div');
        box.className = 'w-soft uk-padding-small uk-margin-small-top';
        box.dataset.aiAddress = side;
        const label = document.createElement('label');
        const checkbox = document.createElement('input');
        checkbox.type = 'checkbox'; checkbox.className = 'uk-checkbox'; checkbox.checked = !occupied;
        checkbox.dataset.aiAddressApply = side;
        label.append(checkbox, document.createTextNode(' ' + (side === 'sender' ? 'Absender' : 'Empfänger') + (occupied ? ' – erste Adresse ersetzen' : ' übernehmen') + (stop.customer_matched ? ' (Kundenadresse erkannt)' : '')));
        box.appendChild(label);
        const grid = document.createElement('div'); grid.className = 'w-loading-import-address';
        [['name','Firma'],['street','Straße'],['country','Land'],['zip','PLZ'],['city','Ort']].forEach(([key,title]) => {
          const label = document.createElement('label'); label.textContent = title;
          const input = key === 'country' ? document.createElement('select') : document.createElement('input');
          input.className = key === 'country' ? 'uk-select' : 'uk-input';
          input.dataset.aiAddressField = key;
          if (key === 'country') {
            const source = editor.querySelector('select[name$="[country]"]');
            if (source) Array.from(source.options).forEach(option => input.appendChild(option.cloneNode(true)));
            if (!Array.from(input.options).some(o => o.value === '')) input.prepend(new Option('Land wählen', ''));
            input.dataset.countrySelect = '1';
          }
          input.value = stop[key] || '';
          label.appendChild(input); grid.appendChild(label);
        });
        box.appendChild(grid); box.addEventListener('input', checkAi); box.addEventListener('change', checkAi); addresses.appendChild(box);
      });
    }
    function renderAi(data) {
      preview.replaceChildren(); addresses.replaceChildren();
      if (!data || !Array.isArray(data.rows) || data.rows.length > 100) throw new Error('Ungültige Antwort der KI-Erkennung.');
      const table = document.createElement('table'); table.className = 'uk-table uk-table-small uk-table-divider w-loading-ai-table';
      table.innerHTML = '<thead><tr><th>Anzahl</th><th>Lademittel</th><th>Länge (cm)</th><th>Breite (cm)</th><th>Höhe (cm)</th><th>Gewicht gesamt (kg)</th><th>Beschreibung / Hinweise</th><th></th></tr></thead><tbody></tbody>';
      data.rows.forEach((values, index) => {
        const row = table.tBodies[0].insertRow(); row.dataset.aiRow = String(index);
        ['quantity','loading_unit_code','length_cm','width_cm','height_cm','weight_kg','description'].forEach(key => {
          const input = document.createElement(key === 'loading_unit_code' ? 'select' : 'input');
          input.dataset.aiField = key;
          input.setAttribute('aria-label', table.tHead.rows[0].cells[row.cells.length].textContent + ' Position ' + (index + 1));
          input.className = key === 'loading_unit_code' ? 'uk-select' : 'uk-input';
          if (key === 'loading_unit_code') input.innerHTML = options;
          else if (key !== 'description') { input.type = 'number'; input.min = '0.01'; input.max = '100000000'; input.step = '0.01'; input.required = key === 'quantity'; }
          input.value = values[key] ?? '';
          input.addEventListener('input', checkAi);
          row.insertCell().appendChild(input);
        });
        const remove = document.createElement('button'); remove.type = 'button'; remove.className = 'uk-button uk-button-default uk-button-small'; remove.textContent = '×'; remove.setAttribute('aria-label', 'Vorschlag entfernen');
        row.insertCell().appendChild(remove);
        const note = table.tBodies[0].insertRow(); const cell = note.insertCell(); cell.colSpan = 8; cell.className = 'w-small w-muted';
        cell.textContent = [values.source ? 'Quelle: ' + values.source : '', values.warning || ''].filter(Boolean).join(' · ');
        remove.onclick = () => { row.remove(); note.remove(); checkAi(); };
      });
      preview.appendChild(table); renderAddresses(data); checkAi();
      status((data.rows.length ? data.rows.length + ' Positionen erkannt. Vorschläge prüfen; fehlende Anzahl ergänzen. Maße paarweise ergänzen oder leer lassen. Bei Adressübernahme auch das Land wählen.' : 'Keine eindeutigen Lademittelpositionen erkannt.') + (data.warning ? '\n' + data.warning : ''), false);
    }
    text.addEventListener('input', () => {
      if (!aiMode) localPreview();
      else { reset(); status('Text geändert. Bitte erneut mit KI erkennen.', false); }
    });
    weight.addEventListener('change', localPreview);
    dialog.querySelector('[data-import-local]').onclick = localPreview;
    ai.onclick = async function () {
      reset(); aiMode = true; weight.disabled = true; unit.disabled = true;
      const source = text.value.trim();
      if (!source || source.length > 20000) { status('Bitte einen Mailtext mit höchstens 20.000 Zeichen einfügen.', true); return; }
      const csrf = form?.querySelector('[name="_csrf"]');
      const offerId = form?.querySelector('[name="offer_id"]')?.value;
      const blockId = form?.querySelector('[name="id"]')?.value;
      if (!csrf || !offerId || !blockId) { status('Bitte die Seite neu laden und erneut versuchen.', true); return; }
      const version = revision, context = contextSnapshot();
      addressSnapshot = stopSnapshot();
      const controller = new AbortController(); request = controller;
      const timeout = setTimeout(() => controller.abort(), 55000);
      ai.disabled = true; ai.textContent = 'KI erkennt …'; status('Mailtext wird ausgewertet …', false);
      try {
        const response = await fetch('/system/offers/loading-import/extract', {
          method: 'POST', credentials: 'same-origin', signal: controller.signal,
          headers: {'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8', Accept:'application/json'},
          body: new URLSearchParams({_csrf:csrf.value, offer_id:offerId, block_id:blockId, text:source})
        });
        const data = await response.json();
        if (version !== revision || !dialog.isConnected) return;
        if (contextSnapshot() !== context) throw new Error('Der Angebotskunde wurde geändert. Bitte erneut erkennen.');
        if (!response.ok || !data.ok) throw new Error(data.error || 'Die KI-Erkennung ist derzeit nicht verfügbar.');
        renderAi(data.result); aiResult = data.result; recognizedContext = context;
      } catch (error) {
        if (version === revision && dialog.isConnected) {
          aiResult = null; preview.replaceChildren(); addresses.replaceChildren(); accept.disabled = true;
          status(error.name === 'AbortError' ? 'Zeitüberschreitung. Bitte erneut versuchen.' : (error instanceof SyntaxError ? 'Die Antwort konnte nicht gelesen werden. Bitte erneut anmelden oder später versuchen.' : error.message), true);
        }
      } finally {
        clearTimeout(timeout);
        if (version === revision) { request = null; ai.disabled = !aiConfigured; ai.textContent = 'Mit KI erkennen'; }
      }
    };
    dialog.querySelector('[data-import-cancel]').onclick = () => dialog.close();
    dialog.addEventListener('close', function () { cancelRequest(); dialog.remove(); trigger.focus(); });
    accept.onclick = function () {
      if (!relation.isConnected) return;
      if (aiMode) {
        if (!aiResult || !checkAi()) return;
        if (contextSnapshot() !== recognizedContext) { reset(); status('Der Angebotskontext wurde geändert. Bitte erneut erkennen.', true); return; }
        const selected = Array.from(addresses.querySelectorAll('[data-ai-address-apply]:checked'));
        if (selected.length && addressSnapshot !== stopSnapshot()) {
          status('Die Relationsadressen wurden inzwischen geändert. Bitte erneut erkennen oder die Adressübernahme abwählen.', true); return;
        }
        selected.forEach(checkbox => {
          const side = checkbox.dataset.aiAddressApply;
          const editor = relation.querySelector('[data-stop-side="' + side + '"].w-spot-stop-editor');
          let stop = editor.querySelector('.js-spot-stop');
          if (!stop) { editor.querySelector('.js-spot-stop-add').click(); stop = editor.querySelector('.js-spot-stop'); }
          checkbox.closest('[data-ai-address]').querySelectorAll('[data-ai-address-field]').forEach(input => {
            const target = field(stop, input.dataset.aiAddressField);
            if (target) { target.value = input.value; target.dispatchEvent(new Event('change', {bubbles:true})); }
          });
        });
        apply(relation, aiRows(), '', refresh);
      } else {
        const result = localPreview();
        if (result.errors.length) return;
        apply(relation, result.rows, unit.value, refresh);
      }
      dialog.close();
    };
    dialog.showModal(); text.focus();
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
