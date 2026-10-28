(() => {
    'use strict';
    const panel = document.getElementById('customer-matrix-basis');
    if (!panel) return;
    const field = name => panel.querySelector('[name="matrix_basis_' + name + '"]');
    const scope = field('country_scope'), pallet = field('pallet_type_code'), country = field('country_code');
    if (!scope || !pallet || !country) return;
    const format = raw => {
        const value = String(raw).trim().replace(',', '.');
        if (!value || !Number.isFinite(Number(value)) || Number(value) < 0) return '';
        return Number(value).toFixed(2).replace(/\.?0+$/, '').replace('.', ',');
    };
    const picker = panel.querySelector('[data-freight-loading-units]');
    const choices = () => picker ? [...picker.querySelectorAll('input[type="checkbox"]:checked')] : [];
    const updateLabels = () => {
        if (!picker) return;
        const selected = choices();
        const short = selected.map(input => input.dataset.shortLabel).join(', ');
        const selection = picker.querySelector('[data-loading-selection]');
        selection.textContent = short || 'Manuell / unverändert';
        picker.querySelector('summary').title = selected.map(input => input.dataset.scopeLabel).join(', ');
        picker.querySelector('[data-loading-clear]').disabled = !selected.length;
        picker.classList.toggle('has-selection', !!selected.length);
        document.querySelectorAll('[data-original-base-label]').forEach(label => {
            const original = label.dataset.originalBaseLabel;
            const match = original.match(/^(\d+(?:[.,]\d+)?(?:\s*[–-]\s*\d+(?:[.,]\d+)?)?)(?:\s+(.*))?$/iu);
            const canReplace = !['KG','LDM','SHIPMENT','PARCEL_COUNTRIES'].includes(label.dataset.tariffBasis.toUpperCase())
                && match && !/(?:^|\s)(?:kg|t|ldm|cbm|m³)(?:\s|$)/iu.test(match[2] || '') && !/(?:^|[\s·|])WP(?:$|[\s·|])/iu.test(original);
            label.dataset.baseLabel = short && canReplace ? match[1] + ' ' + short : original;
            const control = label.closest('[data-freight-row-label]');
            const from = control.querySelector('[data-quantity-prefix="ab"]');
            const until = control.querySelector('[data-quantity-prefix="bis"]');
            label.value = (until?.checked ? 'bis ' : (from?.checked ? 'ab ' : '')) + label.dataset.baseLabel;
            label.title = label.value;
            label.closest('tr')?.querySelectorAll('.w-matrix-price-cell input').forEach(price => price.setAttribute('aria-label', 'Preis ' + label.value + ' ' + price.closest('td').dataset.tariff));
            if (from) from.setAttribute('aria-label', 'ab Menge: ' + label.dataset.baseLabel);
            if (until) until.setAttribute('aria-label', 'bis Menge: ' + label.dataset.baseLabel);
        });
        const legend = document.querySelector('[data-loading-legend]');
        if (legend) {
            legend.hidden = !selected.length;
            legend.querySelector('[data-loading-legend-text]').textContent = selected.map(input => input.dataset.shortLabel + ' = ' + input.dataset.name).join(', ');
        }
    };
    const update = () => {
        const parts = [(country.selectedOptions[0]?.textContent || '').trim().replace(/\s*\([A-Z]{2}\)\s*$/, '')];
        const dimensions = ['length', 'width', 'height'].map((key, index) => ({
            label: ['Länge', 'Breite', 'Höhe'][index], value: format(field('pallet_' + key + '_cm').value)
        })).filter(item => item.value !== '' && item.value !== '0');
        if (dimensions.length === 3) parts.push(dimensions.map(item => item.value).join(' × ') + ' cm');
        else if (dimensions.length) parts.push(dimensions.map(item => item.label + ' ' + item.value + ' cm').join(' × '));
        const from = format(field('weight_from').value), to = format(field('weight_to').value);
        if (from !== '' && to !== '') parts.push(from + '–' + to + ' kg');
        else if (from !== '') parts.push('ab ' + from + ' kg');
        else if (to !== '') parts.push('bis ' + to + ' kg');
        const option = pallet.selectedOptions[0];
        if (picker) parts.push(choices().map(input => input.dataset.scopeLabel).join(', '));
        else if (pallet.value) parts.push(option?.dataset.scopeLabel || option?.textContent.trim() || pallet.value);
        scope.value = parts.filter(Boolean).join(' · ');
        const display = panel.querySelector('#matrix_basis_country_scope_display');
        if (display) display.textContent = scope.value;
    };
    if (picker) {
        const revision = field('loading_units_revision');
        if (revision) revision.value = revision.dataset.currentRevision;
        picker.addEventListener('change', event => {
            const selected = choices();
            pallet.value = selected[0]?.value || '';
            field('pallet_type_name').value = selected[0]?.dataset.name || '';
            // Adding another unit never replaces the shared offer-owned dimensions.
            if (selected.length === 1 && event.target.checked) {
                ['length', 'width'].forEach(key => {
                    const value = selected[0].dataset[key];
                    if (value && Number(value) > 0) field('pallet_' + key + '_cm').value = value;
                });
            }
            updateLabels(); update();
        });
        picker.querySelector('[data-loading-clear]').addEventListener('click', () => {
            choices().forEach(input => { input.checked = false; });
            picker.dispatchEvent(new Event('change', {bubbles: true}));
        });
        picker.addEventListener('keydown', event => {
            if (event.key === 'Escape') { picker.open = false; picker.querySelector('summary').focus(); }
        });
        document.addEventListener('pointerdown', event => { if (!picker.contains(event.target)) picker.open = false; });
        updateLabels();
    }
    pallet.addEventListener('change', () => {
        const option = pallet.selectedOptions[0];
        field('pallet_type_name').value = pallet.value ? (option?.dataset.name || '') : '';
        ['length', 'width'].forEach(key => {
            const value = option?.dataset[key];
            if (value && Number(value) > 0) field('pallet_' + key + '_cm').value = value;
        });
        update();
    });
    ['country_code', 'pallet_length_cm', 'pallet_width_cm', 'pallet_height_cm', 'weight_from', 'weight_to'].forEach(name => {
        field(name).addEventListener('input', update);
        field(name).addEventListener('change', update);
    });
    scope.form?.addEventListener('submit', update);
    update();
})();
