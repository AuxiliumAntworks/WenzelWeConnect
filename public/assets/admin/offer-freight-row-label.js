(() => {
    'use strict';
    document.querySelectorAll('[data-freight-row-label]').forEach(control => {
        const label = control.querySelector('[data-base-label]');
        const checkbox = control.querySelector('input[type="checkbox"]');
        if (!label || !checkbox) return;
        const update = () => { label.value = (checkbox.checked ? 'ab ' : '') + label.dataset.baseLabel; label.title = label.value; };
        checkbox.addEventListener('change', update);
        update();
    });
})();
