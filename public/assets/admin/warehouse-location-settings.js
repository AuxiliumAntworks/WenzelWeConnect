(() => {
  const form = document.querySelector('[data-warehouse-settings-form]');
  if (!form) return;
  const sections = [...form.querySelectorAll('[data-location-section]')];
  // An already delivered old form may load the new asset during a rolling upload.
  (sections.length ? sections : [form]).forEach(section => {
  const external=section.dataset.locationSection==='external';
  const list = section.querySelector('[data-location-list]');
  const error = section.querySelector('[data-location-error]');
  const payload = section.querySelector('[data-locations-payload]');
  const template = document.querySelector(`template[data-location-template="${section.dataset.locationSection || 'internal'}"]`) || document.querySelector('template[data-location-template]');
  let nextId = list.querySelectorAll('[data-location-card]').length;
  const showError = (message, target) => {
    error.textContent = message;
    error.hidden = false;
    if (target) {
      const card = target.closest('[data-location-card]');
      if (card) card.open = true;
      target.focus();
    } else error.scrollIntoView({block: 'center'});
  };
  const clearError = () => { error.hidden = true; error.textContent = ''; };
  const addWindow = day => {
    const row = document.createElement('div');
    row.className = 'uk-grid-small uk-flex-bottom';
    row.setAttribute('uk-grid', '');
    row.dataset.timeWindow = '';
    row.innerHTML = '<div class="uk-width-expand"><label class="wc-field">Von <input type="time" class="uk-input" data-time-from required></label></div><div class="uk-width-expand uk-margin-small-left"><label class="wc-field">Bis <input type="time" class="uk-input" data-time-to required></label></div><div class="uk-width-1-1 uk-width-auto@s uk-flex uk-flex-right"><button type="button" class="wc-button wc-button--secondary wc-button--icon" data-remove-window aria-label="Zeitfenster entfernen" title="Zeitfenster entfernen"><span uk-icon="trash" aria-hidden="true"></span></button></div>';
    day.querySelector('[data-window-list]').append(row);
    if (window.UIkit && UIkit.update) UIkit.update(row);
    return row;
  };
  const updateDay = day => {
    const open = day.querySelector('[data-day-status]').value === 'open';
    day.querySelector('[data-day-windows]').hidden = !open;
    (day.querySelector('[data-add-window-control]') || day.querySelector('[data-add-window]')).hidden = !open;
    if (open && !day.querySelector('[data-time-window]')) addWindow(day);
    day.querySelectorAll('input[type="time"]').forEach(input => { input.disabled = !open; });
  };
  const updateTitle = card => {
    const name = card.querySelector('[data-location-field="name"]').value.trim();
    card.querySelector('[data-location-title]').textContent = name || 'Neuer Lagerstandort';
    const defined = [...card.querySelectorAll('[data-day-status]')].filter(input => input.value !== 'unknown').length;
    card.querySelector('[data-location-summary]').textContent = defined ? `${defined} von 5 Werktagen festgelegt` : 'Anlieferzeiten noch nicht festgelegt';
  };
  const initCard = card => {
    card.querySelectorAll('[data-delivery-day]').forEach(updateDay);
    updateTitle(card);
  };
  list.querySelectorAll('[data-location-card]').forEach(initCard);
  section.addEventListener('click', event => {
    const add = event.target.closest('[data-add-location]');
    if (add) {
      if (list.querySelectorAll('[data-location-card]').length >= 250) return showError('Höchstens 250 Lagerstandorte sind zulässig.');
      const fragment = template.content.cloneNode(true);
      fragment.querySelectorAll('[id],[for],[name]').forEach(node => {
        for (const attr of ['id','for','name']) if (node.hasAttribute(attr)) node.setAttribute(attr, node.getAttribute(attr).replaceAll('__INDEX__', String(nextId)));
      });
      const card = fragment.querySelector('[data-location-card]');
      card.open = true;
      list.append(fragment);
      nextId++;
      initCard(card);
      clearError();
      card.querySelector('[data-location-field="name"]').focus();
      return;
    }
    const removeLocation = event.target.closest('[data-remove-location]');
    if (removeLocation) { removeLocation.closest('[data-location-card]').remove(); clearError(); return; }
    const addTime = event.target.closest('[data-add-window]');
    if (addTime) {
      const day = addTime.closest('[data-delivery-day]');
      if (day.querySelectorAll('[data-time-window]').length >= 12) return showError('Höchstens zwölf Zeitfenster je Tag sind zulässig.', addTime);
      addWindow(day).querySelector('[data-time-from]').focus(); clearError(); return;
    }
    const removeTime = event.target.closest('[data-remove-window]');
    if (removeTime) { const day = removeTime.closest('[data-delivery-day]'); removeTime.closest('[data-time-window]').remove(); updateDay(day); clearError(); }
  });
  section.addEventListener('change', event => {
    const day = event.target.closest('[data-delivery-day]');
    if (day && event.target.matches('[data-day-status]')) { updateDay(day); updateTitle(day.closest('[data-location-card]')); clearError(); }
  });
  section.addEventListener('input', event => { const card = event.target.closest('[data-location-card]'); if (card) { updateTitle(card); clearError(); } });
  form.addEventListener('submit', event => {
    clearError();
    const rows = [], seen = new Set();
    for (const card of list.querySelectorAll('[data-location-card]')) {
      const field = key => card.querySelector(`[data-location-field="${key}"]`);
      const name = field('name').value.trim(), email = external ? '' : field('order_email').value.trim();
      if (!name) { event.preventDefault(); showError('Der Standortname fehlt.', field('name')); return; }
      if (!external && !field('order_email').validity.valid) { event.preventDefault(); showError('Ungültige Auftragsmail beim Lagerstandort '+name+'.', field('order_email')); return; }
      const key = name.toLocaleLowerCase('de');
      if (seen.has(key)) { event.preventDefault(); showError('Der Lagerstandort „'+name+'“ ist doppelt vorhanden.', field('name')); return; }
      seen.add(key);
      const hours = {};
      for (const day of card.querySelectorAll('[data-delivery-day]')) {
        const status = day.querySelector('[data-day-status]').value;
        const windows = [...day.querySelectorAll('[data-time-window]')].map(row => ({from:row.querySelector('[data-time-from]').value,to:row.querySelector('[data-time-to]').value}));
        if (status === 'unknown') hours[day.dataset.deliveryDay] = null;
        else if (status === 'closed') hours[day.dataset.deliveryDay] = [];
        else {
          if (!windows.length || windows.some(window => !window.from || !window.to || window.from >= window.to)) {
            event.preventDefault(); showError('Bitte gültige Anlieferzeiten für '+day.querySelector('label').textContent+' eingeben.', day.querySelector('[data-time-from]')); return;
          }
          windows.sort((a,b) => a.from.localeCompare(b.from));
          if (windows.some((window,index) => index && windows[index-1].to > window.from)) {
            event.preventDefault(); showError('Die Zeitfenster dürfen sich nicht überschneiden.', day.querySelector('[data-time-from]')); return;
          }
          hours[day.dataset.deliveryDay] = windows;
        }
      }
      const address = {};
      for (const key of ['street', 'postal_code', 'city', 'country_code']) if (field(key)) address[key] = field(key).value.trim();
      rows.push(external ? {name,address:field('address').value.trim(),delivery_hours:hours} : {name,...address,order_email:email,order_email_name:field('order_email_name').value.trim(),delivery_hours:hours});
    }
    payload.value = JSON.stringify(rows);
  });
  });
  form.querySelector('[data-save-settings]').disabled = false;
})();
