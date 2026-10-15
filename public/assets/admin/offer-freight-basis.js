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
        if (pallet.value) parts.push(option?.dataset.scopeLabel || option?.textContent.trim() || pallet.value);
        scope.value = parts.filter(Boolean).join(' · ');
        const display = panel.querySelector('#matrix_basis_country_scope_display');
        if (display) display.textContent = scope.value;
    };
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
