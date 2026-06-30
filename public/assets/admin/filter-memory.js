(function () {
  'use strict';

  var route = document.body && document.body.getAttribute('data-w-filter-memory-route');
  if (!route) return;

  var storage = null;
  try { storage = window.sessionStorage; } catch (error) { storage = null; }
  var scrollKey = 'wenzel.filter.scroll:' + route + ':' + window.location.search;
  var activeFilterForm = null;
  var timer = null;
  var skipStateFlush = false;

  function normalizedPath(path) {
    var value = (path || '').replace(/\/$/, '');
    return value || '/';
  }

  function saveScroll() {
    if (!storage) return;
    try {
      storage.setItem(scrollKey, JSON.stringify({ y: Math.max(0, window.scrollY || 0), at: Date.now() }));
    } catch (error) {}
  }

  function restoreScroll() {
    if (!storage) return;
    try {
      var raw = storage.getItem(scrollKey);
      if (!raw) return;
      var state = JSON.parse(raw);
      if (!state || typeof state.y !== 'number' || state.y < 1) return;
      if (typeof state.at === 'number' && Date.now() - state.at > 43200000) {
        storage.removeItem(scrollKey);
        return;
      }
      window.requestAnimationFrame(function () {
        window.requestAnimationFrame(function () { window.scrollTo(0, state.y); });
      });
    } catch (error) {}
  }

  document.querySelectorAll('a[data-filter-reset="true"]').forEach(function (link) {
    try {
      var url = new URL(link.href, window.location.origin);
      url.searchParams.set('_filter_reset', '1');
      link.href = url.pathname + '?' + url.searchParams.toString() + url.hash;
    } catch (error) {}
  });

  function isSameRouteFilterForm(form) {
    var method = (form.getAttribute('method') || 'get').toLowerCase();
    if (method !== 'get') return false;
    var action = form.getAttribute('action') || route;
    try {
      var url = new URL(action, window.location.origin);
      if (normalizedPath(url.pathname) !== normalizedPath(route)) return false;
    } catch (error) { return false; }
    return !!form.querySelector('[name="q"], [name="search"], [name="status"], [name="type"], [name="scope"], [name="initial"], [name="period"], [name="from"], [name="to"], [name="source"], [name="country"], [name="page"], [name="per_page"]');
  }

  function formParams(form, includeEmpty) {
    var params = new URLSearchParams();
    new FormData(form).forEach(function (value, key) {
      if (key === '_csrf' || value instanceof File) return;
      var text = String(value);
      if (!includeEmpty && text.trim() === '') return;
      params.append(key, text);
    });
    return params;
  }

  function persistFormStateNow(form, keepalive) {
    if (!form) return;
    var displayParams = formParams(form, false);
    var stateParams = formParams(form, true);
    var displayUrl = route + (displayParams.toString() ? '?' + displayParams.toString() : '') + window.location.hash;
    try { window.history.replaceState(window.history.state || {}, '', displayUrl); } catch (error) {}
    stateParams.set('_filter_state_only', '1');
    fetch(route + '?' + stateParams.toString(), {
      method: 'GET',
      credentials: 'same-origin',
      cache: 'no-store',
      keepalive: !!keepalive,
      headers: { 'X-Requested-With': 'FilterMemory' }
    }).catch(function () {});
  }

  function persistLiveSearch(form) {
    activeFilterForm = form;
    skipStateFlush = false;
    window.clearTimeout(timer);
    timer = window.setTimeout(function () {
      timer = null;
      persistFormStateNow(form, false);
    }, 220);
  }

  document.querySelectorAll('form').forEach(function (form) {
    if (!isSameRouteFilterForm(form)) return;
    form.querySelectorAll('input[name="q"], input[name="search"]').forEach(function (input) {
      input.addEventListener('input', function () { persistLiveSearch(form); });
    });
    form.addEventListener('submit', function () {
      // Die reguläre GET-Anfrage speichert den vollständigen Zielzustand selbst.
      skipStateFlush = true;
      window.clearTimeout(timer);
      timer = null;
    });
  });

  document.addEventListener('click', function (event) {
    var link = event.target && event.target.closest ? event.target.closest('a[href]') : null;
    if (!link) return;
    if (link.hasAttribute('data-filter-reset')) {
      skipStateFlush = true;
      window.clearTimeout(timer);
      timer = null;
      return;
    }
    try {
      var target = new URL(link.href, window.location.origin);
      if (target.origin !== window.location.origin) return;
      if (normalizedPath(target.pathname) === normalizedPath(route)) {
        // Sortierung, Pagination und andere Listenlinks speichern ihren Zielzustand serverseitig.
        skipStateFlush = true;
        window.clearTimeout(timer);
        timer = null;
        return;
      }
      if (!activeFilterForm) return;
      window.clearTimeout(timer);
      timer = null;
      persistFormStateNow(activeFilterForm, true);
    } catch (error) {}
  }, true);

  function flushState() {
    saveScroll();
    if (skipStateFlush || !activeFilterForm) return;
    window.clearTimeout(timer);
    timer = null;
    persistFormStateNow(activeFilterForm, true);
  }

  window.addEventListener('pagehide', flushState);
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'hidden') flushState();
  });
  restoreScroll();
})();
