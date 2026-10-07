(function () {
    'use strict';
    const form = document.getElementById('leadIntroductionForm');
    if (!form || !window.WenzelCompanyPicker) return;
    const customer = form.querySelector('#introductionCustomerId');
    const contact = form.querySelector('#introductionContactId');
    const contactInput = form.querySelector('#introductionContactSearch');
    async function search(url, signal) {
        const response = await fetch((function(){var field=document.querySelector('[name="_lead_tenant"]');return field?url+(url.indexOf('?')<0?'?':'&')+'tenant='+encodeURIComponent(field.value):url;})(), {signal, headers: {'Accept': 'application/json'}});
        if (!response.ok) throw new Error('Suche nicht verfügbar');
        const data = await response.json();
        if (!data.ok) throw new Error('Suche nicht verfügbar');
        return data.items || [];
    }
    const contactPicker = WenzelCompanyPicker.mount({
        input: contactInput, value: contact, kind: 'contact', minLength: 0,
        search: (q, signal) => customer.value
            ? search('/system/leads/contact-search?customer_id=' + encodeURIComponent(customer.value) + '&q=' + encodeURIComponent(q), signal)
            : Promise.resolve([])
    });
    function resetContact() {
        contact.value = '';
        contactInput.value = '';
        contact.disabled = !customer.value;
        contactPicker.refresh();
    }
    WenzelCompanyPicker.mount({
        input: form.querySelector('#introductionCustomerSearch'), value: customer,
        search: (q, signal) => search('/system/leads/customer-search?q=' + encodeURIComponent(q), signal),
        onSelect: resetContact, onClear: resetContact
    });
    form.addEventListener('submit', event => {
        if (!customer.value) {
            event.preventDefault();
            const input = form.querySelector('#introductionCustomerSearch');
            input.setCustomValidity('Bitte ein Unternehmen aus der Trefferliste auswählen.');
            input.reportValidity();
        }
    });
})();
