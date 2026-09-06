(() => {
    'use strict';
    const root = document.querySelector('[data-trailer-tool]');
    if (!root) return;
    const form = root.querySelector('[data-loading-form]');
    const list = root.querySelector('[data-items]');
    const stale = () => root.classList.add('is-stale');
    const stackSelect = root.querySelector('[data-stack-select]');
    const showStack = value => {
        if (!stackSelect) return;
        stackSelect.value = value;
        root.querySelectorAll('[data-stack-panel]').forEach(panel => { panel.hidden = panel.dataset.stackPanel !== value; });
        root.querySelectorAll('[data-stack-pick]').forEach(place => {
            const selected = place.dataset.stackPick === value;
            place.classList.toggle('is-selected', selected);
            place.setAttribute('aria-pressed', String(selected));
        });
    };
    if (stackSelect) {
        stackSelect.addEventListener('change', () => showStack(stackSelect.value));
        root.querySelectorAll('[data-stack-pick]').forEach(place => {
            const select = () => showStack(place.dataset.stackPick);
            place.addEventListener('click', select);
            place.addEventListener('keydown', event => {
                if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); select(); }
            });
        });
        showStack(stackSelect.value);
    }
    const layerSelect = root.querySelector('[data-plan-layer-select]');
    if (layerSelect) {
        layerSelect.addEventListener('change', () => {
            root.querySelectorAll('[data-plan-layer]').forEach(group => {
                group.style.display = group.dataset.planLayer === layerSelect.value ? '' : 'none';
            });
        });
    }
    const renumber = () => {
        const rows = list.querySelectorAll('[data-item]');
        rows.forEach((row, index) => {
            row.querySelector('[data-item-title]').textContent = `Position ${index + 1}`;
            row.querySelector('[data-cg-title]').textContent = `Schwerpunkt von Position ${index + 1} (optional)`;
            row.querySelector('[data-remove-item]').disabled = rows.length === 1;
            row.querySelectorAll('[name]').forEach(input => { input.name = input.name.replace(/^items\[\d+\]/, `items[${index}]`); });
        });
        root.querySelector('[data-add-item]').disabled = rows.length >= 20;
    };
    root.querySelector('[data-add-item]').addEventListener('click', () => {
        if (list.querySelectorAll('[data-item]').length >= 20) return;
        list.append(root.querySelector('[data-item-template]').content.cloneNode(true));
        renumber(); stale();
        list.lastElementChild.querySelector('[data-field="name"]').focus();
    });
    list.addEventListener('click', event => {
        const button = event.target.closest('[data-remove-item]');
        if (!button || list.querySelectorAll('[data-item]').length <= 1) return;
        button.closest('[data-item]').remove(); renumber(); stale();
    });
    list.addEventListener('change', event => {
        if (!event.target.matches('[data-equipment-select]')) return;
        const option = event.target.selectedOptions[0];
        if (!option.value) return;
        const row = event.target.closest('[data-item]');
        for (const [key, data] of [['name','name'],['length_cm','length'],['width_cm','width']]) {
            row.querySelector(`[data-field="${key}"]`).value = option.dataset[data];
        }
    });
    const selector = root.querySelector('[data-vehicle-select]');
    selector.addEventListener('change', () => {
        const option = selector.selectedOptions[0];
        if (!option.dataset.vehicle) return;
        const vehicle = JSON.parse(option.dataset.vehicle);
        root.querySelectorAll('[data-vehicle-field]').forEach(input => { input.value = vehicle[input.dataset.vehicleField] ?? (input.dataset.vehicleField === 'body_code' ? 'unknown' : ''); });
        root.querySelector('[data-vehicle-note]').textContent = vehicle.notes || 'Gespeicherte Fahrzeugmaße übernommen. Änderungen gelten nur für diese Berechnung.';
    });
    root.querySelectorAll('[data-vehicle-field]').forEach(input => input.addEventListener('input', () => {
        selector.value = '';
        root.querySelector('[data-vehicle-note]').textContent = 'Manuell angepasste Fahrzeugmaße; die Stammdaten bleiben unverändert.';
    }));
    form.addEventListener('input', stale);
    form.addEventListener('change', stale);
    renumber();
})();
