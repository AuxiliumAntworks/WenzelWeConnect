(function (root) {
  'use strict';

  // Excel's text/plain clipboard is TSV, including quoted cells with line breaks.
  function readRows(text) {
    text = String(text).replace(/^\uFEFF/, '').replace(/\r\n?/g, '\n');
    if (text.length > 1000000) throw new Error('Die Excel-Tabelle ist zu groß (maximal 1 Million Zeichen).');
    var rows = [], row = [], cell = '', quoted = false, closed = false;
    function addCell() {
      // A stored scale uses one physical line per row, separated by pipes.
      var value = cell.replace(/[\t\n]+/g, ' ').trim();
      if (value.indexOf('|') !== -1) throw new Error('Eine Excel-Zelle enthält das reservierte Trennzeichen |. Bitte den Zellinhalt korrigieren.');
      row.push(value); cell = ''; closed = false;
    }
    function addRow() {
      addCell();
      if (row.some(function (value) { return value !== ''; })) rows.push(row);
      row = [];
    }
    for (var i = 0; i < text.length; i++) {
      var character = text[i];
      if (quoted) {
        if (character === '"') {
          if (text[i + 1] === '"') { cell += '"'; i++; }
          else { quoted = false; closed = true; }
        } else cell += character;
      } else if (character === '\t') addCell();
      else if (character === '\n') addRow();
      else if (character === '"' && cell === '' && !closed) quoted = true;
      else {
        if (closed) throw new Error('Die Excel-Tabelle enthält eine ungültige Anführungszeichenfolge.');
        cell += character;
      }
    }
    if (quoted) throw new Error('Die Excel-Tabelle enthält eine nicht abgeschlossene Zelle in Anführungszeichen.');
    addRow();
    if (!rows.length) throw new Error('Die Excel-Tabelle enthält keine Daten.');
    return rows;
  }

  function parse(text, hasHeaders, existingHeaders) {
    var rows = readRows(text);
    var columns = rows[0].length;
    if (columns !== 2 && columns !== 3) throw new Error('Bitte eine Versicherungstabelle mit genau zwei oder drei Spalten einfügen.');
    rows.forEach(function (values, index) {
      if (values.length !== columns) throw new Error('Zeile ' + (index + 1) + ' hat ' + values.length + ' statt ' + columns + ' Spalten.');
    });
    var headers = (existingHeaders || []).slice(0, columns);
    if (hasHeaders) {
      headers = rows.shift();
      if (headers.some(function (value) { return value === ''; })) throw new Error('Jede Spalte benötigt eine Überschrift.');
      if (!rows.length) throw new Error('Unter den Überschriften fehlen die Staffel-Zeilen.');
    }
    if (rows.length > 2000) throw new Error('Es können maximal 2.000 Staffel-Zeilen übernommen werden.');
    while (headers.length < columns) headers.push('Spalte ' + (headers.length + 1));
    var encoder = new TextEncoder();
    [headers].concat(rows).forEach(function (values) {
      values.forEach(function (value) {
        if (encoder.encode(value).length > 20000) throw new Error('Eine Tabellenzelle ist zu lang (maximal 20.000 UTF-8-Bytes).');
      });
    });
    if (encoder.encode(JSON.stringify({ scale_headers: headers, scale_rows: rows })).length > 2 * 1024 * 1024) {
      throw new Error('Die Excel-Tabelle ist zu groß für die PDF-Ausgabe.');
    }
    return { headers: headers, rows: rows, columns: columns, text: rows.map(function (values) { return values.join(' | '); }).join('\n') };
  }

  function attach(container, options) {
    options = options || {};
    var parseImport = options.parse || parse;
    if (container.dataset.insuranceImportReady) return;
    container.dataset.insuranceImportReady = '1';
    var field = container.querySelector('[name="scale_rows_text"]');
    var headerField = container.querySelector('[name="scale_headers_text"]');
    var hasHeaders = container.querySelector('[data-insurance-has-headers]');
    var preview = container.querySelector('[data-insurance-import-preview]');
    var table = container.querySelector('[data-insurance-import-table]');
    var status = container.querySelector('[data-insurance-import-status]');
    var pasteButton = container.querySelector('[data-insurance-paste]');
    var pending = null, source = '';
    container.querySelector('[data-insurance-import-controls]').hidden = false;
    function message(text, error) {
      status.textContent = text;
      status.hidden = !text;
      status.classList.toggle('uk-text-danger', !!error);
    }
    function discard() {
      pending = null; source = ''; preview.hidden = true; table.replaceChildren();
    }
    function stage(text) {
      discard(); source = text;
      try {
        pending = parseImport(text, hasHeaders.checked, headerField.value.split('|').map(function (value) { return value.trim(); }).filter(Boolean));
        var head = document.createElement('thead'), body = document.createElement('tbody');
        var headerRow = document.createElement('tr');
        pending.headers.forEach(function (value) {
          var th = document.createElement('th'); th.scope = 'col'; th.textContent = value; headerRow.appendChild(th);
        });
        head.appendChild(headerRow);
        pending.rows.forEach(function (values) {
          var tr = document.createElement('tr');
          var note = options.isNoteRow && options.isNoteRow(values);
          (note ? values.slice(0, 1) : values).forEach(function (value, index) {
            var td = document.createElement('td'); td.textContent = value;
            td.dataset.label = note ? 'Hinweis' : pending.headers[index];
            if (note) td.colSpan = pending.columns;
            tr.appendChild(td);
          });
          body.appendChild(tr);
        });
        table.append(head, body); preview.hidden = false;
        message(pending.rows.length + ' Zeilen · ' + pending.columns + ' Spalten erkannt. Noch nicht übernommen.', false);
      } catch (error) { message(error.message, true); }
    }
    field.addEventListener('paste', function (event) {
      var text = event.clipboardData && event.clipboardData.getData('text/plain');
      if (!text || !(options.acceptPaste ? options.acceptPaste(text) : text.indexOf('\t') !== -1)) return;
      event.preventDefault(); stage(text);
    });
    pasteButton.addEventListener('click', async function () {
      pasteButton.disabled = true;
      try {
        if (!navigator.clipboard || !navigator.clipboard.readText) throw new Error('clipboard');
        stage(await navigator.clipboard.readText());
      } catch (error) {
        message('Die Zwischenablage ist nicht verfügbar. Bitte die Excel-Zellen direkt im Feld „Staffel-Zeilen“ mit Strg+V bzw. ⌘V einfügen.', true);
        field.focus();
      } finally { pasteButton.disabled = false; }
    });
    hasHeaders.addEventListener('change', function () { if (source) stage(source); });
    headerField.addEventListener('input', function () {
      if (source && !hasHeaders.checked) stage(source);
      else if (!pending && !source) message('', false);
    });
    field.addEventListener('input', function () { if (!pending && !source) message('', false); });
    container.querySelector('[data-insurance-import-cancel]').addEventListener('click', function () {
      discard(); message('Excel-Import verworfen. Die Formularwerte bleiben erhalten.', false); field.focus();
    });
    container.querySelector('[data-insurance-import-apply]').addEventListener('click', function () {
      if (!pending) return;
      var count = pending.rows.length, columns = pending.columns;
      field.value = pending.text; headerField.value = pending.headers.join(' | ');
      discard();
      [field, headerField].forEach(function (input) {
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
      });
      message(count + ' Zeilen · ' + columns + ' Spalten übernommen. Noch nicht gespeichert.', false);
      field.focus();
    });
    field.form.addEventListener('submit', function (event) {
      if (pending && !container.hidden) {
        event.preventDefault();
        message('Der Excel-Import ist noch offen. Bitte die Staffel übernehmen oder den Import abbrechen.', true);
        container.querySelector('[data-insurance-import-apply]').focus();
      }
    });
  }

  if (typeof document !== 'undefined') {
    var initialize = function () { document.querySelectorAll('[data-insurance-import]').forEach(function (container) { attach(container); }); };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize);
    else initialize();
  }

  if (typeof module !== 'undefined' && module.exports) module.exports = { parse: parse, readRows: readRows, attach: attach };
  root.WenzelInsuranceImport = { parse: parse, readRows: readRows, attach: attach };
})(typeof window !== 'undefined' ? window : globalThis);
