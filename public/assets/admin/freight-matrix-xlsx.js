/*
 * Frachtmatrix-Import mit Excel-Datei (Nutzerauftrag 10.11.2026).
 * Liest eine .xlsx-Arbeitsmappe ausschließlich im Browser und liefert je sichtbarem
 * Tabellenblatt den Tabellentext, wie ihn das Kopieren des Bereichs aus Excel ergibt:
 * tabulatorgetrennt, angezeigte Werte im deutschen Format, Formeln mit dem gespeicherten
 * Ergebnis. Die Datei wird weder hochgeladen noch gespeichert; Makros werden nicht ausgeführt.
 */
(() => {
    'use strict';
    const MAX_FILE_BYTES = 5 * 1024 * 1024;
    const MAX_ENTRY_BYTES = 40 * 1024 * 1024;
    const MAX_TOTAL_BYTES = 80 * 1024 * 1024;
    const MAX_ROWS = 5000;
    const MAX_COLUMNS = 200;
    const MAX_TEXT_BYTES = 1048576; // Grenze des Tabellenfelds im Server (excel_matrix_data).
    const MONTHS = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    const MONTHS_SHORT = ['Jan', 'Feb', 'Mrz', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez'];
    const DAYS = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];
    const DAYS_SHORT = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
    // Eingebaute Zahlenformate (deutsches Excel; 5–8 und 41–44 sind gebietsabhängig).
    const BUILTIN = {
        0: 'General', 1: '0', 2: '0.00', 3: '#,##0', 4: '#,##0.00',
        5: '#,##0 "€";-#,##0 "€"', 6: '#,##0 "€";[Red]-#,##0 "€"', 7: '#,##0.00 "€";-#,##0.00 "€"', 8: '#,##0.00 "€";[Red]-#,##0.00 "€"',
        9: '0%', 10: '0.00%', 11: '0.00E+00', 12: 'General', 13: 'General',
        14: 'dd.mm.yyyy', 15: 'dd. mmm yy', 16: 'dd. mmm', 17: 'mmm yy', 18: 'h:mm AM/PM', 19: 'h:mm:ss AM/PM',
        20: 'hh:mm', 21: 'hh:mm:ss', 22: 'dd.mm.yyyy hh:mm',
        37: '#,##0 ;-#,##0 ', 38: '#,##0 ;[Red]-#,##0 ', 39: '#,##0.00 ;-#,##0.00 ', 40: '#,##0.00 ;[Red]-#,##0.00 ',
        41: '_-* #,##0_-;-* #,##0_-;_-* "-"_-;_-@_-', 42: '_-* #,##0 "€"_-;-* #,##0 "€"_-;_-* "-" "€"_-;_-@_-',
        43: '_-* #,##0.00_-;-* #,##0.00_-;_-* "-"??_-;_-@_-', 44: '_-* #,##0.00 "€"_-;-* #,##0.00 "€"_-;_-* "-"?? "€"_-;_-@_-',
        45: 'mm:ss', 46: '[h]:mm:ss', 47: 'mm:ss.0', 48: '##0.0E+0', 49: '@'
    };

    class XlsxError extends Error {}
    const fail = message => { throw new XlsxError(message); };

    // ---------- ZIP ----------
    async function unzip(buffer) {
        const view = new DataView(buffer);
        const bytes = new Uint8Array(buffer);
        if (bytes.length < 22 || view.getUint32(0, true) !== 0x04034b50) {
            if (bytes.length >= 8 && view.getUint32(0, true) === 0xe011cfd0) fail('Die Datei ist kennwortgeschützt oder im alten .xls-Format. Bitte in Excel ohne Kennwort als .xlsx speichern.');
            fail('Die Datei ist keine gültige .xlsx-Arbeitsmappe.');
        }
        let eocd = -1;
        for (let i = bytes.length - 22; i >= Math.max(0, bytes.length - 22 - 65535); i--) {
            if (view.getUint32(i, true) === 0x06054b50) { eocd = i; break; }
        }
        if (eocd < 0) fail('Die Excel-Datei ist beschädigt oder unvollständig.');
        const count = view.getUint16(eocd + 10, true);
        let offset = view.getUint32(eocd + 16, true);
        if (count === 0xffff || offset === 0xffffffff) fail('Die Excel-Datei ist für den Frachtmatrix-Import zu groß.');
        if (count > 5000) fail('Die Excel-Datei enthält zu viele Bestandteile.');
        const entries = new Map();
        const decoder = new TextDecoder('utf-8');
        for (let n = 0; n < count; n++) {
            if (offset + 46 > bytes.length || view.getUint32(offset, true) !== 0x02014b50) fail('Die Excel-Datei ist beschädigt.');
            const flags = view.getUint16(offset + 8, true);
            const method = view.getUint16(offset + 10, true);
            const compressed = view.getUint32(offset + 20, true);
            const size = view.getUint32(offset + 24, true);
            const nameLength = view.getUint16(offset + 28, true);
            const extraLength = view.getUint16(offset + 30, true);
            const commentLength = view.getUint16(offset + 32, true);
            const local = view.getUint32(offset + 42, true);
            const name = decoder.decode(bytes.subarray(offset + 46, offset + 46 + nameLength));
            if (flags & 1) fail('Die Datei ist kennwortgeschützt. Bitte in Excel ohne Kennwort als .xlsx speichern.');
            entries.set(name, {method, compressed, size, local});
            offset += 46 + nameLength + extraLength + commentLength;
        }
        let total = 0;
        return {
            names: () => [...entries.keys()],
            has: name => entries.has(name),
            async text(name) {
                const entry = entries.get(name);
                if (!entry) return null;
                if (entry.size > MAX_ENTRY_BYTES) fail('Die Excel-Datei ist für den Frachtmatrix-Import zu groß.');
                total += entry.size;
                if (total > MAX_TOTAL_BYTES) fail('Die Excel-Datei ist für den Frachtmatrix-Import zu groß.');
                const at = entry.local;
                if (at + 30 > bytes.length || view.getUint32(at, true) !== 0x04034b50) fail('Die Excel-Datei ist beschädigt.');
                const start = at + 30 + view.getUint16(at + 26, true) + view.getUint16(at + 28, true);
                const data = bytes.subarray(start, start + entry.compressed);
                if (data.length !== entry.compressed) fail('Die Excel-Datei ist beschädigt oder unvollständig.');
                let raw;
                if (entry.method === 0) raw = data;
                else if (entry.method === 8) raw = await inflate(data, entry.size);
                else fail('Die Excel-Datei verwendet ein nicht unterstütztes Komprimierungsverfahren.');
                return decoder.decode(raw);
            }
        };
    }

    async function inflate(data, expected) {
        if (typeof DecompressionStream !== 'function') fail('Dieser Browser kann Excel-Dateien nicht lesen. Bitte den Bereich in Excel kopieren und einfügen.');
        const stream = new Blob([data]).stream().pipeThrough(new DecompressionStream('deflate-raw'));
        const reader = stream.getReader();
        const chunks = [];
        let length = 0;
        for (;;) {
            let result;
            try { result = await reader.read(); } catch (_) { fail('Die Excel-Datei ist beschädigt.'); }
            if (result.done) break;
            length += result.value.length;
            if (length > Math.max(expected, 0) || length > MAX_ENTRY_BYTES) { reader.cancel().catch(() => {}); fail('Die Excel-Datei ist beschädigt oder zu groß.'); }
            chunks.push(result.value);
        }
        const out = new Uint8Array(length);
        let position = 0;
        for (const chunk of chunks) { out.set(chunk, position); position += chunk.length; }
        return out;
    }

    // ---------- XML ----------
    function xml(text, what) {
        const doc = new DOMParser().parseFromString(text, 'application/xml');
        if (doc.getElementsByTagName('parsererror').length) fail(`Die Excel-Datei ist beschädigt (${what}).`);
        return doc;
    }
    const children = (node, name) => Array.from(node.childNodes).filter(child => child.nodeType === 1 && child.localName === name);
    const child = (node, name) => children(node, name)[0] || null;
    const all = (doc, name) => Array.from(doc.getElementsByTagNameNS('*', name));
    function relAttr(node, name) {
        for (const attr of Array.from(node.attributes)) if (attr.localName === name && attr.prefix) return attr.value;
        return node.getAttribute(name) || '';
    }
    function resolve(base, target) {
        if (target.startsWith('/')) return target.slice(1);
        const parts = base.split('/').slice(0, -1);
        for (const part of target.split('/')) {
            if (part === '..') parts.pop(); else if (part && part !== '.') parts.push(part);
        }
        return parts.join('/');
    }
    function richText(node) {
        // Phonetische Hilfstexte (rPh) gehören nicht zum angezeigten Inhalt.
        let text = '';
        for (const part of Array.from(node.childNodes)) {
            if (part.nodeType !== 1) continue;
            if (part.localName === 't') text += part.textContent;
            else if (part.localName === 'r') for (const t of children(part, 't')) text += t.textContent;
        }
        return text;
    }

    // ---------- Zahlenformate ----------
    function splitSections(format) {
        const sections = [];
        let current = '', quoted = false;
        for (let i = 0; i < format.length; i++) {
            const c = format[i];
            if (c === '"') quoted = !quoted;
            if (!quoted && c === '\\') { current += c + (format[i + 1] ?? ''); i++; continue; }
            if (!quoted && c === ';') { sections.push(current); current = ''; continue; }
            current += c;
        }
        sections.push(current);
        return sections;
    }

    function tokens(section) {
        // Liefert Literale und Formatzeichen; Farben, Gebietskennungen und Füllzeichen entfallen.
        const out = [];
        for (let i = 0; i < section.length; i++) {
            const c = section[i];
            if (c === '"') {
                const end = section.indexOf('"', i + 1);
                out.push({lit: section.slice(i + 1, end < 0 ? undefined : end)});
                i = end < 0 ? section.length : end;
            } else if (c === '\\') { out.push({lit: section[i + 1] ?? ''}); i++; }
            else if (c === '_') { out.push({lit: ' '}); i++; }
            else if (c === '*') { i++; }
            else if (c === '[') {
                const end = section.indexOf(']', i);
                const inner = section.slice(i + 1, end < 0 ? undefined : end);
                const currency = /^\$([^-\]]*)/.exec(inner);
                if (currency && currency[1]) out.push({lit: currency[1]});
                else if (/^(h+|m+|s+)$/i.test(inner)) out.push({fmt: '[' + inner + ']'});
                i = end < 0 ? section.length : end;
            } else out.push({fmt: c});
        }
        return out;
    }

    const isDateFormat = section => /[dmyhs]/i.test(tokens(section).filter(t => t.fmt !== undefined).map(t => t.fmt).join('').replace(/E[+-]/gi, '').replace(/General/gi, ''));

    // Kaufmännisch runden wie Excel (auf Basis der 15 signifikanten Stellen).
    function fixed(value, decimals) {
        // Dezimale Zeichenkette der 15 signifikanten Stellen runden, um Binärfehler (1,005) zu vermeiden.
        const clean = Number(Math.abs(value).toPrecision(15));
        let text = String(clean);
        if (/e/i.test(text)) text = clean.toFixed(Math.min(100, decimals + 20));
        const [int, frac = ''] = text.split('.');
        const digits = (int + frac.padEnd(decimals + 1, '0')).split('').map(Number);
        const keep = int.length + decimals;
        const round = digits[keep] >= 5;
        let result = digits.slice(0, keep);
        if (round) {
            let i = result.length - 1;
            while (i >= 0) { if (result[i] === 9) { result[i] = 0; i--; } else { result[i]++; break; } }
            if (i < 0) result.unshift(1);
        }
        const intLength = result.length - decimals;
        return {int: result.slice(0, intLength).join('').replace(/^0+(?=\d)/, '') || '0', frac: result.slice(intLength).join('')};
    }
    const group = int => int.replace(/\B(?=(\d{3})+(?!\d))/g, '.');

    function general(value) {
        if (!Number.isFinite(value)) return String(value);
        if (value === 0) return '0';
        const abs = Math.abs(value);
        if (abs >= 1e11 || abs < 1e-9) {
            const [mantissa, exponent] = value.toExponential(5).split('e');
            const m = mantissa.replace(/\.?0+$/, '').replace('.', ',');
            const e = Number(exponent);
            return `${m}E${e < 0 ? '-' : '+'}${String(Math.abs(e)).padStart(2, '0')}`;
        }
        // Wie die Excel-Anzeige „Standard“ bei ausreichender Spaltenbreite: höchstens 11 Zeichen.
        const intDigits = Math.max(1, Math.floor(Math.log10(abs)) + 1);
        const decimals = Math.max(0, Math.min(15 - intDigits, 10 - intDigits - (value < 0 ? 1 : 0)));
        const {int, frac} = fixed(value, Math.max(decimals, 0));
        const trimmed = frac.replace(/0+$/, '');
        return (value < 0 ? '-' : '') + int + (trimmed ? ',' + trimmed : '');
    }

    function numberSection(value, section) {
        const list = tokens(section);
        const pattern = list.filter(t => t.fmt !== undefined).map(t => t.fmt).join('');
        if (/general/i.test(pattern)) {
            return list.map(t => t.lit ?? '').join('').trim() === '' ? general(value) : replaceGeneral(list, general(value));
        }
        let percent = 0, scientific = /E[+-]/i.test(pattern);
        for (const t of list) if (t.fmt === '%') percent++;
        let scaled = value * Math.pow(100, percent);
        // Platzhalter bestimmen: Ganzzahl-, Nachkomma- und Tausenderanteil.
        const placeholders = /[0#?]/;
        let firstDigit = -1, lastDigit = -1;
        list.forEach((t, i) => { if (t.fmt !== undefined && placeholders.test(t.fmt)) { if (firstDigit < 0) firstDigit = i; lastDigit = i; } });
        if (firstDigit < 0) return list.map(t => t.lit ?? (t.fmt === '@' ? '' : t.fmt)).join('');
        let decimals = 0, minInt = 0, thousands = false, seenPoint = false, exponentDigits = 0, inExponent = false;
        for (let i = firstDigit; i <= lastDigit + (scientific ? 3 : 0) && i < list.length; i++) {
            const f = list[i].fmt;
            if (f === undefined) continue;
            if (inExponent) { if (/[0#?]/.test(f)) exponentDigits++; continue; }
            if (/^[eE]$/.test(f)) { inExponent = true; continue; }
            if (f === '.') { seenPoint = true; continue; }
            if (f === ',') { if (!seenPoint) thousands = true; continue; }
            if (/[0#?]/.test(f)) { if (seenPoint) decimals++; else if (f === '0') minInt++; }
        }
        // Nachgestellte Kommas teilen durch 1000.
        let k = lastDigit + 1;
        while (k < list.length && list[k].fmt === ',') { scaled /= 1000; k++; }
        let body;
        if (scientific) {
            const exp = scaled === 0 ? 0 : Math.floor(Math.log10(Math.abs(scaled)));
            const mantissa = scaled / Math.pow(10, exp);
            const {int, frac} = fixed(mantissa, decimals);
            body = int + (decimals ? ',' + frac : '') + 'E' + (exp < 0 ? '-' : '+') + String(Math.abs(exp)).padStart(Math.max(exponentDigits, 1), '0');
        } else {
            let {int, frac} = fixed(scaled, decimals);
            if (minInt === 0 && int === '0') int = '';
            int = int.padStart(minInt, '0');
            if (thousands) int = group(int);
            body = int + (decimals ? ',' + frac : (seenPoint ? ',' : ''));
        }
        let out = '', placed = false;
        list.forEach((t, i) => {
            if (i >= firstDigit && i <= k - 1) { if (!placed) { out += body; placed = true; } return; }
            if (scientific && i > lastDigit && i <= lastDigit + 3 && t.fmt !== undefined && /[eE+\-0#?]/.test(t.fmt)) return;
            if (t.lit !== undefined) out += t.lit;
            else if (t.fmt === '%' || t.fmt === '-' || t.fmt === '+' || t.fmt === '(' || t.fmt === ')' || t.fmt === ' ' || t.fmt === '/' || t.fmt === ':' || t.fmt === '€' || t.fmt === '$') out += t.fmt;
            else if (t.fmt === '@') out += '';
            else if (!/[0#?.,]/.test(t.fmt)) out += t.fmt;
        });
        return out;
    }

    function replaceGeneral(list, text) {
        let out = '', done = false, buffer = '';
        for (const t of list) {
            if (t.fmt !== undefined) {
                buffer += t.fmt;
                if (/general$/i.test(buffer) && !done) { out = out.slice(0, out.length - 6); out += text; done = true; buffer = ''; continue; }
                out += t.fmt;
            } else { out += t.lit; buffer = ''; }
        }
        return out.replace(/[Gg]enera$/, '');
    }

    function dateParts(serial, date1904) {
        let days = Math.floor(serial);
        const seconds = Math.round((serial - days) * 86400);
        if (!date1904) { if (days > 59) days -= 1; days -= 1; } // Excel-Schaltjahrfehler 1900
        else days += 1461;
        const base = Date.UTC(1900, 0, 1) + days * 86400000 + seconds * 1000;
        const d = new Date(base);
        return {y: d.getUTCFullYear(), m: d.getUTCMonth(), d: d.getUTCDate(), w: d.getUTCDay(), h: d.getUTCHours(), mi: d.getUTCMinutes(), s: d.getUTCSeconds(), seconds: Math.round(serial * 86400)};
    }

    function dateSection(serial, section, date1904) {
        const p = dateParts(serial, date1904);
        const list = tokens(section);
        const ampm = list.some(t => t.fmt === 'A' || t.fmt === 'a') && /AM\/PM|A\/P/i.test(list.map(t => t.fmt ?? '').join(''));
        let out = '';
        const fmt = [];
        for (const t of list) {
            if (t.lit !== undefined) { fmt.push({lit: t.lit}); continue; }
            const last = fmt[fmt.length - 1];
            if (last && last.code && last.code[0].toLowerCase() === t.fmt.toLowerCase() && /[dmyhs]/i.test(t.fmt)) last.code += t.fmt;
            else fmt.push(/[dmyhs]/i.test(t.fmt) || t.fmt.startsWith('[') ? {code: t.fmt} : {lit: t.fmt});
        }
        fmt.forEach((f, i) => {
            if (!f.code) return;
            const c = f.code.toLowerCase();
            if (c[0] === 'm') {
                const prev = fmt.slice(0, i).reverse().find(x => x.code);
                const next = fmt.slice(i + 1).find(x => x.code);
                if ((prev && /^h/.test(prev.code.toLowerCase()) || prev && /^\[h/.test(prev.code.toLowerCase())) || (next && /^s/.test(next.code.toLowerCase()))) f.minute = true;
            }
        });
        for (const f of fmt) {
            if (!f.code) { out += f.lit; continue; }
            const c = f.code.toLowerCase();
            if (c.startsWith('[h')) out += String(Math.floor(p.seconds / 3600)).padStart(c.length - 2, '0');
            else if (c.startsWith('[m')) out += String(Math.floor(p.seconds / 60)).padStart(c.length - 2, '0');
            else if (c.startsWith('[s')) out += String(p.seconds).padStart(c.length - 2, '0');
            else if (c[0] === 'y') out += c.length <= 2 ? String(p.y % 100).padStart(2, '0') : String(p.y);
            else if (c[0] === 'd') out += c.length === 1 ? p.d : c.length === 2 ? String(p.d).padStart(2, '0') : c.length === 3 ? DAYS_SHORT[p.w] : DAYS[p.w];
            else if (c[0] === 'h') { const h = ampm ? ((p.h % 12) || 12) : p.h; out += c.length > 1 ? String(h).padStart(2, '0') : h; }
            else if (c[0] === 's') out += c.length > 1 ? String(p.s).padStart(2, '0') : p.s;
            else if (c[0] === 'm' && f.minute) out += c.length > 1 ? String(p.mi).padStart(2, '0') : p.mi;
            else if (c[0] === 'm') out += c.length === 1 ? p.m + 1 : c.length === 2 ? String(p.m + 1).padStart(2, '0') : c.length === 3 ? MONTHS_SHORT[p.m] : c.length === 4 ? MONTHS[p.m] : MONTHS[p.m][0];
        }
        if (ampm) out = out.replace(/AM\/PM/i, p.h < 12 ? 'AM' : 'PM').replace(/A\/P/i, p.h < 12 ? 'A' : 'P');
        return out;
    }

    function formatNumber(value, format, date1904) {
        if (!format || /^general$/i.test(format.trim())) return general(value);
        const sections = splitSections(format);
        let section = sections[0], abs = false;
        const condition = s => /^\s*\[(?:[<>=]=?|<>)-?\d/.test(s);
        if (sections.some(condition)) {
            const pick = sections.find(s => {
                const m = /^\s*\[([<>=]=?|<>)(-?[\d.]+)\]/.exec(s);
                if (!m) return false;
                const n = Number(m[2]);
                return ({'<': value < n, '<=': value <= n, '>': value > n, '>=': value >= n, '=': value === n, '<>': value !== n})[m[1]];
            });
            section = (pick ?? sections.find(s => !condition(s)) ?? sections[0]).replace(/^\s*\[[^\]]*\]/, '');
        } else if (value < 0 && sections.length > 1) { section = sections[1]; abs = true; }
        else if (value === 0 && sections.length > 2) { section = sections[2]; }
        if (isDateFormat(section)) return value < 0 ? general(value) : dateSection(value, section, date1904);
        const text = numberSection(abs ? Math.abs(value) : value, section);
        return value < 0 && !abs && /\d/.test(text) && Number(fixedCheck(value, section)) !== 0 ? '-' + text : text;
    }
    // Ein auf 0 gerundeter negativer Wert zeigt kein Minuszeichen.
    function fixedCheck(value, section) { return numberSection(Math.abs(value), section).replace(/[^\d]/g, '') || '0'; }

    function formatText(text, format) {
        const sections = format ? splitSections(format) : [];
        const section = sections.length >= 4 ? sections[3] : (sections.length === 1 && sections[0].includes('@') ? sections[0] : null);
        if (!section) return text;
        return tokens(section).map(t => t.lit ?? (t.fmt === '@' ? text : '')).join('');
    }

    // ---------- Arbeitsmappe ----------
    async function readWorkbook(file) {
        if (!file || !/\.xlsx$/i.test(file.name || '')) fail('Bitte eine Excel-Datei im Format .xlsx auswählen.');
        if (!file.size) fail('Die ausgewählte Excel-Datei ist leer.');
        if (file.size > MAX_FILE_BYTES) fail('Die Excel-Datei darf höchstens 5 MB groß sein.');
        const zip = await unzip(await file.arrayBuffer());
        const contentTypes = await zip.text('[Content_Types].xml');
        if (contentTypes === null) fail('Die Datei ist keine gültige .xlsx-Arbeitsmappe.');
        const rootRels = await zip.text('_rels/.rels');
        let workbookPath = 'xl/workbook.xml';
        if (rootRels) {
            const rel = all(xml(rootRels, 'Beziehungen'), 'Relationship').find(r => /officeDocument$/.test(r.getAttribute('Type') || ''));
            if (rel) workbookPath = resolve('', rel.getAttribute('Target') || workbookPath);
        }
        const workbookText = await zip.text(workbookPath);
        if (workbookText === null) fail('Die Datei ist keine gültige .xlsx-Arbeitsmappe.');
        const workbook = xml(workbookText, 'Arbeitsmappe');
        const relsPath = workbookPath.replace(/[^/]+$/, '_rels/$&.rels');
        const relsText = await zip.text(relsPath);
        const rels = new Map();
        const typed = {};
        if (relsText) for (const r of all(xml(relsText, 'Beziehungen'), 'Relationship')) {
            const target = r.getAttribute('TargetMode') === 'External' ? '' : resolve(workbookPath, r.getAttribute('Target') || '');
            rels.set(r.getAttribute('Id'), target);
            const type = (r.getAttribute('Type') || '').split('/').pop();
            if (type === 'sharedStrings' || type === 'styles') typed[type] = target;
        }
        const pr = all(workbook, 'workbookPr')[0];
        const date1904 = !!pr && /^(1|true)$/i.test(pr.getAttribute('date1904') || '');
        const shared = [];
        const sharedText = await zip.text(typed.sharedStrings || resolve(workbookPath, 'sharedStrings.xml'));
        if (sharedText) for (const si of all(xml(sharedText, 'Texte'), 'si')) shared.push(richText(si));
        const styles = [];
        const stylesText = await zip.text(typed.styles || resolve(workbookPath, 'styles.xml'));
        if (stylesText) {
            const doc = xml(stylesText, 'Formate');
            const custom = new Map();
            for (const nf of all(doc, 'numFmt')) custom.set(Number(nf.getAttribute('numFmtId')), nf.getAttribute('formatCode') || '');
            const cellXfs = all(doc, 'cellXfs')[0];
            if (cellXfs) for (const xf of children(cellXfs, 'xf')) {
                const id = Number(xf.getAttribute('numFmtId') || 0);
                styles.push(custom.get(id) ?? BUILTIN[id] ?? 'General');
            }
        }
        const sheets = [];
        for (const sheet of all(workbook, 'sheet')) {
            const state = sheet.getAttribute('state') || 'visible';
            if (state !== 'visible') continue; // ausgeblendete Blätter werden nicht angeboten
            const path = rels.get(relAttr(sheet, 'id'));
            if (!path || !zip.has(path)) continue;
            sheets.push({name: sheet.getAttribute('name') || 'Tabelle', path});
        }
        if (!sheets.length) fail('Die Excel-Datei enthält kein sichtbares Tabellenblatt mit Daten.');
        return {
            sheets: sheets.map(s => s.name),
            async sheetText(index) {
                const sheet = sheets[index];
                if (!sheet) fail('Das Tabellenblatt wurde nicht gefunden.');
                return sheetToText(xml(await zip.text(sheet.path), 'Tabellenblatt'), shared, styles, date1904);
            }
        };
    }

    function columnIndex(ref) {
        const letters = /^\$?([A-Z]+)/i.exec(ref || '');
        if (!letters) return 0;
        let index = 0;
        for (const ch of letters[1].toUpperCase()) index = index * 26 + ch.charCodeAt(0) - 64;
        return index;
    }

    function cellValue(c, shared, styles, date1904) {
        const type = c.getAttribute('t') || 'n';
        const v = child(c, 'v');
        const raw = v ? v.textContent : '';
        const format = styles[Number(c.getAttribute('s') || 0)] ?? 'General';
        if (type === 'inlineStr') { const is = child(c, 'is'); return formatText(is ? richText(is) : '', format); }
        if (type === 's') return formatText(shared[Number(raw)] ?? '', format);
        if (type === 'str') return formatText(raw, format);
        if (type === 'b') return raw === '1' ? 'WAHR' : (raw === '' ? '' : 'FALSCH');
        if (type === 'e') return raw;
        if (type === 'd') return raw;
        if (raw === '') return '';
        const number = Number(raw);
        return Number.isFinite(number) ? formatNumber(number, format, date1904) : raw;
    }

    // Wie das Kopieren aus Excel: Zellen mit Zeilenumbruch, Tabulator oder Anführungszeichen am Anfang in Anführungszeichen.
    const quote = text => /[\t\n\r]/.test(text) || text.startsWith('"') ? '"' + text.replace(/"/g, '""') + '"' : text;

    function sheetToText(doc, shared, styles, date1904) {
        const grid = new Map();
        let minRow = Infinity, maxRow = 0, minCol = Infinity, maxCol = 0, rowCursor = 0;
        const sheetData = all(doc, 'sheetData')[0];
        if (!sheetData) fail('Das Tabellenblatt enthält keine Daten.');
        for (const row of children(sheetData, 'row')) {
            const r = Number(row.getAttribute('r')) || rowCursor + 1;
            rowCursor = r;
            let colCursor = 0;
            for (const c of children(row, 'c')) {
                const col = columnIndex(c.getAttribute('r')) || colCursor + 1;
                colCursor = col;
                const text = String(cellValue(c, shared, styles, date1904)).trim();
                if (text === '') continue;
                if (r > MAX_ROWS || col > MAX_COLUMNS) fail(`Das Tabellenblatt ist für eine Frachtmatrix zu groß (höchstens ${MAX_ROWS} Zeilen und ${MAX_COLUMNS} Spalten).`);
                if (!grid.has(r)) grid.set(r, new Map());
                grid.get(r).set(col, text);
                minRow = Math.min(minRow, r); maxRow = Math.max(maxRow, r);
                minCol = Math.min(minCol, col); maxCol = Math.max(maxCol, col);
            }
        }
        if (!grid.size) return {text: '', rows: 0, columns: 0};
        const lines = [];
        for (let r = minRow; r <= maxRow; r++) {
            const cells = [];
            const row = grid.get(r);
            for (let c = minCol; c <= maxCol; c++) cells.push(quote(row?.get(c) ?? ''));
            lines.push(cells.join('\t'));
        }
        const text = lines.join('\n');
        if (new TextEncoder().encode(text).length > MAX_TEXT_BYTES) fail('Der Inhalt des Tabellenblatts ist größer als 1 MB. Bitte nur den Bereich der Frachtmatrix in Excel kopieren und einfügen.');
        return {text, rows: grid.size, columns: maxCol - minCol + 1};
    }

    window.WcFreightXlsx = Object.freeze({read: readWorkbook, formatNumber, XlsxError, MAX_FILE_BYTES});
})();
