(() => {
    'use strict';
    const source = document.getElementById('offer-contact-derivations');
    if (!source) return;
    const data = JSON.parse(source.textContent);
    const inputs = [...document.querySelectorAll('[data-offer-contact-role]')];
    const render = (selector, values, empty) => {
        const box = document.querySelector(selector);
        if (!box) return;
        box.replaceChildren();
        [...new Set(values)].forEach(value => {
            const item = document.createElement('div');
            item.className = 'w-offer-derived-item'; item.textContent = value; box.append(item);
        });
        if (!box.children.length) {
            const item = document.createElement('div');
            item.className = 'w-offer-derived-empty'; item.textContent = empty; box.append(item);
        }
    };
    const sync = () => {
        let leads = [], mails = [], pending = false;
        inputs.forEach(input => {
            const select = input.closest('[data-offer-contact-choice]')?.querySelector('[data-offer-department]');
            if (select) { select.disabled = !input.checked; select.required = input.checked; }
            if (!input.checked || !input.hasAttribute('data-offer-dispatcher')) return;
            if (select && !select.value) { pending = true; return; }
            const context = select ? data.departments?.[input.value]?.[select.value] : data.legacy?.[input.value];
            leads.push(...(context?.area_leads || [])); mails.push(...(context?.order_mails || []));
        });
        if (pending) { leads.push('Bitte Abteilung für den Disponenten wählen.'); mails.push('Bitte Abteilung für den Disponenten wählen.'); }
        render('[data-derived-area-leads]', leads, 'Wird aus den gewählten Disponenten und deren Abteilungen ermittelt.');
        render('[data-derived-order-mails]', mails, 'Keine Auftragsmail für die gewählten Abteilungen hinterlegt.');
    };
    inputs.forEach(input => input.addEventListener('change', sync));
    document.querySelectorAll('[data-offer-department]').forEach(select => select.addEventListener('change', sync));
    document.querySelectorAll('[data-offer-contact-search]').forEach(search => search.addEventListener('input', () => {
        const query = search.value.trim().toLocaleLowerCase();
        search.closest('.w-offer-contact-card').querySelectorAll('[data-offer-contact-choice]').forEach(choice => {
            choice.hidden = !!query && !choice.dataset.search.toLocaleLowerCase().includes(query) && !choice.querySelector('[data-offer-contact-role]').checked;
        });
    }));
    sync();
})();
