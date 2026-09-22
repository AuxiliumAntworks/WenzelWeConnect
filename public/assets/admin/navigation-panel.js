(() => {
  'use strict';
  const nav = document.querySelector('.w-top');
  if (!nav) return;
  const container = nav.querySelector('.w-container');
  const panels = Array.from(nav.querySelectorAll('.wc-nav-panel'));
  function position() {
    const content = document.querySelector('main.w-container') || container;
    const rect = content.getBoundingClientRect();
    const style = getComputedStyle(content);
    const left = Math.max(16, rect.left + parseFloat(style.paddingLeft));
    const right = Math.min(innerWidth - 16, rect.right - parseFloat(style.paddingRight));
    const top = Math.max(0, nav.getBoundingClientRect().bottom);
    panels.forEach(panel => {
      panel.style.setProperty('--wc-nav-left', `${left}px`);
      panel.style.setProperty('--wc-nav-width', `${Math.max(0, right - left)}px`);
      panel.style.setProperty('--wc-nav-top', `${top}px`);
      panel.style.setProperty('--wc-nav-height', `${Math.max(120, innerHeight - top - 16)}px`);
    });
  }
  position();
  new ResizeObserver(position).observe(container);
  const main = document.querySelector('main.w-container');
  if (main) new ResizeObserver(position).observe(main);
  window.addEventListener('resize', position);
  window.addEventListener('scroll', position, {passive:true});
  panels.forEach(panel => panel.addEventListener('beforeshow', position));

  nav.querySelectorAll('[data-recent-navigation], [data-current-leads]').forEach(initEntries);
  function initEntries(recent) {
    const currentLeads = recent.hasAttribute('data-current-leads');
    const panel = recent.closest('.wc-nav-panel');
    let generation = 0;
    const element = (tag, text, cls) => {
      const node = document.createElement(tag);
      if (text !== undefined) node.textContent = text;
      if (cls) node.className = cls;
      return node;
    };
    function render(items, error = '') {
      recent.querySelectorAll('[data-recent-list]').forEach(list => {
        list.replaceChildren();
        const rows = items[list.dataset.recentList] || [];
        if (!rows.length) list.append(element('p', error || (currentLeads ? 'Keine offenen Leads verfügbar.' : 'Noch keine Aufrufe in dieser Sitzung.'), 'wc-nav-recent__empty'));
        rows.slice(0, 3).forEach(item => {
          const url = new URL(item.url, location.origin);
          if (url.origin !== location.origin) return;
          const link = element('a'); link.href = url.href;
          const initials = (item.title.match(/\p{L}[\p{L}\p{N}]*/gu) || ['?']).slice(0, 2).map(word => Array.from(word)[0]).join('').toLocaleUpperCase('de-AT');
          const badge = element('span', initials, 'wc-nav-recent__badge'); badge.setAttribute('aria-hidden', 'true');
          const text = element('span', undefined, 'wc-nav-recent__text');
          text.append(element('strong', item.title), element('small', item.meta));
          const arrow = element('span', '›'); arrow.setAttribute('aria-hidden', 'true');
          link.append(badge, text, arrow); list.append(link);
        });
      });
    }
    async function refresh(item = null) {
      const current = ++generation;
      const url = new URL(currentLeads ? '/system/navigation/leads' : '/system/navigation/recent', location.origin);
      url.searchParams.set('workspace', recent.dataset.workspace);
      if (Number(recent.dataset.tenant)) url.searchParams.set('tenant', recent.dataset.tenant);
      const options = {credentials:'same-origin', cache:'no-store', headers:{Accept:'application/json'}};
      if (item) { options.method = 'POST'; options.body = new URLSearchParams({_csrf:recent.dataset.csrf, ...item}); }
      try {
        const response = await fetch(url, options);
        const data = await response.json();
        if (!response.ok || !data.ok) throw new Error(data.error || (currentLeads ? 'Aktuelle Leads derzeit nicht verfügbar.' : 'Letzte Aufrufe derzeit nicht verfügbar.'));
        if (current === generation) render(data.items);
      } catch (error) {
        if (current === generation) render({}, error.message);
      }
    }
    function recordCurrent() {
      const url = new URL(location.href);
      const id = Number(url.searchParams.get('id'));
      if (!Number.isSafeInteger(id) || id <= 0) return refresh();
      if (url.pathname === '/system/customer-contact/edit') return refresh({type:'contact', id});
      if (['/system/customers/show', '/system/customers/edit'].includes(url.pathname)) {
        const contact = /^#customer-contact-(\d+)$/.exec(url.hash);
        // Record the company before the targeted contact; preserve request order.
        return refresh({type:'customer', id}).then(() => contact ? refresh({type:'contact', id:Number(contact[1])}) : undefined);
      }
      return refresh();
    }
    panel.addEventListener('beforeshow', () => refresh());
    if (!currentLeads) window.addEventListener('hashchange', recordCurrent);
    window.addEventListener('pageshow', event => { if (event.persisted) refresh(); });
    if (!currentLeads) recordCurrent();
  }
})();
