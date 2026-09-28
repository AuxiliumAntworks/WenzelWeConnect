(() => {
  'use strict';
  if (window.frameElement?.hasAttribute('data-wc-offer-frame')) {
    document.documentElement.classList.add('wc-offer-pane-document');
    return;
  }
  const main = document.querySelector('main.w-container');
  if (!main || !location.pathname.startsWith('/system/')) return;
  let pane = document.querySelector('[data-offer-pane]');
  if (!pane) {
    pane = document.createElement('aside');
    pane.className = 'wc-offer-pane';
    pane.dataset.offerPane = 'details';
    pane.setAttribute('aria-label', 'Detailansicht');
    pane.tabIndex = -1;
    pane.hidden = true;
    pane.innerHTML = '<div class="wc-offer-pane__fallback" data-offer-pane-fallback><a class="wc-button wc-button--ghost" data-offer-pane-full target="_blank" rel="noopener">In neuem Tab öffnen</a><button class="wc-button wc-button--ghost" data-offer-pane-close type="button" aria-label="Detailansicht schließen">×</button></div><p class="wc-offer-pane__status" data-offer-pane-status role="status">Details werden geladen …</p><iframe data-wc-offer-frame title="Detailansicht" hidden></iframe>';
  }
  document.body.append(pane);
  const frame = pane.querySelector('iframe');
  const status = pane.querySelector('[data-offer-pane-status]');
  const full = pane.querySelector('[data-offer-pane-full]');
  const fallback = pane.querySelector('[data-offer-pane-fallback]');
  let opener = null, current = '', dirty = false, loadTimer;
  // Explicit existing detail routes; action, export and creation URLs stay ordinary navigation.
  const detailPaths = new Set([
    '/system/users/edit', '/system/roles/edit',
    '/system/customers/show', '/system/customers/edit',
    '/system/customer-contact/edit', '/system/customer-address/edit',
    '/system/newsletters/templates/edit', '/system/newsletters/lists/show',
    '/system/newsletters/lists/edit', '/system/newsletters/campaigns/edit',
    '/system/settings/improvement-suggestions/show',
    '/system/documents/show', '/system/documents/edit',
    '/system/leads/show', '/system/leads/edit', '/system/leads/outlook-inbox/edit',
    '/system/offers/show', '/system/offers/edit',
    '/system/offers/price-requests/show', '/system/offers/price-requests/edit',
    '/system/tenders/show', '/system/tenders/edit', '/system/revenue/bookings/show'
  ]);
  const restorablePaths = new Set([...detailPaths,
    '/system/offers/approval', '/system/offers/pdf-archives', '/system/offers/download-log'
  ]);
  const historyKey = ({offers:'wcOfferPane', customers:'wcCustomerPane', leads:'wcLeadPane',
    'customer-contacts':'wcCustomerContactPane'})[pane.dataset.offerPane || 'offers'] || 'wcDetailPane';
  const basePath = location.pathname.replace(/\/$/, '');
  const overviewTransferKey = 'wcOfferOverviewTransfer';
  function blockEditorUrl(raw) {
    try {
      const url = new URL(raw, location.href);
      const idKey = ({'/system/offers/block-edit':'id', '/system/offers/freight':'block_instance_id'})[url.pathname.replace(/\/$/, '')];
      return url.origin === location.origin
        && idKey
        && /^[1-9]\d*$/.test(url.searchParams.get('offer_id') || '')
        && /^[1-9]\d*$/.test(url.searchParams.get(idKey) || '') ? url : null;
    } catch { return null; }
  }
  // Only the rendered settings menu opts into detail navigation, never action URLs.
  const settingsUrls = new Set(Array.from(document.querySelectorAll('a[data-settings-detail][href]')).map(link => link.href));
  function restorableUrl(raw) {
    try {
      const url = new URL(raw, location.href);
      const block = blockEditorUrl(raw);
      if (block) return block;
      if (url.origin === location.origin && settingsUrls.has(url.href)) return url;
      const pathname = url.pathname.replace(/\/$/, '');
      const customerRequired = ['/system/customer-contact/edit', '/system/customer-address/edit'].includes(pathname);
      return url.origin === location.origin
        && restorablePaths.has(pathname)
        && (!customerRequired || /^[1-9]\d*$/.test(url.searchParams.get('customer_id') || ''))
        && /^[1-9]\d*$/.test(url.searchParams.get('id') || '') ? url : null;
    } catch { return null; }
  }
  function remember(url) {
    try {
      const state = {...(history.state || {})};
      if (url) state[historyKey] = url.href;
      else delete state[historyKey];
      history.replaceState(state, '');
    } catch { /* Browsing restrictions must not prevent opening or closing an offer. */ }
  }

  function geometry() {
    const box = main.getBoundingClientRect(), style = getComputedStyle(main);
    const gap = parseFloat(style.paddingLeft) || 0;
    const content = box.width - gap - (parseFloat(style.paddingRight) || 0);
    const width = document.documentElement.clientWidth;
    return { gap, content, left:box.left + gap + content + gap,
      split:width >= 2 * content + 3 * gap && width >= 2 * parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--wc-page-content-width')) + 3 * gap };
  }
  function place() {
    const g = geometry();
    const navBottom = document.querySelector('.w-top')?.getBoundingClientRect().bottom || 0;
    pane.style.setProperty('--wc-offer-pane-left', `${g.split ? g.left : g.gap}px`);
    pane.style.setProperty('--wc-offer-pane-width', `${g.split ? g.content : document.documentElement.clientWidth - 2 * g.gap}px`);
    pane.style.setProperty('--wc-offer-pane-top', `${Math.max(g.gap, navBottom + g.gap)}px`);
    pane.dataset.layout = g.split ? 'split' : 'overlay';
  }
  function canDiscard() {
    return !dirty || window.confirm('Ungespeicherte Änderungen in der Detailansicht verwerfen?');
  }
  function close() {
    if (!canDiscard()) return;
    dirty = false;
    clearTimeout(loadTimer);
    pane.hidden = true;
    frame.removeAttribute('src');
    current = '';
    remember(null);
    document.querySelectorAll('.wc-offer-pane-selected').forEach(row => row.classList.remove('wc-offer-pane-selected'));
    if (opener?.isConnected) opener.focus({preventScroll:true});
  }
  function detailUrl(raw) {
    try {
      const url = new URL(raw, location.href);
      return blockEditorUrl(url.href)
        || (detailPaths.has(url.pathname.replace(/\/$/, '')) || settingsUrls.has(url.href) ? restorableUrl(url.href) : null);
    } catch { return null; }
  }
  function fullPageUrl(raw) {
    const url = new URL(raw, location.href);
    if (blockEditorUrl(raw)) url.searchParams.set('detail_full', '1');
    return url.href;
  }
  function open(url, trigger, restoring = false) {
    if (!pane.hidden && current === url.href) { pane.focus({preventScroll:true}); return; }
    if (!canDiscard()) return;
    dirty = false;
    current = url.href;
    opener = trigger;
    full.href = fullPageUrl(url.href);
    document.querySelectorAll('.wc-offer-pane-selected').forEach(row => row.classList.remove('wc-offer-pane-selected'));
    trigger?.closest('tr')?.classList.add('wc-offer-pane-selected');
    pane.setAttribute('aria-label', 'Detailansicht');
    frame.title = 'Detailansicht';
    pane.querySelector('[data-offer-pane-close]').setAttribute('aria-label', 'Detailansicht schließen');
    pane.hidden = false;
    frame.hidden = true;
    fallback.hidden = false;
    status.hidden = false;
    status.textContent = 'Details werden geladen …';
    place();
    remember(restorableUrl(url.href));
    frame.src = url.href;
    if (!restoring) pane.focus({preventScroll:true});
    clearTimeout(loadTimer);
    loadTimer = setTimeout(() => {
      status.hidden = false;
      status.textContent = 'Das Laden dauert länger. Sie können die Details in einem neuen Tab öffnen.';
    }, 15000);
  }
  function intercept(event) {
    if (event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || !geometry().split) return;
    if (event.type === 'click' && event.button !== 0) return;
    if (event.type === 'keydown' && !['Enter', ' '].includes(event.key)) return;
    const target = event.target;
    if (!(target instanceof Element) || target.closest('[data-row-link-disabled],[data-detail-pane-disabled]')) return;
    const anchor = target.closest('a[href]');
    let trigger, raw;
    if (anchor) {
      if (event.type === 'keydown' && event.key === ' ') return;
      if (anchor.hasAttribute('download') || (anchor.target && anchor.target !== '_self')) return;
      if (anchor.hasAttribute('data-offer-overview-back')) {
        // Return to the overview in the main document; reopen this editor on the right.
        const block = blockEditorUrl(location.href), overview = new URL(anchor.href);
        if (block && overview.origin === location.origin
          && overview.pathname.replace(/\/$/, '') === '/system/offers/show'
          && overview.searchParams.get('id') === block.searchParams.get('offer_id')) {
          try {
            sessionStorage.setItem(overviewTransferKey, JSON.stringify({overview:overview.href, detail:block.href, at:Date.now()}));
          } catch { /* Ordinary back navigation remains available without storage. */ }
        }
        return;
      }
      trigger = anchor; raw = anchor.href;
    } else {
      if (target.closest('button,input,select,textarea,label,summary,[contenteditable]')) return;
      trigger = target.closest('tr[data-row-link]'); raw = trigger?.dataset.rowLink;
      if (trigger?.dataset.rowLinkTarget && trigger.dataset.rowLinkTarget !== '_self') return;
    }
    const url = raw && detailUrl(raw);
    if (!url) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    open(url, trigger);
  }
  document.addEventListener('wc:row-navigate', event => {
    if (!geometry().split || event.defaultPrevented || event.detail.opener?.closest('[data-detail-pane-disabled]')) return;
    const url = detailUrl(event.detail.href);
    if (!url || event.detail.target && event.detail.target !== '_self') return;
    event.preventDefault();
    open(url, event.detail.opener);
  });
  document.addEventListener('click', intercept, true);
  document.addEventListener('keydown', intercept, true);
  pane.querySelector('[data-offer-pane-close]').addEventListener('click', close);
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !pane.hidden && !document.querySelector('dialog[open],.uk-modal.uk-open,.wc-workspace-pins:not([hidden])')) close();
  });
  window.addEventListener('beforeunload', event => {
    if (dirty) { event.preventDefault(); event.returnValue = ''; }
  });
  frame.addEventListener('load', () => {
    if (pane.hidden || !frame.hasAttribute('src')) return;
    clearTimeout(loadTimer);
    try {
      const doc = frame.contentDocument;
      if (!doc || !doc.body) throw new Error('Unavailable frame');
      if (frame.contentWindow.location.href === 'about:blank') return;
      dirty = false;
      current = frame.contentWindow.location.href;
      const restoreUrl = restorableUrl(current);
      if (restoreUrl) remember(restoreUrl);
      full.href = fullPageUrl(current);
      doc.documentElement.classList.add('wc-offer-pane-document');
      const header = doc.querySelector('main > .wc-page-header');
      const back = doc.querySelector('.wc-page-header__back') || Array.from(doc.querySelectorAll('a[href]')).find(link => {
        const url = new URL(link.href, current);
        return url.origin === location.origin && url.pathname.replace(/\/$/, '') === basePath && !link.hasAttribute('download');
      });
      if (header || back) {
        let host = back?.parentElement || header.querySelector('.wc-page-header__actions');
        if (!host) {
          host = doc.createElement('div'); host.className = 'wc-page-header__actions'; header.append(host);
        }
        const settingsBack = back?.hasAttribute('data-settings-back');
        const openTab = settingsBack ? full.cloneNode(true) : back || full.cloneNode(true);
        openTab.classList.remove('wc-page-header__back');
        openTab.textContent = 'In neuem Tab öffnen';
        openTab.href = fullPageUrl(current); openTab.target = '_blank'; openTab.rel = 'noopener';
        openTab.title = 'In neuem Tab öffnen'; openTab.setAttribute('aria-label', 'In neuem Tab öffnen');
        openTab.setAttribute('data-offer-pane-full', '');
        if (!back || settingsBack) host.append(openTab);
        const closeButton = pane.querySelector('[data-offer-pane-close]').cloneNode(true);
        closeButton.addEventListener('click', close);
        openTab.after(closeButton);
        fallback.hidden = true;
      } else {
        fallback.hidden = false;
      }

      // The existing page handles authorization, forms, CSRF and all offer actions.
      const markDirty = event => {
        if (event.target.closest('form') && !event.target.matches('input[type="search"],input[type="hidden"]')) dirty = true;
      };
      let submitting = false;
      doc.addEventListener('submit', event => {
        queueMicrotask(() => { submitting = !event.defaultPrevented; });
      });
      frame.contentWindow.addEventListener('beforeunload', event => {
        if (dirty && !submitting) { event.preventDefault(); event.returnValue = ''; }
      });
      doc.addEventListener('input', markDirty);
      doc.addEventListener('change', markDirty);
      doc.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || link.target || link.hasAttribute('download')) return;
        const url = new URL(link.href, current);
        if (url.origin === location.origin && (url.pathname.replace(/\/$/, '') === basePath || link.hasAttribute('data-settings-back'))) {
          event.preventDefault(); event.stopImmediatePropagation(); close();
        }
      }, true);
      status.hidden = true;
      frame.hidden = false;
    } catch {
      fallback.hidden = false;
      status.hidden = false;
      status.textContent = 'Die Ansicht kann hier nicht angezeigt werden. Bitte in einem neuen Tab öffnen.';
    }
  });
  window.addEventListener('resize', place);
  window.addEventListener('scroll', place, {passive:true});
  new ResizeObserver(place).observe(main);
  // A direct editor URL uses the same overview/detail arrangement as a link click.
  const directBlock = blockEditorUrl(location.href);
  if (directBlock && !directBlock.searchParams.has('detail_full') && geometry().split) {
    const overview = new URL('/system/offers/show', location.origin);
    overview.searchParams.set('id', directBlock.searchParams.get('offer_id'));
    for (const key of ['tenant', 'workspace']) {
      if (directBlock.searchParams.has(key)) overview.searchParams.set(key, directBlock.searchParams.get(key));
    }
    try {
      sessionStorage.setItem(overviewTransferKey, JSON.stringify({overview:overview.href, detail:directBlock.href, at:Date.now()}));
      location.replace(overview.href);
      return;
    } catch { /* Without storage the standalone editor remains usable. */ }
  }
  let transferredUrl = null;
  try {
    const transfer = JSON.parse(sessionStorage.getItem(overviewTransferKey) || 'null');
    sessionStorage.removeItem(overviewTransferKey);
    const block = transfer && blockEditorUrl(transfer.detail);
    if (block && transfer.overview === location.href && Date.now() - transfer.at >= 0
      && Date.now() - transfer.at < 30000 && geometry().split
      && basePath === '/system/offers/show'
      && new URL(location.href).searchParams.get('id') === block.searchParams.get('offer_id')) transferredUrl = block;
  } catch { /* Storage may be disabled. */ }
  const savedUrl = transferredUrl || restorableUrl(history.state?.[historyKey]);
  if (savedUrl) {
    const row = Array.from(document.querySelectorAll('tr[data-row-link]')).find(candidate => {
      const url = detailUrl(candidate.dataset.rowLink);
      return url && url.searchParams.get('id') === savedUrl.searchParams.get('id')
        && url.searchParams.get('customer_id') === savedUrl.searchParams.get('customer_id')
        && url.searchParams.get('tenant') === savedUrl.searchParams.get('tenant');
    });
    open(savedUrl, row || null, true);
  }

})();
