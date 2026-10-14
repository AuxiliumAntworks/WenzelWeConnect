(() => {
    'use strict';
    const panel = document.querySelector('[data-freight-ai-prices]');
    if (!panel) return;
    const controls = panel.querySelector('[data-freight-ai-price-switch]');
    if (!controls) return;
    const caption = panel.querySelector('[data-freight-ai-price-caption]');
    const formatter = new Intl.NumberFormat('de-AT', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    function render(mode) {
        if (mode !== 'unit' && mode !== 'shipment') return;
        for (const cell of panel.querySelectorAll('[data-freight-ai-price]')) {
            const value = cell.getAttribute(mode === 'shipment' ? 'data-shipment-price' : 'data-unit-price');
            cell.textContent = value === '' ? '—' : `${formatter.format(Number(value))} €`;
        }
        caption.textContent = mode === 'shipment' ? 'Sendungspreise in EUR' : 'Palettenpreise in EUR · je Lademittel';
    }
    controls.addEventListener('change', event => { if (event.target.matches('input[type="radio"]')) render(event.target.value); });
    controls.hidden = false;
})();
