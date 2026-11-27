(() => {
    const form = document.getElementById('customerEditForm');
    const policy = document.querySelector('[data-customer-uid-policy]');
    if (!form || !policy) return;
    const uid = form.querySelector('[name="uid_number"]');
    const reason = form.querySelector('[name="uid_absence_reason"]');
    const check = document.getElementById('customerVatCheckBtn');
    const type = form.querySelector('[name="customer_type_code"]');
    const groups = [...form.querySelectorAll('[data-register-kind]')];
    const updateUid = () => {
        const customerType = type?.value || '';
        const visible = {company: !['association', 'private_person', 'virtual_holding'].includes(customerType), association: customerType === 'association'};
        groups.forEach(group => {
            const show = visible[group.dataset.registerKind];
            group.hidden = !show;
            group.classList.toggle('uk-hidden', !show);
            const fieldsets = group.matches('fieldset') ? [group] : group.querySelectorAll('fieldset');
            fieldsets.forEach(fieldset => { fieldset.disabled = !show; });
        });
        const absent = reason.value !== '';
        uid.disabled = absent || !visible.company;
        uid.required = visible.company && !absent && policy.dataset.uidRequired === '1';
        uid.setAttribute('aria-required', String(uid.required));
        if (check) check.disabled = absent || !visible.company;
        if (type && form.dataset.customerId === '0') {
            type.setCustomValidity('');
            if (!uid.matches(':disabled') && uid.value.trim() !== '') {
                const company = [...type.options].find(option => option.value === 'company' && !option.disabled);
                if (!company) {
                    type.setCustomValidity('Für eine Neuanlage mit UID muss die Kundenart Unternehmen aktiv sein.');
                } else if (type.value !== 'company') {
                    type.value = 'company';
                    type.dispatchEvent(new Event('change', {bubbles: true}));
                }
            }
        }
    };
    type?.addEventListener('change', updateUid);
    reason.addEventListener('change', updateUid);
    uid.addEventListener('input', updateUid);
    uid.addEventListener('change', updateUid);
    updateUid();
    if (form.dataset.customerId !== '0') return;
    const box = document.getElementById('customerAddressDuplicates');
    if (!box) return;
    if (!box.hidden) {
        let details = box.closest('details');
        while (details) { details.open = true; details = details.parentElement?.closest('details'); }
    }
    const fields = ['name','legal_name','name_addition','street','street_addition','zip','city','country_code'];
    let timer, pending, version = 0;
    const show = data => {
        box.replaceChildren();
        box.hidden = false;
        const panel = document.createElement('div');
        panel.className = data.blocked ? 'uk-alert-danger' : 'uk-alert-primary';
        const title = document.createElement('strong');
        title.textContent = data.blocked ? 'Eindeutige Adressdublette – Neuanlage gesperrt.' : (data.matches.length ? 'Diese Anschrift ist bereits vorhanden. Bitte die Zuordnung prüfen.' : 'Keine passende Adressdublette gefunden.');
        panel.append(title);
        const list = document.createElement('ul');
        list.className = 'uk-list uk-list-divider';
        data.matches.forEach(match => {
            const item = document.createElement('li');
            const name = document.createElement('strong'); name.textContent = match.name;
            const address = document.createElement('div'); address.textContent = match.type + ' · ' + match.address;
            const link = document.createElement('a');
            link.href = '/system/customers/show?id=' + Number(match.customer_id) + (match.address_id ? '#customer-tab-addresses' : '');
            link.target = '_blank'; link.rel = 'noopener'; link.textContent = 'Vorhandenes Unternehmen öffnen ↗';
            item.append(name,address,link); list.append(item);
        });
        panel.append(list); box.append(panel);
    };
    const search = async current => {
        const body = new URLSearchParams();
        fields.forEach(field => body.set(field, form.querySelector(`[name="${field}"]`)?.value || ''));
        if (['street','zip','city','country_code'].some(field => !body.get(field).trim())) return;
        body.set('_csrf', form.querySelector('[name="_csrf"]')?.value || '');
        pending = new AbortController();
        try {
            const response = await fetch('/system/customers/address-duplicates', {method:'POST',body,credentials:'same-origin',cache:'no-store',signal:pending.signal,headers:{Accept:'application/json'}});
            const data = await response.json();
            if (!response.ok || !data.ok) throw new Error('Lookup failed');
            if (current === version) show(data);
        } catch (error) {
            if (error.name !== 'AbortError' && current === version) {
                box.hidden = false;
                box.textContent = 'Die Adresssuche ist derzeit nicht verfügbar. Beim Speichern wird erneut geprüft.';
            }
        }
    };
    const schedule = event => {
        if (event && !fields.includes(event.target.name)) return;
        clearTimeout(timer); pending?.abort(); version++;
        box.hidden = true;
        const current = version;
        timer = setTimeout(() => search(current), (Number(document.documentElement.dataset.liveSearchDelay)||300));
    };
    form.addEventListener('input', schedule);
    form.addEventListener('change', schedule);
})();
