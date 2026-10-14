(function (root) {
    'use strict';
    function fail(message) { throw new Error(message); }
    function money(value, prefix) {
        value = value.trim().replace(/^(?:EUR|€)\s*|\s*(?:EUR|€)$/giu, '').trim();
        if (!/^(?:\d+|\d{1,3}(?:[. ]\d{3})+)(?:,\d{1,2})?$|^\d+\.\d{1,2}$/.test(value)) fail(prefix + 'Ungültiger EUR-Preis: ' + value + '. Beispiel: 1.650,00 EUR.');
        if (value.includes(',')) value = value.replace(/[. ]/g, '').replace(',', '.');
        else if (!/\.\d{1,2}$/.test(value)) value = value.replace(/[. ]/g, '');
        var parts = value.split('.');
        if (parts[0].length > 7 || Number(parts[0]) > 9999999) fail(prefix + 'Der EUR-Preis ist zu groß.');
        return Number(parts[0]) * 100 + Number((parts[1] || '').padEnd(2, '0'));
    }
    function parse(text, countries) {
        if (new TextEncoder().encode(text).length > 200000) fail('Die eingefügte Liste ist zu groß (maximal 200 KB).');
        var lookup = new Map(); Object.entries(countries).forEach(function (entry) { lookup.set(entry[0].toLowerCase(), entry[0]); lookup.set(entry[1].toLowerCase(), entry[0]); });
        var rows = [], country = '', seen = new Set(), headingHasRow = true;
        text.split(/\r\n|[\n\r\v\f\u0085\u2028\u2029]/).forEach(function (line, index) {
            line = line.replace(/[\u00a0\u202f]/g, ' ').trim(); if (!line) return;
            var cells = line.split(/\t|\|/).map(function (s) { return s.trim(); });
            while (cells.length > 1 && cells[cells.length - 1] === '') cells.pop();
            var prefix = 'Zeile ' + (index + 1) + ': ';
            if (/\{[^}]*\}/.test(line)) fail(prefix + 'Bitte Variablen in der Preisliste durch konkrete Länder, Orte und Preise ersetzen.');
            if (cells.length === 1) {
                if (!lookup.has(cells[0].toLowerCase())) fail(prefix + 'Land nicht erkannt. Ländername oder ISO-Code verwenden.');
                if (!headingHasRow) fail(prefix + 'Unter der vorigen Länderüberschrift fehlt eine Preiszeile.');
                country = lookup.get(cells[0].toLowerCase()); headingHasRow = false; return;
            }
            if (['land','entladeort','entladestelle','ort'].includes(cells[0].toLowerCase()) && /preis|tarif/i.test(cells.join(' '))) return;
            if (cells.length >= 3 && ['EUR','€'].includes(cells[cells.length - 1].toUpperCase())) cells.pop();
            if (cells.length === 3) {
                var key = cells.shift().toLowerCase();
                if (!lookup.has(key)) fail(prefix + 'Land nicht erkannt.');
                country = lookup.get(key);
            }
            if (cells.length !== 2 || !country) fail(prefix + 'Erwartet: Land | Entladeort | Preis oder Entladeort | Preis unter einer Länderüberschrift.');
            var place = cells[0];
            if (!place || Array.from(place).length > 250) fail(prefix + 'Entladeort fehlt oder ist länger als 250 Zeichen.');
            var cents = money(cells[1], prefix), duplicate = country + '|' + place.toLowerCase();
            if (seen.has(duplicate)) fail(prefix + 'Entladeort kommt für dieses Land mehrfach vor: ' + place + '.');
            seen.add(duplicate); rows.push({country:country, country_name:countries[country], place:place, price_cents:cents}); headingHasRow = true;
            if (rows.length > 500) fail('Maximal 500 Entladestellen pro Baustein.');
        });
        if (!headingHasRow) fail('Unter der letzten Länderüberschrift fehlt eine Preiszeile.');
        return rows;
    }
    var api = {parse:parse, money:money};
    if (typeof module !== 'undefined' && module.exports) module.exports = api;
    if (!root.document) return;
    root.WenzelFtlPriceList = api;
    function plain(data) {
        if (!data || !Array.isArray(data.blocks)) fail('Der Editorinhalt ist ungültig.');
        return data.blocks.map(function (block) {
            if (!['paragraph','header'].includes(block.type) || typeof block.data?.text !== 'string') fail('Für die Preisliste bitte Textzeilen oder Überschriften verwenden.');
            var template = document.createElement('template'); template.innerHTML = block.data.text.replace(/<br\s*\/?\s*>/gi, '\n');
            return template.content.textContent;
        }).join('\n');
    }
    function escape(text) { var node = document.createElement('span'); node.textContent = text; return node.innerHTML; }
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-ftl-price-list]').forEach(function (container) {
            var source = container.querySelector('[name="ftl_price_source"]'), form = source.form;
            var countries = JSON.parse(container.dataset.countries), output = container.querySelector('[data-ftl-preview-output]');
            var feedback = container.querySelector('[data-ftl-feedback]'), loading = container.querySelector('[name="ftl_loading_place"]');
            var forwarding = new WeakSet(), submitting = false, validated = false;
            // Capture only this editor's Excel clipboard before generic prose normalization.
            container.addEventListener('paste', function (event) {
                if (forwarding.has(event) || !event.clipboardData || !event.target.closest('.w-editorjs-holder')) return;
                var text = event.clipboardData.getData('text/plain');
                if (!text.includes('\t')) return;
                event.preventDefault(); event.stopImmediatePropagation();
                var normalized = text.replace(/\r\n?/g, '\n').split('\n').map(function (line) { return line.split('\t').map(function (cell) { return cell.trim(); }).join(' | '); }).join('\n');
                var data = new DataTransfer(); data.setData('text/plain', normalized);
                data.setData('text/html', normalized.split('\n').filter(function (line) { return line.trim(); }).map(function (line) { return '<p>' + escape(line) + '</p>'; }).join(''));
                var replacement = new ClipboardEvent('paste', {clipboardData:data, bubbles:true, cancelable:true}); forwarding.add(replacement); event.target.dispatchEvent(replacement);
            }, true);
            async function read() {
                var editor = source._wenzelEditorJS;
                if (!editor) fail('Der Texteditor wird noch geladen. Bitte kurz warten.');
                await editor.isReady;
                var data = await editor.save(); source.value = JSON.stringify(data);
                if (new TextEncoder().encode(source.value).length > 200000) fail('Die eingefügte Liste ist zu groß (maximal 200 KB).');
                return parse(plain(data), countries);
            }
            function show(rows) {
                output.replaceChildren();
                if (!rows.length) { feedback.textContent = 'Keine Preiszeilen. Leeres Speichern entfernt die Preisliste aus diesem Baustein.'; return; }
                var groups = new Map(); rows.forEach(function (row) { if (!groups.has(row.country)) groups.set(row.country, []); groups.get(row.country).push(row); });
                groups.forEach(function (group) {
                    var section = document.createElement('section'), heading = document.createElement('h4'); heading.textContent = group[0].country_name; section.append(heading);
                    var table = document.createElement('table'); table.className = 'uk-table uk-table-small uk-table-divider uk-table-responsive';
                    var head = document.createElement('thead'), header = document.createElement('tr');
                    ['Entladeort','Preis je Komplettladung'].forEach(function (label) { var cell = document.createElement('th'); cell.textContent = label; if (label === 'Preis je Komplettladung') cell.className = 'uk-text-right'; header.append(cell); }); head.append(header); table.append(head);
                    var body = document.createElement('tbody'); group.forEach(function (row) { var tr = document.createElement('tr'), place = document.createElement('td'), price = document.createElement('td'); place.textContent = row.place; price.textContent = (row.price_cents / 100).toLocaleString('de-AT', {minimumFractionDigits:2, maximumFractionDigits:2}) + ' EUR'; price.className = 'uk-text-right@s'; tr.append(place, price); body.append(tr); }); table.append(body); section.append(table); output.append(section);
                });
                feedback.textContent = rows.length + (rows.length === 1 ? ' Entladestelle in ' : ' Entladestellen in ') + groups.size + (groups.size === 1 ? ' Land erkannt. Ladeort: ' : ' Ländern erkannt. Ladeort: ') + (loading.value.trim() || 'noch angeben') + '. Vorschau der aktuellen Eingaben.';
            }
            function error(error) { output.replaceChildren(); feedback.textContent = error.message; feedback.classList.add('uk-alert-danger'); }
            async function preview() { feedback.classList.remove('uk-alert-danger'); try { show(await read()); } catch (e) { error(e); } }
            container.querySelector('[data-ftl-preview]').addEventListener('click', preview);
            loading.addEventListener('input', function () { loading.setCustomValidity(''); });
            container.addEventListener('input', function () { output.replaceChildren(); feedback.classList.remove('uk-alert-danger'); feedback.textContent = 'Inhalt geändert. Importvorschau aktualisieren, um die aktuellen Zeilen zu prüfen.'; });
            form.addEventListener('submit', async function (event) {
                if (validated) { validated = false; return; }
                event.preventDefault(); event.stopImmediatePropagation();
                if (submitting) return;
                submitting = true; feedback.classList.remove('uk-alert-danger');
                try {
                    var rows = await read(); show(rows);
                    if (rows.length && !loading.value.trim()) { loading.setCustomValidity('Bitte den gemeinsamen Ladeort angeben.'); loading.reportValidity(); fail('Bitte den gemeinsamen Ladeort angeben.'); }
                    // A fresh task is required: requestSubmit during the original submit
                    // dispatch can be ignored by the browser's submission-in-progress flag.
                    var submitter = event.submitter;
                    window.setTimeout(function () { validated = true; form.requestSubmit(submitter || undefined); }, 0);
                } catch (e) { error(e); } finally { submitting = false; }
            }, true);
            // The common editor initializer runs on this same DOMContentLoaded event.
            window.addEventListener('load', preview, {once:true});
        });
    });
})(typeof window !== 'undefined' ? window : globalThis);
