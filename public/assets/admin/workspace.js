(() => {
  'use strict';
  if (window.frameElement?.hasAttribute('data-wc-offer-frame')) return;
  const root = document.getElementById('wc-workspace');
  if (!root) return;
  const panel = root.querySelector('.wc-workspace-pins');
  const pinList = root.querySelector('[data-workspace-pin-list]');
  const message = root.querySelector('[data-workspace-message]');
  const dialog = root.querySelector('dialog');
  const input = root.querySelector('input[type="search"]');
  const results = root.querySelector('[data-search-results]');
  const searchStatus = root.querySelector('[data-search-status]');
  const searchTypes = Array.from(root.querySelectorAll('[data-search-type]'));
  let selectedSearchType = 'all';
  const today = document.querySelector('[data-workspace-today]');
  const mime = 'application/x-weconnect-entity';
  let pins = [], revision = '', saving = false, dragItem = null, generation = 0, abortSearch, timer;
  const key = item => `${item.type}:${item.id}`;
  const references = () => pins.map(({ type, id }) => ({ type, id }));
  const element = (tag, text, cls) => { const node = document.createElement(tag); if (text !== undefined) node.textContent = text; if (cls) node.className = cls; return node; };
  function button(label, action) { const node = element('button', label); node.type = 'button'; node.className = 'wc-button wc-button--ghost'; node.addEventListener('click', event => { event.preventDefault(); event.stopPropagation(); action(); }); return node; }
  function pinButton(item, label = 'Anheften') {
    const pin = button('', () => add(item));
    pin.className = 'wc-pin-action wc-helper-icon';
    pin.title = label;
    pin.setAttribute('aria-label', item.title ? `${item.title} anheften` : label);
    const icon = element('span');
    icon.setAttribute('uk-icon', 'icon: plus; ratio: .7');
    icon.setAttribute('aria-hidden', 'true');
    pin.append(icon);
    return pin;
  }
  const pageHeader = document.querySelector('main > .wc-page-header, main > header');
  const offerPane = document.querySelector('[data-offer-pane]');
  const toggles = Array.from(document.querySelectorAll('[data-nav-workspace]'));
  let docked = false, manualOpen = false, manuallyClosed = false;
  function renderOpen() {
    const open = manualOpen || (docked && !manuallyClosed);
    panel.hidden = !open;
    document.body.classList.toggle('wc-workspace-open', open);
    toggles.forEach(toggle => toggle.setAttribute('aria-expanded', String(open)));
  }
  function syncDock() {
    const rootStyle = getComputedStyle(document.documentElement);
    const gap = parseFloat(rootStyle.getPropertyValue('--wc-page-gutter')) || 0;
    const deskWidth = parseFloat(rootStyle.getPropertyValue('--wc-desk-width')) || 292;
    const main = document.querySelector('main.w-container');
    const split = offerPane && !offerPane.hidden && offerPane.dataset.layout === 'split';
    const mainBox = main?.getBoundingClientRect();
    const right = split ? offerPane.getBoundingClientRect().right
      : mainBox ? mainBox.right - (parseFloat(getComputedStyle(main).paddingRight) || 0) : 0;
    const fits = !!mainBox && (!offerPane || offerPane.hidden || split)
      && document.documentElement.clientWidth >= right + gap + deskWidth + gap;
    docked = fits;
    panel.classList.toggle('wc-workspace-pins--docked', docked);
    if (docked) {
      panel.style.setProperty('--wc-workspace-left', `${right + gap}px`);
      if (split) panel.style.setProperty('--wc-workspace-top', `${offerPane.getBoundingClientRect().top}px`);
    }
    renderOpen();
  }
  function alignWorkspace() {
    const main = document.querySelector('main.w-container');
    if (main) {
      const box = main.getBoundingClientRect();
      const style = getComputedStyle(main);
      const left = parseFloat(style.paddingLeft) || 0;
      const right = parseFloat(style.paddingRight) || 0;
      dialog.style.setProperty('--wc-search-left', `${box.left + left}px`);
      dialog.style.setProperty('--wc-search-width', `${box.width - left - right}px`);
    }
    if (!pageHeader) { syncDock(); return; }
    const navBottom = document.querySelector('.w-top')?.getBoundingClientRect().bottom || 0;
    const gap = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--wc-page-gutter')) || 0;
    const top = Math.max(gap, navBottom + gap, pageHeader.getBoundingClientRect().top);
    panel.style.setProperty('--wc-workspace-top', `${Math.min(top, Math.max(gap, innerHeight - 160))}px`);
    syncDock();
  }
  if (pageHeader) {
    const observer = new ResizeObserver(alignWorkspace);
    observer.observe(pageHeader);
    observer.observe(pageHeader.parentElement);
    const nav = document.querySelector('.w-top');
    if (nav) observer.observe(nav);
  }
  window.addEventListener('resize', alignWorkspace);
  window.addEventListener('scroll', alignWorkspace, {passive:true});
  function setOpen(open) {
    manualOpen = open;
    manuallyClosed = !open;
    renderOpen();
    alignWorkspace();
  }
  if (offerPane) {
    new MutationObserver(alignWorkspace).observe(offerPane, {attributes:true, attributeFilter:['hidden','style','data-layout']});
    new ResizeObserver(alignWorkspace).observe(offerPane);
  }
  toggles.forEach(toggle => {
    toggle.disabled = false;
    toggle.addEventListener('click', event => {
      event.stopPropagation();
      setOpen(panel.hidden);
    });
  });
  alignWorkspace();
  root.querySelector('[data-workspace-close]').addEventListener('click', () => { setOpen(false); });
  document.addEventListener('click', event => {
    if (!docked && !panel.hidden && !panel.contains(event.target)) setOpen(false);
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !panel.hidden && !dialog.open) { setOpen(false); }
  });
  async function request(action, options = {}, query = {}) {
    const url = new URL(`/system/workspace/${action}`, location.origin);
    url.searchParams.set('workspace', root.dataset.workspace);
    if (Number(root.dataset.tenant)) url.searchParams.set('tenant', root.dataset.tenant);
    Object.entries(query).forEach(([name, value]) => url.searchParams.set(name, value));
    const response = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' }, ...options });
    let data;
    try { data = await response.json(); } catch { throw new Error('Sitzung abgelaufen oder Antwort nicht verfügbar. Bitte die Seite neu laden.'); }
    if (!response.ok || !data.ok) { const error = new Error(data.error || 'Die Anfrage ist fehlgeschlagen.'); error.status = response.status; throw error; }
    return data;
  }
  function draggable(node, item) {
    node.draggable = true;
    node.addEventListener('dragstart', event => {
      if (event.target.closest('input,textarea,select')) { event.preventDefault(); return; }
      if (dialog.open) dialog.close();
      dragItem = { type: item.type, id: item.id };
      event.dataTransfer.setData(mime, JSON.stringify(dragItem));
      event.dataTransfer.effectAllowed = 'copyMove';
      setOpen(true);
      panel.classList.add('is-dragging');
    });
    node.addEventListener('dragend', () => { dragItem = null; panel.classList.remove('is-dragging'); });
  }
  function itemCard(item, pinned = false) {
    const card = element('div', undefined, 'wc-workspace-item');
    card.dataset.entityKey = key(item);
    card.dataset.entityType = item.type;
    if (pinned) card.classList.add('wc-workspace-item--pinned');
    const link = element('a'); link.href = item.url;
    const badge = element('span', item.label, 'wc-badge wc-badge--neutral');
    if (pinned) {
      const icon = element('span');
      const icons = { lead: 'receiver', contact: 'user', customer: 'home', offer: 'file-text', tender: 'list', service_group: 'grid' };
      icon.setAttribute('uk-icon', `icon: ${icons[item.type] || 'bookmark'}; ratio: .7`);
      icon.setAttribute('aria-hidden', 'true');
      badge.prepend(icon);
    }
    link.append(badge, element('strong', item.title), element('small', item.meta));
    card.append(link);
    if (pinned && item.type === 'service_group') { const insert = insertButton(item); if (insert) card.append(insert); }
    const actions = element('div', undefined, 'wc-workspace-item-actions');
    if (pinned) {
      const index = pins.findIndex(pin => key(pin) === key(item));
      const up = button('↑', () => move(item, -1)); up.setAttribute('aria-label', `${item.title} nach oben`); up.disabled = index === 0;
      const down = button('↓', () => move(item, 1)); down.setAttribute('aria-label', `${item.title} nach unten`); down.disabled = index === pins.length - 1;
      const remove = button('', () => save(references().filter(pin => key(pin) !== key(item))));
      remove.className = 'wc-quiet-icon-action';
      remove.setAttribute('aria-label', 'Entfernen');
      remove.title = 'Vom Schreibtisch entfernen';
      const removeIcon = element('span');
      removeIcon.setAttribute('uk-icon', 'icon: close; ratio: .6');
      removeIcon.setAttribute('aria-hidden', 'true');
      remove.append(removeIcon);
      actions.append(up, down, remove);
    } else {
      card.classList.add('wc-workspace-item--result');
      actions.append(pinButton(item));
    }
    card.append(actions); draggable(card, item); return card;
  }
  function renderPins() {
    pinList.replaceChildren();
    if (!pins.length) pinList.append(element('p', 'Noch nichts angeheftet. Leads, Kontakte, Angebote und Ausschreibungen bleiben hier griffbereit.', 'wc-workspace-hint'));
    pins.forEach(item => pinList.append(itemCard(item, true)));
  }
  async function loadPins() {
    if (saving) return;
    message.textContent = 'Seitenleiste wird geladen …';
    try { const data = await request('pins'); pins = data.items; revision = data.revision; renderPins(); message.textContent = ''; }
    catch (error) { revision = ''; message.textContent = error.message; }
  }
  async function save(items) {
    if (saving) return;
    if (!revision) await loadPins();
    if (!revision) return;
    saving = true; panel.setAttribute('aria-busy', 'true'); message.textContent = 'Wird gespeichert …';
    try {
      const body = new URLSearchParams({ _csrf: root.dataset.csrf, items: JSON.stringify(items), revision });
      const data = await request('pins', { method: 'POST', body });
      pins = data.items; revision = data.revision; renderPins(); message.textContent = 'Gespeichert.';
    } catch (error) {
      if (error.status === 409) { saving = false; await loadPins(); }
      message.textContent = error.message;
    } finally { saving = false; panel.removeAttribute('aria-busy'); }
  }
  async function add(item, beforeKey = null) {
    setOpen(true);
    if (!revision) await loadPins();
    if (!revision || saving) return;
    const items = references().filter(value => key(value) !== key(item));
    const index = beforeKey ? items.findIndex(value => key(value) === beforeKey) : -1;
    if (items.length >= 50) { message.textContent = 'Maximal 50 Einträge. Bitte zuerst einen Eintrag entfernen.'; return; }
    if (index < 0) items.push({ type: item.type, id: item.id }); else items.splice(index, 0, { type: item.type, id: item.id });
    await save(items);
  }
  function move(item, offset) {
    const items = references(); const index = items.findIndex(value => key(value) === key(item));
    if (index < 0 || index + offset < 0 || index + offset >= items.length) return;
    [items[index], items[index + offset]] = [items[index + offset], items[index]]; save(items);
  }
  panel.addEventListener('dragover', event => {
    if (!Array.from(event.dataTransfer.types).includes(mime)) return;
    event.preventDefault(); event.dataTransfer.dropEffect = 'move'; panel.classList.add('is-dragging');
  });
  panel.addEventListener('drop', event => {
    if (!Array.from(event.dataTransfer.types).includes(mime)) return;
    event.preventDefault(); panel.classList.remove('is-dragging');
    try {
      const item = JSON.parse(event.dataTransfer.getData(mime));
      if (!['lead', 'contact', 'offer', 'tender', 'customer'].includes(item.type) || !Number.isSafeInteger(item.id) || item.id <= 0) return;
      const beforeKey = event.target.closest('[data-entity-key]')?.dataset.entityKey;
      if (beforeKey !== key(item)) add(item, beforeKey);
    } catch { message.textContent = 'Dieser Eintrag kann nicht angeheftet werden.'; }
    dragItem = null;
  });
  root.querySelector('[data-workspace-reload]').addEventListener('click', loadPins);
  function openSearch() { if (!dialog.open) dialog.showModal(); alignWorkspace(); input.focus(); }
  document.querySelectorAll('[data-nav-search]').forEach(button => {
    button.disabled = false;
    button.addEventListener('click', openSearch);
  });
  root.querySelector('[data-search-close]').addEventListener('click', () => dialog.close());
  document.addEventListener('keydown', event => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') { event.preventDefault(); openSearch(); }
    if (event.key === 'Escape' && dialog.open) { event.preventDefault(); dialog.close(); }
  });
  dialog.addEventListener('keydown', event => {
    const links = Array.from(results.querySelectorAll('.wc-workspace-item > a'));
    const index = links.indexOf(document.activeElement);
    if (event.key === 'ArrowDown' && links.length) { event.preventDefault(); links[Math.min(index + 1, links.length - 1)].focus(); }
    if (event.key === 'ArrowUp' && links.length) { event.preventDefault(); if (index <= 0) input.focus(); else links[index - 1].focus(); }
    if (event.key === 'Enter' && document.activeElement === input && links.length) { event.preventDefault(); links[0].click(); }
  });
  dialog.addEventListener('close', () => { clearTimeout(timer); abortSearch?.abort(); ++generation; });
  function search() {
    clearTimeout(timer); abortSearch?.abort(); const current = ++generation; results.replaceChildren();
    results.parentElement.scrollTop = 0;
    const q = input.value.trim();
    if (q.length < 2) { searchStatus.textContent = 'Mindestens zwei Zeichen eingeben.'; return; }
    searchStatus.textContent = 'Suche läuft …';
    timer = setTimeout(async () => {
      abortSearch = new AbortController();
      try {
        const data = await request('search', { signal: abortSearch.signal }, { q, type:selectedSearchType });
        if (current !== generation) return;
        searchStatus.textContent = `${data.results.length ? 'Treffer – bis zu sechs je Bereich.' : 'Keine Treffer.'}${data.unavailable.length ? ' Nicht verfügbar: ' + data.unavailable.join(', ') + '.' : ''}`;
        let previous = '';
        data.results.forEach(item => { if (item.type !== previous) { results.append(element('h3', item.label)); previous = item.type; } results.append(itemCard(item)); });
      } catch (error) { if (error.name !== 'AbortError' && current === generation) searchStatus.textContent = error.message; }
    }, (Number(document.documentElement.dataset.liveSearchDelay)||300));
  }
  input.addEventListener('input', search);
  searchTypes.forEach(button => button.addEventListener('click', () => {
    selectedSearchType = button.dataset.searchType;
    searchTypes.forEach(option => option.setAttribute('aria-pressed', String(option === button)));
    search();
  }));
  // Existing list and detail URLs are the integration contract, including live-rendered rows.
  function entityFromUrl(raw) {
    if (!raw) return null;
    try {
      const url = new URL(raw, location.href); if (url.origin !== location.origin) return null;
      const map = { '/system/leads/show': 'lead', '/system/offers/show': 'offer', '/system/offers/price-requests/show': 'price_request', '/system/tenders/show': 'tender', '/system/customer-contact/edit': 'contact', '/system/customers/show': 'customer' };
      const type = map[url.pathname]; const id = Number(url.searchParams.get('id'));
      if (!type || !Number.isSafeInteger(id) || id <= 0) return null;
      return { type, id };
    } catch { return null; }
  }
  // Nutzerauftrag 10.11.2026: Leistungsgruppen anheften und in ein bearbeitbares Angebot einfügen.
  function serviceGroupPins(scope) {
    scope.querySelectorAll('[data-service-group-pin]').forEach(host => {
      if (host.dataset.workspaceDecorated) return;
      const id = Number(host.dataset.serviceGroupPin);
      if (!Number.isSafeInteger(id) || id <= 0) return;
      host.dataset.workspaceDecorated = '1';
      const pin = pinButton({ type: 'service_group', id, title: host.dataset.serviceGroupTitle || 'Leistungsgruppe' }, 'Leistungsgruppe anheften');
      pin.classList.add('wc-workspace-pin-action');
      host.append(pin);
    });
  }
  // Ziel ist das geöffnete Angebot: diese Seite oder das rechts eingebettete Angebot (gleiche Herkunft).
  function insertTarget() {
    const own = document.querySelector('form[data-service-group-form]');
    if (own) return own;
    for (const frame of document.querySelectorAll('iframe[data-wc-offer-frame]')) {
      try { if (!frame.hidden) { const form = frame.contentDocument?.querySelector('form[data-service-group-form]'); if (form) return form; } } catch { /* fremde Herkunft */ }
    }
    return null;
  }
  function insertButton(item) {
    if (!insertTarget()) return null;
    const node = button('In dieses Angebot einfügen', () => {
      const target = insertTarget();
      if (!target) { message.textContent = 'Kein bearbeitbares Angebot geöffnet.'; renderPins(); return; }
      if (!confirm(`Leistungsgruppe „${item.title}“ als neue Gruppe am Ende dieses Angebots einfügen?`)) return;
      const form = target.cloneNode(true);
      form.removeAttribute('data-service-group-form');
      form.querySelector('input[name="action"]').value = 'copy_group';
      const source = target.ownerDocument.createElement('input');
      source.type = 'hidden'; source.name = 'source_group_id'; source.value = String(item.id);
      form.append(source);
      target.ownerDocument.body.append(form);
      node.disabled = true; message.textContent = 'Leistungsgruppe wird eingefügt …';
      form.submit();
    });
    node.className = 'wc-button wc-button--ghost wc-workspace-item-insert';
    node.setAttribute('aria-label', `${item.title} in dieses Angebot einfügen`);
    node.title = 'Als neue Leistungsgruppe am Ende dieses Angebots einfügen';
    return node;
  }
  // Der Detailbereich wird dynamisch erzeugt; Ladeereignisse daher in der Capture-Phase abfangen.
  document.addEventListener('load', event => {
    const frame = event.target;
    if (!(frame instanceof HTMLIFrameElement) || !frame.hasAttribute('data-wc-offer-frame')) return;
    try { if (frame.contentDocument) serviceGroupPins(frame.contentDocument); } catch { /* fremde Herkunft */ }
    renderPins();
  }, true);
  function decorate() {
    serviceGroupPins(document);
    document.querySelectorAll('[data-price-request-pin]').forEach(host => {
      if (host.dataset.workspaceDecorated) return;
      const id = Number(host.dataset.priceRequestPin);
      if (!Number.isSafeInteger(id) || id <= 0) return;
      host.dataset.workspaceDecorated = '1';
      host.append(pinButton({ type: 'price_request', id, title: `Preisanfrage #${id}` }, 'Am Schreibtisch anheften'));
    });
    document.querySelectorAll('main tr, main [data-row-link], main .w-dashboard-list-item, main .w-mobile-entity-card').forEach(row => {
      if (row.dataset.workspaceDecorated || root.contains(row) || row.closest('[data-workspace-today]')) return;
      let item = entityFromUrl(row.dataset.rowLink);
      if (!item) {
        const candidates = Array.from(row.querySelectorAll('a[href]')).map(link => entityFromUrl(link.getAttribute('href'))).filter(Boolean);
        item = candidates.find(value => value.type === 'contact') || candidates.find(value => value.type !== 'customer') || candidates[0];
      }
      if (!item) return;
      row.dataset.workspaceDecorated = '1';
      const target = row.tagName === 'TR' ? row.lastElementChild : row;
      const pin = pinButton(item); pin.classList.add('wc-workspace-pin-action');
      target.classList.add('wc-pin-host');
      target.append(pin); draggable(row, item);
    });
  }
  const current = entityFromUrl(location.href);
  if (current) {
    const pin = pinButton(current, 'Diese Seite anheften');
    let actions = pageHeader?.querySelector('.wc-page-header__actions');
    if (pageHeader && !actions) {
      actions = element('div', undefined, 'wc-page-header__actions');
      pageHeader.append(actions);
    }
    (actions || root).append(pin);
  }
  let scheduled = false;
  new MutationObserver(records => {
    if (scheduled || !records.some(record => Array.from(record.addedNodes).some(node => node.nodeType === 1 && !root.contains(node)))) return;
    scheduled = true; requestAnimationFrame(() => { scheduled = false; decorate(); });
  }).observe(document.querySelector('main') || document.body, { childList: true, subtree: true });
  function todayRow(item) {
    const row = element('li', undefined, 'wc-agenda__row');
    const date = element('div', undefined, 'wc-agenda__when');
    if (item.due_at) {
      // Values are already Vienna wall-clock time; do not reinterpret in the browser timezone.
      const [ymd, hms = ''] = item.due_at.split(' ');
      const [year, month, day] = ymd.split('-');
      const time = element('time', hms.slice(0, 5)); time.dateTime = item.due_at.replace(' ', 'T');
      date.append(time, element('small', item.overdue || ['tender_request', 'tender_approval'].includes(item.type) ? `${day}.${month}.${year}` : 'Heute'));
    } else date.append(element('span', 'Offen'), element('small', item.type === 'tender_request' ? (item.attention === 'review' ? 'Ergebnisübernahme ausstehend' : 'Antwort ausstehend') : 'Freigabe'));
    const content = element('div', undefined, 'wc-agenda__content');
    const title = element('a', item.title, 'wc-agenda__title'); title.href = item.url;
    content.append(title, element('span', item.meta, 'wc-agenda__meta'));
    const type = element('span', item.label, 'wc-badge wc-badge--neutral');
    const actions = element('div', undefined, 'wc-actions wc-agenda__actions');
    if (!['tender_request', 'tender_approval'].includes(item.type)) { row.classList.add('wc-agenda__row--pinnable'); actions.append(pinButton(item)); draggable(row, item); }
    row.append(date, content, type, actions); return row;
  }
  function renderToday(data, list) {
    list.replaceChildren();
    const groups = [
      { title: 'Überfällig', tone: 'danger', icon: 'warning', items: data.items.filter(item => item.overdue && !['tender_request', 'tender_approval'].includes(item.type)) },
      { title: 'Heute', tone: 'neutral', icon: 'clock', items: data.items.filter(item => !item.overdue && !['offer', 'tender_request', 'tender_approval'].includes(item.type)) },
      { title: 'Freigaben', tone: 'warning', icon: 'file-edit', items: data.items.filter(item => !item.overdue && item.type === 'offer') },
      { title: 'Preisabfragen · Antwort ausstehend', tone: 'warning', icon: 'comments', items: data.items.filter(item => item.type === 'tender_request' && item.attention !== 'review') },
      { title: 'Preisabfragen · Ergebnisübernahme ausstehend', tone: 'warning', icon: 'check', items: data.items.filter(item => item.type === 'tender_request' && item.attention === 'review') },
      { title: 'Ausschreibungen · Freigabe ausstehend', tone: 'warning', icon: 'check', items: data.items.filter(item => item.type === 'tender_approval') }
    ];
    groups.filter(group => group.items.length).forEach((group, index) => {
      const block = element('div', undefined, 'wc-agenda__group');
      const heading = element('h3', undefined, 'wc-agenda__group-title'); heading.id = `wc-today-group-${index}`;
      const badge = element('span', undefined, `wc-badge wc-badge--${group.tone}`);
      const icon = element('span'); icon.setAttribute('uk-icon', group.icon); icon.setAttribute('aria-hidden', 'true');
      badge.append(icon, document.createTextNode(group.title));
      heading.append(badge, element('span', String(group.items.length), 'wc-agenda__count'));
      const rows = element('ul', undefined, 'wc-agenda__list'); rows.setAttribute('aria-labelledby', heading.id);
      let visible = 5;
      group.items.slice(0, visible).forEach(item => rows.append(todayRow(item)));
      block.append(heading, rows);
      if (group.items.length > visible) {
        const more = button(`Weitere ${group.items.length - visible} anzeigen`, () => {
          group.items.slice(visible).forEach(item => rows.append(todayRow(item))); more.remove();
        }); more.className = 'wc-button wc-button--ghost wc-agenda__more'; block.append(more);
      }
      list.append(block);
    });
    if (!data.items.length && !data.unavailable.length) {
      const empty = element('div', undefined, 'wc-empty');
      const icon = element('span'); icon.setAttribute('uk-icon', 'icon: check; ratio: 1.35'); icon.setAttribute('aria-hidden', 'true');
      empty.append(icon, element('div', 'Heute nichts fällig', 'wc-empty__title'), element('div', 'Keine überfälligen Aufgaben oder ausstehenden Freigaben.')); list.append(empty);
    }
    if (data.unavailable.length) {
      const alert = element('div', undefined, 'wc-alert wc-alert--warning'); alert.setAttribute('role', 'status');
      alert.append(element('span', '!'), element('span', `Nicht verfügbar: ${data.unavailable.join(', ')}. Die Übersicht ist unvollständig.`)); list.prepend(alert);
    }
    if (data.more) list.append(element('p', 'Weitere Vorgänge sind in den Fachlisten und unter Meine Preisabfragen verfügbar.', 'wc-section__subtitle'));
  }
  let todayLoading = false;
  async function loadToday() {
    if (!today || todayLoading) return;
    todayLoading = true;
    const status = today.querySelector('[data-today-status]'); const list = today.querySelector('[data-today-items]');
    const reload = today.querySelector('[data-today-reload]'); reload.disabled = true;
    today.setAttribute('aria-busy', 'true'); status.hidden = false; status.textContent = 'Tagesübersicht wird geladen …';
    try {
      const data = await request('today');
      today.querySelector('[data-today-date]').textContent = data.date;
      renderToday(data, list); status.textContent = ''; status.hidden = true;
    } catch (error) {
      status.hidden = false; status.textContent = error.message;
      // Previously loaded tasks may be stale after a workspace or permission change.
      list.replaceChildren();
    } finally { todayLoading = false; reload.disabled = false; today.removeAttribute('aria-busy'); }
  }
  today?.querySelector('[data-today-reload]').addEventListener('click', loadToday);
  decorate(); loadPins(); loadToday();
})();
