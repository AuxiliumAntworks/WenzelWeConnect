(function () {
    'use strict';
    const form = document.querySelector('[data-result-filters]');
    if (!form || !window.WenzelCompanyPicker) return;
    const root = form.querySelector('[data-result-company]');
    const input = root.querySelector('[type="search"]');
    const value = root.querySelector('[name="customer_id"]');
    input.removeAttribute('name');
    WenzelCompanyPicker.mount({input, value, initial: JSON.parse(root.dataset.initial), label: 'Unternehmen',
        search: async (query, signal) => {
            const params = new URLSearchParams({tenant: form.dataset.tenant, q: query});
            const response = await fetch('/system/tenders/customer-search?' + params, {signal, headers: {Accept: 'application/json'}});
            if (!response.ok) throw new Error('Unternehmenssuche nicht verfügbar.');
            return (await response.json()).items || [];
        }
    });
})();
