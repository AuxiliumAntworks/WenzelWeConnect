(function (root) {
  'use strict';
  var shared = typeof module !== 'undefined' && module.exports
    ? require('./offer-insurance-import.js') : root.WenzelInsuranceImport;
  var price = '(?:(?:€|EUR)\\s*)?\\d+(?:[.,]\\d{1,3})?(?:\\s*(?:€|EUR))?';
  var percent = '[+-]?\\d+(?:[.,]\\d+)?\\s*%';
  var pricePattern = new RegExp('^' + price + '$', 'i');
  var percentPattern = new RegExp('^' + percent + '$');
  var plainRow = new RegExp('^(' + price + ')\\s+(' + price + ')\\s+(' + percent + ')$', 'i');
  var notePattern = /^je\s+weitere\b/i;

  function toTsv(rows) {
    return rows.map(function (row) {
      return row.map(function (cell) { return '"' + cell.replace(/"/g, '""') + '"'; }).join('\t');
    }).join('\n');
  }

  function parse(text, hasHeaders, existingHeaders) {
    text = String(text).replace(/^\uFEFF/, '').replace(/\r\n?/g, '\n');
    if (text.length > 1000000) throw new Error('Die Tabelle ist zu groß (maximal 1 Million Zeichen).');
    var rows;
    if (text.indexOf('\t') !== -1) {
      rows = shared.readRows(text);
    } else {
      rows = [];
      text.split('\n').forEach(function (line) {
        line = line.trim();
        if (!line) return;
        if (line.indexOf('|') !== -1) {
          // Markdown border pipes are optional; stored scale rows have none.
          var cells = line.replace(/^\|/, '').replace(/\|$/, '').split('|').map(function (cell) { return cell.trim(); });
          if (cells.every(function (cell) { return /^:?-{3,}:?$/.test(cell); })) return;
          if (cells.some(function (cell) { return cell !== ''; })) rows.push(cells);
        } else if (notePattern.test(line)) rows.push([line]);
        else {
          var match = line.match(plainRow);
          if (!match) throw new Error('Die Tabelle benötigt drei Spalten: Dieselpreis von, bis und Zuschlag in %.');
          rows.push(match.slice(1));
        }
      });
    }
    var dataStart = hasHeaders ? 1 : 0, priceCount = 0;
    rows.forEach(function (row, index) {
      if (index < dataStart) return;
      if (notePattern.test(row[0]) && row.slice(1).every(function (cell) { return cell === ''; })) {
        if (index !== rows.length - 1 || !priceCount || row.length > 3) {
          throw new Error('Der Hinweis „je weitere …“ muss nach den Preisstaffeln in der letzten Zeile stehen.');
        }
        rows[index] = [row[0], '', ''];
        return;
      }
      if (row.length !== 3 || !pricePattern.test(row[0]) || !pricePattern.test(row[1]) || !percentPattern.test(row[2])) {
        throw new Error('Zeile ' + (index + 1) + ': Erwartet werden zwei Dieselpreise und ein Zuschlag in %.');
      }
      priceCount++;
    });
    if (!priceCount) throw new Error('Die Tabelle enthält keine Preisstaffeln.');
    var headers = existingHeaders || [];
    if (!headers.length || headers.join('|') === 'Dieselpreis-Bereich|Zuschlag|Hinweis') {
      headers = ['Dieselpreise von', 'bis', 'Aufschlag'];
    }
    if (headers.some(function (header) { return /[|\r\n]/.test(header); })) {
      throw new Error('Eine Überschrift enthält das reservierte Trennzeichen | oder einen Zeilenumbruch.');
    }
    // Reuse the shared limits and storage format, without converting decimals,
    // recalculating brackets or interpreting the continuation note as a tariff.
    return shared.parse(toTsv(rows), hasHeaders, headers);
  }

  if (typeof document !== 'undefined') {
    var initialize = function () {
      document.querySelectorAll('[data-fuel-import]').forEach(function (container) {
        shared.attach(container, {
          parse: parse,
          acceptPaste: function (text) { return /[\t\r\n|]/.test(text) || plainRow.test(text.trim()); },
          isNoteRow: function (row) { return notePattern.test(row[0]) && row[1] === '' && row[2] === ''; }
        });
      });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize);
    else initialize();
  }
  if (typeof module !== 'undefined' && module.exports) module.exports = { parse: parse };
  root.WenzelFuelImport = { parse: parse };
})(typeof window !== 'undefined' ? window : globalThis);
