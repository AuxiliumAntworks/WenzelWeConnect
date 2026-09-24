(function () {
    'use strict';
    function initCard(card) {
        const input = card.querySelector('.js-destination-address-search');
        const value = card.querySelector('.js-destination-address-value');
        const prefix = card.dataset.destinationPrefix;
        if (!input || !value || !prefix || !window.WenzelCompanyPicker) return;
        let applying = false;
        const fields = ['label', 'name', 'street', 'zip', 'city', 'country'];
        const field = name => card.querySelector('[name="' + prefix + '_' + name + '"]');
        const picker = window.WenzelCompanyPicker.mount({
            input, value, kind: 'address', minLength: 0, requireSelection: false,
            search: async (q, signal) => {
                const params = new URLSearchParams({customer_id: card.dataset.offerCustomerId || '0', q});
                const response = await fetch('/system/customer-addresses/search?' + params, {
                    credentials: 'same-origin', headers: {Accept: 'application/json'}, signal
                });
                if (!response.ok) throw new Error('Address search failed');
                const data = await response.json();
                if (data.ok === false) throw new Error('Address search failed');
                return (data.items || []).map(address => ({
                    ...address, address,
                    name: address.name || address.customer_name || 'Adresse',
                    subline: [address.display, address.subline].filter(Boolean).join(' · ')
                }));
            },
            onSelect: item => {
                const address = item.address;
                const values = {...address, label: address.label || address.type_label || '',
                    name: address.name || address.customer_name || '', country: address.country || 'AT'};
                applying = true;
                try {
                    fields.forEach(name => {
                        const el = field(name);
                        if (!el) return;
                        el.value = values[name] || '';
                        el.dispatchEvent(new Event('input', {bubbles: true}));
                        el.dispatchEvent(new Event('change', {bubbles: true}));
                    });
                } finally { applying = false; }
            }
        });
        // Addresses are saved as editable snapshots, without a persistent address ID.
        // Manual changes therefore remove the selection marker, but never erase the fields.
        fields.forEach(name => {
            const el = field(name);
            const clearSelection = () => {
                if (applying || !value.value) return;
                value.value = ''; input.value = ''; picker.refresh();
            };
            el?.addEventListener('input', clearSelection);
            el?.addEventListener('change', clearSelection);
        });
    }
    document.querySelectorAll('.w-destination-address-card').forEach(initCard);
})();
