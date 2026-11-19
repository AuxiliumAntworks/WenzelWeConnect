/*
 * Nutzerauftrag 12.11.2026: Lademittel in den Frachtkosten nach der Kategorie der gewählten Frachtart anbieten
 * (Stückgut → Kategorie Stückgut, Teil-/Komplettladung → Kategorie Teil-/Komplettladung).
 * Nur Anzeige: Bereits gewählte Lademittel bleiben sichtbar und ausgewählt; Optionen ohne Kategorieangabe bleiben erhalten.
 */
(() => {
    'use strict';
    const categoriesOf = element => String(element.dataset.loadCategories || '').split(' ').filter(Boolean);
    document.querySelectorAll('[data-load-unit-category-for]').forEach(control => {
        const key = control.dataset.loadUnitCategoryFor;
        const source = document.querySelector('[data-freight-type-source="' + key + '"]');
        if (!source) return;
        let map = {};
        try { map = JSON.parse(control.dataset.loadUnitCategoryMap || '{}') || {}; } catch (error) { map = {}; }
        const allowed = element => {
            if (!('loadCategories' in element.dataset)) return true;
            const category = map[source.value];
            return !category || categoriesOf(element).includes(category);
        };
        if (control.tagName === 'SELECT') {
            const pool = [...control.options];
            const apply = () => {
                const value = control.value;
                const keep = pool.filter(option => option.value === '' || option.value === value || allowed(option));
                if (keep.length === control.options.length && keep.every((option, index) => control.options[index] === option)) return;
                control.replaceChildren(...keep);
                control.value = value;
            };
            source.addEventListener('change', apply);
            apply();
            return;
        }
        const apply = () => {
            control.querySelectorAll('[data-load-categories]').forEach(option => {
                const checked = option.querySelector('input[type="checkbox"]')?.checked;
                const hide = !checked && !allowed(option);
                if (hide) option.dataset.categoryHidden = '1'; else delete option.dataset.categoryHidden;
                option.hidden = hide;
            });
            control.dispatchEvent(new Event('wc:load-category-change'));
        };
        source.addEventListener('change', apply);
        // Abgewählte unpassende Lademittel erst nach dem Schließen ausblenden, nicht unter dem Mauszeiger.
        control.addEventListener('toggle', () => { if (!control.open) apply(); });
        apply();
    });
})();
