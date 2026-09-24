(() => {
    'use strict';
    const root = document.getElementById('offerTours');
    if (!root) return;
    const tours = root.querySelector('[data-tours]');
    const money = value => (value / 100).toLocaleString('de-AT', {style:'currency',currency:'EUR'});
    async function loadCustomerAddress(button) {
        const stop = button.closest('[data-tour-stop]') || button.closest('[data-tour-side]')?.querySelector('[data-tour-stop]');
        if (!stop) return;
        const status = stop.querySelector('[data-tour-address-status]');
        const choices = stop.querySelector('[data-tour-address-choices]');
        const customerId = document.getElementById('spotOfferCustomerId')?.value;
        choices.replaceChildren();
        choices.hidden = true;
        if (!customerId) { status.textContent = 'Für dieses Angebot ist kein Kunde gesetzt.'; return; }
        button.disabled = true;
        status.textContent = 'Kundenadressen werden geladen …';
        const apply = address => {
            const country = stop.querySelector('[name$="[country]"]');
            const code = address.country || 'AT';
            if (![...country.options].some(option => option.value === code)) {
                status.textContent = 'Das Land dieser Kundenadresse ist hier nicht verfügbar.';
                return;
            }
            const value = [address.name, address.street, [address.zip, address.city].filter(Boolean).join(' ')].filter(Boolean).join('\n');
            if (!value.trim()) { status.textContent = 'Diese Kundenadresse enthält keine Adressangaben.'; return; }
            stop.querySelector('[data-stop-kind]').value = 'address';
            for (const key of ['name','street','zip','city']) stop.querySelector('[name$="['+key+']"]').value = address[key] || '';
            const legacy = stop.querySelector('[name$="[address]"]');
            if (legacy) legacy.value = '';
            country.value = code;
            country.dispatchEvent(new Event('change', {bubbles:true}));
            choices.hidden = true;
            choices.replaceChildren();
            status.textContent = ['Kundenadresse übernommen.', address.address_quality_warning].filter(Boolean).join(' ');
            refresh();
        };
        try {
            const response = await fetch('/system/offers/price-requests/customer-master-address?' + new URLSearchParams({customer_id:customerId}), {credentials:'same-origin',headers:{Accept:'application/json'}});
            const data = await response.json();
            if (!response.ok || !data.ok) throw new Error(data.message || 'Kundenadresse konnte nicht geladen werden.');
            if (!stop.isConnected) return;
            const addresses = (Array.isArray(data.addresses) ? data.addresses : [data.address]).filter(address => address && typeof address === 'object');
            if (!addresses.length) throw new Error('Für diesen Kunden sind keine Adressen hinterlegt.');
            if (addresses.length === 1) { apply(addresses[0]); return; }
            status.textContent = 'Bitte die gewünschte Kundenadresse auswählen.';
            for (const address of addresses) {
                const choice = document.createElement('button');
                choice.type = 'button';
                choice.className = 'uk-button uk-button-default';
                const title = document.createElement('strong');
                title.textContent = [address.label || address.name || 'Kundenadresse', address.type_label].filter(Boolean).join(' · ');
                const detail = document.createElement('span');
                detail.textContent = address.subline || [address.street, address.country, address.zip, address.city].filter(Boolean).join(' ');
                choice.append(title, detail);
                if (address.address_quality_warning) {
                    const warning = document.createElement('span');
                    warning.textContent = address.address_quality_warning;
                    choice.append(warning);
                }
                choice.addEventListener('click', () => apply(address));
                choices.append(choice);
            }
            choices.hidden = false;
        } catch (error) {
            status.textContent = error.message || 'Kundenadresse konnte nicht geladen werden.';
        } finally { button.disabled = false; }
    }
    function refresh() {
        const cards = [...tours.querySelectorAll('[data-tour]')];
        root.querySelector('[data-tours-empty]').hidden = cards.length > 0;
        cards.forEach((card, index) => {
            card.querySelector('[data-tour-title]').textContent = cards.length > 1 ? 'Tour ' + (index+1) : 'Tour';
            card.querySelectorAll('[name]').forEach(field => field.name = field.name.replace(/spot_tours\[[^\]]+\]/, 'spot_tours['+index+']'));
            card.querySelectorAll('[data-tour-side]').forEach(group => {
                const stops = [...group.querySelectorAll('[data-tour-stop]')];
                stops.forEach((stop, stopIndex) => {
                    stop.querySelectorAll('[name]').forEach(field => field.name = field.name.replace(/\[(loading|unloading)\]\[[^\]]+\]/, '['+group.dataset.tourSide+']['+stopIndex+']'));
                    stop.querySelector('[data-remove-stop]').disabled = stops.length === 1;
                    const area = stop.querySelector('[data-stop-kind]').value === 'area';
                    const legacy = stop.querySelector('[data-legacy-address]');
                    const hasLegacy = !!legacy?.querySelector('textarea').value.trim();
                    const structured = ['name','street','zip','city'].some(key => stop.querySelector('[name$="['+key+']"]').value.trim());
                    stop.classList.toggle('is-area', area);
                    for (const [selector, visible] of [['[data-address-field]',!area],['[data-area-field]',area]]) {
                        stop.querySelectorAll(selector).forEach(label => {
                            label.hidden = !visible;
                            const input = label.querySelector('input');
                            input.required = visible && (area || (!input.name.endsWith('[name]') && (!hasLegacy || structured)));
                            input.disabled = !visible;
                        });
                    }
                    if (legacy) {
                        legacy.hidden = area || !hasLegacy;
                        legacy.querySelector('textarea').disabled = area;
                    }
                });
            });
            const value = key => card.querySelector('[name$="['+key+']"]').value;
            const rate = value('rate').replace(',', '.');
            const valid = /^\d{1,7}(?:\.\d{1,2})?$/.test(rate);
            const output = card.querySelector('[data-tour-quote]');
            output.textContent = valid ? 'Tarif: '+money(Math.round(Number(rate)*100))+' '+card.querySelector('[name$="[unit]"]').selectedOptions[0].textContent : 'Bitte einen gültigen Tarif eingeben.';
            if (JSON.stringify(['rate','unit','start_at','end_at'].map(value)) === output.dataset.savedKey && output.dataset.savedSummary) {
                output.textContent += ' · '+output.dataset.savedSummary;
            } else if (value('start_at') || value('end_at')) {
                output.textContent += ' · Der Tourpreis wird beim Speichern aus dem Zeitraum berechnet.';
            }
        });
    }
    root.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button) return;
        if (button.matches('[data-tour-customer-address]')) { loadCustomerAddress(button); return; }
        if (button.matches('[data-add-tour]')) {
            tours.insertAdjacentHTML('beforeend', root.querySelector('[data-tour-template]').innerHTML.replaceAll('__TOUR__', String(tours.children.length)));
        } else if (button.matches('[data-remove-tour]')) {
            button.closest('[data-tour]').remove();
        } else if (button.matches('[data-add-stop]')) {
            const group = button.closest('[data-tour-side]');
            const index = [...tours.children].indexOf(button.closest('[data-tour]'));
            group.querySelector('[data-stops]').insertAdjacentHTML('beforeend', root.querySelector('[data-stop-template]').innerHTML.replaceAll('__TOUR__', String(index)).replaceAll('__SIDE__', group.dataset.tourSide).replaceAll('__STOP__', String(group.querySelectorAll('[data-tour-stop]').length)));
        } else if (button.matches('[data-remove-stop]')) {
            button.closest('[data-tour-stop]').remove();
        }
        refresh();
    });
    root.addEventListener('input', refresh);
    root.addEventListener('change', refresh);
    refresh();
})();
