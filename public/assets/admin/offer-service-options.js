(function () {
    var root = document.getElementById(document.currentScript.getAttribute('data-service-root'));
    if (!root || root.dataset.bound === '1') return;
    root.dataset.bound = '1';
    var sorter;
    var catalogSelect = root.querySelector('[data-service-catalog-select]');
    var catalogAdd = root.querySelector('[data-service-catalog-add]');
    var catalogData = root.querySelector('[data-service-catalog-items]');
    var catalogItems = catalogData ? JSON.parse(catalogData.textContent) : [];
    if (catalogSelect) {
        catalogSelect.disabled = catalogItems.length === 0;
        catalogSelect.addEventListener('change', function () {
            catalogAdd.disabled = catalogSelect.value === '';
            catalogSelect.title = catalogSelect.selectedOptions[0].textContent;
        });
    }

    function addRow(item, reference) {
        var template = root.querySelector('template[data-service-template]');
        var index = parseInt(root.dataset.nextIndex || '0', 10);
        root.dataset.nextIndex = String(index + 1);
        var wrapper = document.createElement('div');
        wrapper.innerHTML = template.innerHTML.replaceAll('__INDEX__', String(index));
        var row = wrapper.firstElementChild;
        if (item) {
            row.dataset.serviceReference = reference || item.price_note || '';
            var values = Object.assign({}, item, {
                price_texts: item.price_texts ? JSON.stringify(item.price_texts) : '',
                countries_text: (item.countries || []).join(', '),
                category_codes_text: (item.category_codes || []).join(', '),
                scale_rows: (item.scale_rows || []).map(function (scale) {
                    var parts = ['label', 'runtime', 'price', 'note'].map(function (key) { return scale[key] || ''; });
                    while (parts.length && parts[parts.length - 1] === '') parts.pop();
                    return parts.join(' | ');
                }).join('\n')
            });
            Object.keys(values).forEach(function (key) {
                var field = row.querySelector('[name$="_' + key + '[' + index + ']"]');
                if (field) {
                    if (key === 'linked_service_option_id' && Number(values[key]) > 0
                        && !Array.from(field.options).some(function (option) { return option.value === String(values[key]); })) {
                        var retained = new Option((reference || '').replace(/^zzgl\. /, '') || 'Leistungsbezug #' + values[key], String(values[key]));
                        retained.dataset.serviceReference = reference || '';
                        field.add(retained);
                    }
                    if (key === 'price_texts' && values[key]) {
                        values[key] = JSON.stringify(Object.assign({}, JSON.parse(field.value || '{}'), JSON.parse(values[key])));
                    }
                    field.value = values[key];
                }
            });
        }
        root.insertBefore(row, root.querySelector('[data-service-catalog]') || root.querySelector('[data-service-add]').parentElement);
        // Beschreibender Text: Editor.js mit Variablenauswahl auch für neue Zeilen (Nutzerauftrag 25.11.2026).
        if (window.WenzelEditorJs) window.WenzelEditorJs.init(row);
        renumber();
        return row;
    }

    function updateSummary(row, number) {
        var title = row.querySelector('[data-service-summary-title]');
        if (!title) return;
        function value(field) {
            var input = row.querySelector('[name*="_' + field + '["]');
            return input ? input.value.trim() : '';
        }
        function price(field) {
            // Keep incomplete input visible while typing; saving retains server normalization.
            return value(field).replace('.', ',');
        }
        title.textContent = value('title') || 'Leistung ' + number;
        var mode = value('price_mode');
        var amount = price('price_value');
        var label = 'kein Aufpreis';
        if (mode === 'on_request') {
            label = 'auf Anfrage möglich';
        } else if (amount !== '') {
            if (mode === 'percent_freight') {
                label = amount + ' % der Frachtkosten';
                if (price('minimum_value') !== '') label += ', mind. € ' + price('minimum_value');
            } else if (mode === 'percent_freight_surcharge') {
                label = amount + ' % Aufschlag auf die Frachtkosten';
                if (price('minimum_value') !== '') label += ', mind. € ' + price('minimum_value');
            } else if (mode === 'percent_goods_value') {
                label = amount + ' % vom Warenwert';
                if (price('minimum_value') !== '') label += ', mind. € ' + price('minimum_value');
            } else if (mode === 'percent_collection') {
                label = amount + ' % des einzuhebenden Betrags';
                if (price('minimum_value') !== '') label += ', mind. € ' + price('minimum_value');
            } else if (mode === 'percent') {
                label = amount + ' % je Lieferung';
                if (price('minimum_value') !== '') label += ', mind. € ' + price('minimum_value');
            } else {
                var units = {
                    absolute_collection: 'des einzuhebenden Betrags',
                    per_package: 'je Paket',
                    absolute: 'je Lieferung', per_booking: 'je Buchung',
                    per_aviso: 'je Aviso', per_time_slot_booking: 'je Zeitfensterbuchung',
                    man_15: 'pro Mann und angefangenen 15 Minuten',
                    man_30: 'pro Mann und angefangenen 30 Minuten',
                    man_hour: 'pro Mann und angefangener Stunde'
                };
                label = '€ ' + amount + ' ' + (units[mode] || units.absolute);
            }
        }
        var captured = value('price_texts');
        if (captured) {
            var texts = JSON.parse(captured);
            var template = texts[mode] || texts.absolute;
            if (mode === 'on_request' || amount !== '') {
                label = template.text.replace('{betrag}', amount);
                if (amount !== '' && (['percent_freight', 'percent_freight_surcharge', 'percent', 'percent_collection', 'percent_goods_value'].indexOf(mode) >= 0 || /^custom_percent_[a-f0-9]{24}$/.test(mode)) && price('minimum_value') !== '') {
                    label += ', mind. € ' + price('minimum_value');
                }
            }
        }
        var link = row.querySelector('select[name*="_linked_service_option_id["]');
        var selectedReference = link && link.selectedOptions[0];
        var reference = link ? (Number(link.value) > 0 && selectedReference ? (selectedReference.dataset.serviceReference !== undefined ? selectedReference.dataset.serviceReference : 'zzgl. ' + selectedReference.textContent) : '') : (row.dataset.serviceReference || '');
        if (link) link.title = link.selectedOptions[0] ? link.selectedOptions[0].textContent : '';
        var note = value('price_note');
        if (reference) label += ' ' + reference;
        if (note && note !== reference) label += (reference ? ' · ' : ' ') + note;
        row.querySelector('[data-service-summary-price]').textContent = label;
    }

    function renumber() {
        var rows = root.querySelectorAll('[data-service-row]');
        var sortable = !!root.querySelector('[data-accordion-sort-handle]');
        rows.forEach(function (row, i) {
            // Align every field's array index with the visible order before serialization.
            if (sortable) row.querySelectorAll('[name]').forEach(function (field) {
                field.name = field.name.replace(/\[\d+\]/, '[' + i + ']');
                if (field.id) {
                    var oldId = field.id;
                    field.id = oldId.replace(/-\d+$/, '-' + i);
                    row.querySelectorAll('label[for]').forEach(function (label) {
                        if (label.htmlFor === oldId) label.htmlFor = field.id;
                    });
                }
            });
            var number = row.querySelector('[data-service-number]');
            if (number) number.textContent = String(i + 1);
            var remove = row.querySelector('[data-service-remove]');
            if (remove) remove.style.display = rows.length > 1 || root.dataset.serviceAllowEmpty === '1' ? '' : 'none';
            updateSummary(row, i + 1);
        });
        if (sortable) root.dataset.nextIndex = String(rows.length);
        var empty = root.querySelector('[data-service-empty]');
        if (empty) empty.hidden = rows.length > 0;
        if (sorter) sorter.refresh();
    }

    root.addEventListener('click', function (event) {
        if (event.target.closest('[data-service-catalog-add]')) {
            var item = catalogSelect.value !== '' ? catalogItems[Number(catalogSelect.value)] : null;
            if (!item) return;
            var imported = addRow(item, catalogSelect.selectedOptions[0].dataset.serviceReference);
            catalogSelect.value = '';
            catalogSelect.title = '';
            catalogAdd.disabled = true;
            root.querySelector('[data-service-catalog-status]').textContent = item.title + ' wurde ergänzt. Noch nicht gespeichert.';
            imported.querySelector('summary').focus();
            return;
        }
        var add = event.target.closest('[data-service-add]');
        if (add) {
            addRow();
            return;
        }
        var remove = event.target.closest('[data-service-remove]');
        if (remove) {
            var row = remove.closest('[data-service-row]');
            if (row) {
                if (row.dataset.serviceSourceId) {
                    var removed = document.createElement('input');
                    removed.type = 'hidden';
                    removed.name = 'transit_removed_ids[]';
                    removed.value = row.dataset.serviceSourceId;
                    root.appendChild(removed);
                }
                row.remove(); renumber();
            }
        }
    });
    ['input', 'change'].forEach(function (type) {
        root.addEventListener(type, function (event) {
            var row = event.target.closest('[data-service-row]');
            if (row) updateSummary(row, row.querySelector('[data-service-number]').textContent);
            if (sorter) sorter.refresh();
        });
    });
    root.addEventListener('invalid', function (event) {
        var row = event.target.closest('details[data-service-row]');
        if (row) row.open = true;
    }, true);
    renumber();
    if (root.querySelector('[data-accordion-sort-handle]') && window.WcAccordionSort) {
        sorter = window.WcAccordionSort.bind(root, {itemSelector: '[data-service-row]', onChange: renumber});
    }
})();
