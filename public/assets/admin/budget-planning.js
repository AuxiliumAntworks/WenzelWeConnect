/* Budgetplanung (Nutzerauftrag 17.11.2026): Live-Summen, Feldprüfung, Abschlussbestätigung, Bearbeiterauswahl. */
(() => {
    'use strict';
    const MONTHS = 12;
    const parseAmount = raw => {
        let value = String(raw ?? '').replace(/[\s  '€]/g, '').replace(/[−–]/g, '-');
        if (value === '') return null;
        if (value.includes(',')) {
            if (!/^-?(\d{1,3}(\.\d{3})+|\d+)(,\d{1,2})?$/.test(value)) return NaN;
            value = value.replace(/\./g, '').replace(',', '.');
        } else if (/^-?\d{1,3}(\.\d{3})+$/.test(value)) {
            value = value.replace(/\./g, '');
        } else if (!/^-?\d+(\.\d{1,2})?$/.test(value)) {
            return NaN;
        }
        const number = Math.round(Number(value) * 100) / 100;
        return Math.abs(number) > 9999999999999.99 ? NaN : number;
    };
    const format = value => {
        const rounded = Math.round(value * 100) / 100;
        const fraction = Math.abs(rounded - Math.round(rounded)) >= 0.005;
        return (Object.is(rounded, -0) ? 0 : rounded).toLocaleString('de-DE', {minimumFractionDigits: fraction ? 2 : 0, maximumFractionDigits: 2});
    };
    const percent = (part, whole) => Math.abs(whole) < 0.005 ? '–' : (Math.round(part / whole * 1000) / 10).toLocaleString('de-DE', {minimumFractionDigits: 1, maximumFractionDigits: 1}) + ' %';

    const setError = (input, message) => {
        let note = input.id ? document.getElementById(input.id + '-err') : null;
        if (!message) {
            input.removeAttribute('aria-invalid');
            if (note) { note.remove(); input.removeAttribute('aria-describedby'); }
            return;
        }
        input.setAttribute('aria-invalid', 'true');
        if (!note) {
            note = document.createElement('span');
            note.className = 'wc-field__error';
            note.id = input.id + '-err';
            // Dateiwähler (Excel-Import, 23.11.2026): Meldung unter dem sichtbaren Bedienelement, in der Hinweiszeile des Felds.
            const notes = input.closest('.wc-field')?.querySelector('[data-budget-field-notes]');
            if (notes) notes.prepend(note); else input.after(note);
            input.setAttribute('aria-describedby', note.id);
        }
        note.textContent = message;
    };
    const focusFirst = fields => {
        const first = fields.find(Boolean);
        if (!first) return;
        first.closest('details')?.setAttribute('open', '');
        (first.closest('.wc-file-picker') || first).scrollIntoView({block: 'center', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth'});
        first.focus({preventScroll: true});
    };

    function initPlan(form) {
        const editable = form.hasAttribute('data-budget-editable');
        const lines = [...form.querySelectorAll('[data-budget-line]')];
        const lineValues = row => {
            const values = new Array(MONTHS + 1).fill(0);
            row.querySelectorAll('[data-budget-month]').forEach(input => {
                const v = parseAmount(input.value);
                if (Number.isFinite(v)) values[Number(input.dataset.budgetMonth)] = v;
            });
            return values;
        };
        // Ergebniszeilen der Aufwendungen (data-budget-negative) werden negativ ausgegeben (Nutzerentscheidung 25.11.2026).
        const writeRow = (row, series) => {
            if (!row) return;
            const sign = row.hasAttribute('data-budget-negative') ? -1 : 1;
            row.querySelectorAll('[data-month]').forEach(cell => {
                const key = cell.dataset.month;
                const value = sign * (key === 'year' ? series.slice(1).reduce((a, b) => a + b, 0) : series[Number(key)]);
                cell.textContent = format(Math.abs(value) < 0.005 ? 0 : value);
            });
        };
        const recalc = () => {
            const regions = {}, costs = new Array(MONTHS + 1).fill(0);
            const revenue = new Array(MONTHS + 1).fill(0);
            lines.forEach(row => {
                const values = lineValues(row);
                const total = row.querySelector('[data-budget-line-total]');
                if (total) total.textContent = format(values.slice(1).reduce((a, b) => a + b, 0));
                const [code] = row.dataset.budgetLine.split(':');
                const add = target => { for (let m = 1; m <= MONTHS; m++) target[m] += values[m]; };
                if (code.startsWith('revenue_')) { regions[code] ??= new Array(MONTHS + 1).fill(0); add(regions[code]); add(revenue); }
                else add(costs);
            });
            Object.entries(regions).forEach(([code, series]) => {
                writeRow(form.querySelector('[data-budget-region="' + code + '"]'), series);
                writeRow(form.querySelector('[data-budget-result] [data-budget-total="region:' + code + '"]'), series);
            });
            writeRow(form.querySelector('[data-budget-costs]'), costs);
            const db1 = revenue.map((v, i) => v - costs[i]);
            const result = form.querySelector('[data-budget-result]');
            if (result) {
                writeRow(result.querySelector('[data-budget-total="revenue"]'), revenue);
                writeRow(result.querySelector('[data-budget-total="cost_total"]'), costs);
                writeRow(result.querySelector('[data-budget-total="db1"]'), db1);
                lines.filter(row => row.classList.contains('is-cost')).forEach(row => {
                    writeRow(result.querySelector('[data-budget-total="cost:' + row.dataset.budgetLine.split(':')[0] + '"]'), lineValues(row));
                });
                result.querySelectorAll('[data-budget-total="margin"] [data-month]').forEach(cell => {
                    const key = cell.dataset.month;
                    const sum = series => series.slice(1).reduce((a, b) => a + b, 0);
                    cell.textContent = key === 'year' ? percent(sum(db1), sum(revenue)) : percent(db1[Number(key)], revenue[Number(key)]);
                });
            }
        };
        // Gleiches Spaltenraster in allen Bereichen (Nutzervorgabe 18.11.2026): Tabellen haben ein festes Layout mit
        // gleich breiten Monats-/Gesamtspalten. Passt ein Betrag nicht, steigt die Mindestbreite für alle Tabellen gemeinsam.
        const desktop = window.matchMedia('(min-width: 1001px)');
        const fitColumns = () => {
            form.style.removeProperty('--wc-budget-col-min');
            form.style.removeProperty('--wc-budget-total-min');
            if (!desktop.matches) return;
            let needed = 0, total = 0;
            form.querySelectorAll('.wc-budget-grid [data-budget-month], .wc-budget-grid td.wc-budget-num').forEach(el => {
                if (el.scrollWidth <= el.clientWidth + 1) return;
                let extra = 2;
                if (el.matches('input')) {
                    const cell = getComputedStyle(el.closest('td'));
                    extra += (el.offsetWidth - el.clientWidth) + parseFloat(cell.paddingLeft) + parseFloat(cell.paddingRight);
                }
                if (el.closest('td').classList.contains('wc-budget-year')) total = Math.max(total, el.scrollWidth + extra);
                else needed = Math.max(needed, el.scrollWidth + extra);
            });
            if (needed) form.style.setProperty('--wc-budget-col-min', needed + 'px');
            if (total) form.style.setProperty('--wc-budget-total-min', total + 'px');
        };
        let fitFrame = 0;
        const scheduleFit = () => { cancelAnimationFrame(fitFrame); fitFrame = requestAnimationFrame(fitColumns); };
        form.querySelectorAll('details').forEach(details => details.addEventListener('toggle', scheduleFit));
        desktop.addEventListener?.('change', scheduleFit);
        window.addEventListener('resize', scheduleFit);
        fitColumns();
        if (!editable) return;
        const validate = input => {
            const v = parseAmount(input.value);
            setError(input, Number.isNaN(v) ? 'Bitte einen Betrag wie 1.234,56 eingeben.' : '');
            return !Number.isNaN(v);
        };
        form.addEventListener('input', event => {
            const input = event.target.closest('[data-budget-month]');
            if (!input) return;
            if (input.getAttribute('aria-invalid') === 'true') validate(input);
            recalc();
            scheduleFit();
        });
        form.addEventListener('focusout', event => {
            const input = event.target.closest('[data-budget-month]');
            if (input && validate(input)) {
                const v = parseAmount(input.value);
                if (v !== null) input.value = format(v);
                scheduleFit();
            }
        });
        form.addEventListener('submit', event => {
            const action = event.submitter?.value || 'save';
            const invalid = [...form.querySelectorAll('[data-budget-month]')].filter(input => !validate(input));
            if (invalid.length) { event.preventDefault(); focusFirst(invalid); return; }
            if (action !== 'close') return;
            const missing = [];
            lines.filter(row => row.classList.contains('is-cost')).forEach(row => row.querySelectorAll('[data-budget-month]').forEach(input => {
                if (input.value.trim() === '') { setError(input, 'Bitte einen Wert eingeben (0 ist erlaubt).'); missing.push(input); }
            }));
            if (missing.length) { event.preventDefault(); focusFirst(missing); return; }
            if (!window.confirm('Budget final abschließen? Danach sind keine Änderungen mehr möglich.')) event.preventDefault();
        });
        form.addEventListener('input', event => {
            const input = event.target.closest('.is-cost [data-budget-month]');
            if (input && input.value.trim() !== '' && input.getAttribute('aria-invalid') === 'true') validate(input);
        });
        recalc();
    }

    function initRequired(form) {
        form.addEventListener('submit', event => {
            const missing = [...form.querySelectorAll('input[required]')].filter(input => {
                const empty = input.value.trim() === '';
                if (empty) setError(input, 'Bitte ausfüllen.');
                else if (input.getAttribute('aria-invalid') === 'true' && document.getElementById(input.id + '-err')?.textContent === 'Bitte ausfüllen.') setError(input, '');
                return empty;
            });
            if (missing.length) { event.preventDefault(); focusFirst(missing); }
        });
        form.addEventListener('input', event => {
            const input = event.target;
            if (input.required && input.value.trim() !== '' && input.getAttribute('aria-invalid') === 'true') setError(input, '');
        });
    }

    function initUsers(form) {
        const choices = form.querySelector('[data-budget-user-choices]');
        const add = form.querySelector('[data-budget-user-add]');
        if (!choices || !add) return;
        const heading = form.querySelector('[data-budget-user-heading]');
        let next = choices.children.length;
        const enhance = select => window.WenzelCompanyPicker?.enhanceSelect(select, {kind: 'contact'});
        const refresh = () => {
            choices.querySelectorAll('[data-budget-user-remove]').forEach(button => { button.hidden = choices.children.length === 1; });
            const label = choices.firstElementChild?.querySelector('.wc-company-picker__label');
            if (heading && label) { heading.replaceChildren(...label.childNodes); label.remove(); }
        };
        choices.querySelectorAll('select').forEach(enhance);
        add.hidden = false;
        add.addEventListener('click', () => {
            const choice = choices.firstElementChild.cloneNode(true);
            const select = choice.querySelector('select');
            choice.querySelectorAll('.wc-company-picker').forEach(picker => picker.remove());
            choice.querySelectorAll('.wc-company-picker__label').forEach(label => label.remove());
            select.value = ''; select.hidden = false; select.tabIndex = 0; delete select.dataset.companyPickerReady;
            [...select.options].forEach(option => { if (option.value !== '' && !option.dataset.email && option.textContent.includes('nicht mehr zuordenbar')) option.remove(); });
            select.id = 'budgetUser' + (next++);
            const label = choice.querySelector('label'); if (label) label.htmlFor = select.id;
            choices.appendChild(choice);
            const picker = enhance(select);
            refresh();
            (picker?.root?.querySelector('input') || select).focus();
        });
        choices.addEventListener('click', event => {
            const button = event.target.closest('[data-budget-user-remove]');
            if (!button || choices.children.length === 1) return;
            button.closest('.wc-budget-user-choice').remove();
            refresh();
        });
        refresh();
    }

    // Summen-Abteilungen (Nutzerauftrag 18.11.2026): Summe → keine Zuordnung zu einer Summe, Kostenstelle optional.
    function initKind(select) {
        const form = select.form;
        const parent = form.querySelector('[data-budget-parent]');
        const costCenter = form.querySelector('[data-budget-cost-center]');
        const help = form.querySelector('[data-budget-cost-center-help]');
        const sync = () => {
            const sum = select.value === 'sum';
            if (parent) { parent.disabled = sum; if (sum) parent.value = '0'; }
            if (costCenter) {
                costCenter.required = !sum;
                if (sum && document.getElementById(costCenter.id + '-err')?.textContent === 'Bitte ausfüllen.') setError(costCenter, '');
            }
            if (help) help.textContent = sum ? 'Bei Summen-Abteilungen optional.' : '';
        };
        select.addEventListener('change', sync);
    }

    const init = () => {
        document.querySelectorAll('[data-budget-kind]').forEach(initKind);
        document.querySelectorAll('[data-budget-form]').forEach(initPlan);
        document.querySelectorAll('[data-budget-validate]').forEach(initRequired);
        document.querySelectorAll('[data-budget-department-form]').forEach(initUsers);
        document.querySelectorAll('[data-budget-year-form] select').forEach(select => select.addEventListener('change', () => select.form.requestSubmit()));
        // Excel-Import (Nutzerauftrag 23.11.2026): serverseitiger Dateifehler → zum Dateiwähler springen.
        document.querySelectorAll('[data-budget-import]').forEach(form => {
            const invalid = form.querySelector('[aria-invalid="true"]');
            if (invalid) focusFirst([invalid]);
            form.addEventListener('change', event => {
                const input = event.target;
                if (input.type === 'file' && input.files?.length && input.getAttribute('aria-invalid') === 'true') setError(input, '');
            });
        });
        document.querySelectorAll('[data-budget-reopen]').forEach(form => form.addEventListener('submit', event => {
            if (!window.confirm('Budget wieder öffnen? Die zugeordneten Bearbeiter werden per Mail verständigt.')) event.preventDefault();
        }));
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
