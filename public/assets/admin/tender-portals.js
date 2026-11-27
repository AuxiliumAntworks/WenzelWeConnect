(function () {
    'use strict';
    const editor = document.getElementById('portal-editor');
    if (editor) {
        const reminder = editor.querySelector('[data-reminder-enabled]');
        const fields = editor.querySelector('[data-reminder-fields]');
        function syncReminder() {
            fields.hidden = !reminder.checked;
            fields.querySelectorAll('input').forEach(input => { input.disabled = !reminder.checked; input.required = reminder.checked; });
        }
        reminder.addEventListener('change', syncReminder); syncReminder();
        const picker = editor.querySelector('[data-portal-customer]');
        const search = picker.querySelector('#portal-customer-search');
        const customer = picker.querySelector('[name=customer_id]');
        const results = picker.querySelector('[data-customer-results]');
        const selected = picker.querySelector('[data-customer-selected]');
        const clear = picker.querySelector('[data-customer-clear]');
        let request, timer, generation = 0, active = -1;
        const text = value => String(value == null ? '' : value).trim();
  function icon(name) {
    var span = document.createElement('span');
    span.setAttribute('uk-icon', name);
    return span;
  }

  function selectedCard(type, title, meta, onRemove, href) {
    var card = document.createElement('div');
    card.className = 'w-offer-selected-card';

    var cardIcon = document.createElement('span');
    cardIcon.className = 'w-offer-selected-card__icon';
    if (type === 'customer') cardIcon.textContent = WenzelCompanyPicker.initials(title); else cardIcon.appendChild(icon('user'));
    card.appendChild(cardIcon);

    var content = document.createElement('div');
    content.className = 'w-offer-selected-card__content';
    var headline = document.createElement('div');
    headline.className = 'w-offer-selected-card__title';
    headline.textContent = title || (type === 'customer' ? 'Unternehmen' : 'Ansprechpartner');
    content.appendChild(headline);
    var subline = document.createElement('div');
    subline.className = 'w-offer-selected-card__meta';
    subline.textContent = meta || (type === 'customer' ? 'Unternehmen ausgewählt' : 'Ansprechpartner ausgewählt');
    content.appendChild(subline);
    card.appendChild(content);

    var actions = document.createElement('div');
    actions.className = 'w-offer-selected-card__actions';
    if (href) {
      var open = document.createElement('a');
      open.className = 'w-offer-selected-card__action';
      open.href = href;
      open.target = '_blank';
      open.rel = 'noopener';
      open.setAttribute('aria-label', 'Datensatz öffnen');
      open.appendChild(icon('arrow-right'));
      actions.appendChild(open);
    }
    var remove = document.createElement('button');
    remove.type = 'button';
    remove.className = 'w-offer-selected-card__action';
    remove.setAttribute('aria-label', 'Auswahl entfernen');
    remove.appendChild(icon('close'));
    remove.addEventListener('click', onRemove);
    actions.appendChild(remove);
    card.appendChild(actions);
    return card;
  }

  function resultButton(item, type, index, choose) {
    var button = document.createElement('button');
    button.type = 'button';
    button.className = 'w-offer-live-result';
    button.setAttribute('role', 'option');
    button.id = 'portal-' + type + '-result-' + index;
    button.dataset.index = String(index);

    var itemIcon = document.createElement('span');
    itemIcon.className = 'w-offer-live-result__icon';
    if (type === 'customer') itemIcon.textContent = WenzelCompanyPicker.initials(item.name || item.display); else itemIcon.appendChild(icon('user'));
    button.appendChild(itemIcon);

    var main = document.createElement('span');
    main.className = 'w-offer-live-result__main';
    var title = document.createElement('span');
    title.className = 'w-offer-live-result__title';
    title.textContent = text(item.name || item.display);
    main.appendChild(title);
    var meta = document.createElement('span');
    meta.className = 'w-offer-live-result__meta';
    meta.textContent = text(item.subline) || (type === 'customer' ? 'Unternehmen' : text(item.customer_name));
    main.appendChild(meta);
    button.appendChild(main);

    var badges = document.createElement('span');
    badges.className = 'w-offer-live-result__badges';
    if (type === 'customer' && text(item.address_quality_status)) {
      var addressBadge = document.createElement('span');
      addressBadge.className = 'w-offer-live-result__badge w-offer-live-result__badge--warning';
      addressBadge.textContent = 'Adresse pruefen';
      badges.appendChild(addressBadge);
      meta.textContent = text(item.address_quality_warning || item.subline) || 'Adresse pruefen';
    }
    button.appendChild(badges);

    button.addEventListener('mousedown', function (event) { event.preventDefault(); });
    button.addEventListener('click', function () { choose(item); });
    return button;
  }


        function cancel() {
            clearTimeout(timer); generation++;
            if (request) request.abort();
        }
        function close() {
            cancel(); results.replaceChildren(); results.classList.remove('is-open');
            search.setAttribute('aria-expanded', 'false');
            search.removeAttribute('aria-activedescendant'); active = -1;
        }
        function open() {
            results.classList.add('is-open'); search.setAttribute('aria-expanded', 'true');
        }
        function state(message, error = false, loading = false) {
            results.replaceChildren(); active = -1; search.removeAttribute('aria-activedescendant');
            const row = document.createElement('div');
            row.className = 'w-offer-live-state' + (error ? ' w-offer-live-state--error' : '');
            row.setAttribute('role', 'status');
            if (loading) { const spinner = document.createElement('span'); spinner.className = 'w-offer-live-spinner'; row.appendChild(spinner); }
            const label = document.createElement('span'); label.textContent = message; row.appendChild(label);
            results.appendChild(row); open();
        }
        function validity() {
            search.setCustomValidity(Number(customer.value)>0 ? '' : 'Bitte einen Kunden aus den Suchergebnissen auswählen.');
        }
        function renderSelected() {
            selected.replaceChildren(); clear.classList.toggle('is-visible', Number(customer.value)>0);
            if (Number(customer.value)>0) selected.appendChild(selectedCard('customer', search.value, customer.dataset.customerSubline, remove, '/system/customers/show?id='+encodeURIComponent(customer.value)));
            validity();
        }
        function remove() {
            close(); customer.value=''; customer.dataset.customerSubline=''; search.value=''; renderSelected(); search.focus();
        }
        function choose(item) {
            customer.value=String(item.id); customer.dataset.customerSubline=text(item.subline);
            search.value=text(item.name || item.display); renderSelected(); search.focus(); close();
            search.setAttribute('aria-invalid','false');
        }
        function schedule() {
            cancel(); const version=generation, query=search.value.trim();
            timer=setTimeout(async()=>{
                request=new AbortController(); state('Unternehmen werden gesucht …',false,true);
                try {
                    const response=await fetch('/system/tenders/portals/customers?q='+encodeURIComponent(query)+(new URLSearchParams(location.search).has('tenant')?'&tenant='+encodeURIComponent(new URLSearchParams(location.search).get('tenant')):''), {signal:request.signal,credentials:'same-origin',headers:{Accept:'application/json'}});
                    if (!response.ok) throw new Error();
                    const data=await response.json();
                    if (generation!==version) return;
                    if (!Array.isArray(data.items)) throw new Error();
                    results.replaceChildren(); active=-1;
                    if (!data.items.length) { state('Kein passendes Unternehmen gefunden.'); return; }
                    data.items.forEach((item,index)=>results.appendChild(resultButton(item,'customer',index,choose))); open();
                } catch(error) { if (generation===version && error.name!=='AbortError') state('Die Unternehmenssuche konnte nicht geladen werden.',true); }
            },(Number(document.documentElement.dataset.liveSearchDelay)||300));
        }
        renderSelected();
        clear.addEventListener('click',remove);
        search.addEventListener('input',()=>{
            customer.value=''; customer.dataset.customerSubline=''; renderSelected(); close(); schedule();
        });
        search.addEventListener('focus',schedule);
        search.addEventListener('invalid',()=>search.setAttribute('aria-invalid','true'));
        search.addEventListener('keydown',event=>{
            const buttons=Array.from(results.querySelectorAll('button'));
            if (event.key==='Escape') { event.preventDefault(); close(); return; }
            if (event.key==='Enter') {
                if (results.classList.contains('is-open')) event.preventDefault();
                if (active>=0 && buttons[active]) buttons[active].click();
                return;
            }
            if (!buttons.length || !['ArrowDown','ArrowUp'].includes(event.key)) return;
            event.preventDefault(); active=event.key==='ArrowDown' ? (active+1)%buttons.length : (active<=0?buttons.length-1:active-1);
            buttons.forEach((button,index)=>{button.classList.toggle('is-active',index===active);button.setAttribute('aria-selected',String(index===active));});
            search.setAttribute('aria-activedescendant',buttons[active].id);buttons[active].scrollIntoView({block:'nearest'});
        });
        picker.addEventListener('focusout',event=>{if (!picker.contains(event.relatedTarget)) close();});
        document.addEventListener('click',event=>{if (!picker.contains(event.target)) close();});
    }

    document.querySelectorAll('[data-portal-password-form]').forEach(form => {
        const button = form.querySelector('button'), output = form.querySelector('[data-password-output]'); let visible = false, timeout;
        function hide() { output.textContent = ''; visible = false; button.textContent = 'Passwort anzeigen'; clearTimeout(timeout); }
        form.addEventListener('submit', async event => {
            event.preventDefault(); if (visible) { hide(); return; } button.disabled = true; output.textContent = '';
            try {
                const response = await fetch(form.action, {method: 'POST', credentials: 'same-origin', body: new FormData(form), cache: 'no-store'});
                const data = await response.json(); if (!response.ok) throw new Error(data.error || 'Passwort konnte nicht geladen werden.');
                if (document.hidden) return;
                output.textContent = data.password; visible = true; button.textContent = 'Passwort verbergen'; timeout = setTimeout(hide, 30000);
            } catch (error) { output.textContent = error.message || 'Passwort konnte nicht geladen werden.'; }
            finally { button.disabled = false; }
        });
        document.addEventListener('visibilitychange', () => { if (document.hidden) hide(); });
    });
}());
