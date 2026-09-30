(() => {
    'use strict';
    function display(row, text) {
        const box = row && row.querySelector('[data-spot-address-hours]');
        if (!box) return;
        box.querySelector('input').value = text;
        box.querySelector('[data-spot-address-hours-text]').textContent = text;
        box.hidden = !text;
    }
    document.addEventListener('spot:address-selected', event => {
        display(event.detail.row, String(event.detail.address.loading_schedule_hint || '').trim());
    });
    function clearOnEdit(event) {
        if (/\[(name|street|country|zip|city)\]$/.test(event.target.name || '')) {
            display(event.target.closest('.js-spot-stop'), '');
        }
    }
    document.addEventListener('input', clearOnEdit);
    document.addEventListener('change', clearOnEdit);
    document.addEventListener('click', event => {
        const remove = event.target.closest('.js-spot-stop-remove');
        if (remove) display(remove.closest('.js-spot-stop'), '');
    }, true);
})();
