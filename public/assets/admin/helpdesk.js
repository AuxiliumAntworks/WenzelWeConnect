(function () {
  'use strict';
  var drawer = document.querySelector('[data-help-drawer]');
  var backdrop = document.querySelector('[data-help-drawer-backdrop]');
  if (!drawer || !backdrop) return;
  var title = drawer.querySelector('[data-help-drawer-title]');
  var body = drawer.querySelector('[data-help-drawer-body]');
  var full = drawer.querySelector('[data-help-full-article]');
  var lastFocus = null;

  function close() {
    drawer.classList.remove('is-open');
    drawer.setAttribute('aria-hidden', 'true');
    backdrop.hidden = true;
    document.documentElement.classList.remove('w-help-open');
    if (lastFocus && typeof lastFocus.focus === 'function') lastFocus.focus();
  }
  function open(trigger) {
    lastFocus = trigger;
    backdrop.hidden = false;
    drawer.classList.add('is-open');
    drawer.setAttribute('aria-hidden', 'false');
    document.documentElement.classList.add('w-help-open');
    body.innerHTML = '<div class="w-help-loading">Hilfe wird geladen …</div>';
    var url = trigger.getAttribute('href') || '/admin/help/context?path=' + encodeURIComponent(location.pathname + location.search);
    fetch(url, {headers: {'Accept': 'application/json'}, credentials: 'same-origin'})
      .then(function (response) { if (!response.ok) throw new Error('Hilfe nicht verfügbar'); return response.json(); })
      .then(function (data) {
        title.textContent = data.title || 'Hilfe';
        body.innerHTML = data.html || '<p>Für diese Seite ist noch keine Hilfe verfügbar.</p>';
        full.href = data.article_url || '/admin/help';
        drawer.querySelector('[data-help-drawer-close]').focus();
      })
      .catch(function () {
        title.textContent = 'Hilfe nicht verfügbar';
        body.innerHTML = '<div class="uk-alert-warning">Die Hilfe konnte nicht geladen werden. Öffnen Sie das Hilfe-Center oder versuchen Sie es erneut.</div>';
        full.href = '/admin/help';
      });
  }
  document.addEventListener('click', function (event) {
    var trigger = event.target.closest('[data-help-context-open]');
    if (trigger) { event.preventDefault(); open(trigger); return; }
    if (event.target.closest('[data-help-drawer-close]') || event.target === backdrop) close();
  });
  document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && drawer.classList.contains('is-open')) close(); });
})();
