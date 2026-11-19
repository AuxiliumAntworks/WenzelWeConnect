(function () {
  'use strict';
  var drawer = document.querySelector('[data-help-drawer]');
  var backdrop = document.querySelector('[data-help-drawer-backdrop]');
  if (!drawer || !backdrop) return;
  var title = drawer.querySelector('[data-help-drawer-title]');
  var body = drawer.querySelector('[data-help-drawer-body]');
  var full = drawer.querySelector('[data-help-full-article]');
  var edit = drawer.querySelector('[data-help-edit]');
  function editLink(url) {
    if (!edit) return;
    // Nutzerauftrag 18.11.2026: Bearbeiten-Link nur für Artikel, die der Server als bearbeitbar meldet (Hilfe Budgetplanung).
    if (typeof url === 'string' && url.charAt(0) === '/' && url.charAt(1) !== '/') { edit.href = url; edit.hidden = false; }
    else { edit.hidden = true; edit.setAttribute('href', '/system/help'); }
  }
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
    editLink(null);
    var url = trigger.getAttribute('href') || '/system/help/context?path=' + encodeURIComponent(location.pathname + location.search);
    fetch(url, {headers: {'Accept': 'application/json'}, credentials: 'same-origin'})
      .then(function (response) { if (!response.ok) throw new Error('Hilfe nicht verfügbar'); return response.json(); })
      .then(function (data) {
        title.textContent = data.title || 'Hilfe';
        body.innerHTML = data.html || '<p>Für diese Seite ist noch keine Hilfe verfügbar.</p>';
        full.href = data.article_url || '/system/help';
        editLink(data.edit_url);
        drawer.querySelector('[data-help-drawer-close]').focus();
      })
      .catch(function () {
        title.textContent = 'Hilfe nicht verfügbar';
        body.innerHTML = '<div class="uk-alert-warning">Die Hilfe konnte nicht geladen werden. Öffnen Sie das Hilfe-Center oder versuchen Sie es erneut.</div>';
        full.href = '/system/help';
      });
  }
  document.addEventListener('click', function (event) {
    var trigger = event.target.closest('[data-help-context-open]');
    if (trigger) { event.preventDefault(); open(trigger); return; }
    if (event.target.closest('[data-help-drawer-close]') || event.target === backdrop) close();
  });
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && document.querySelector('.w-help-image-modal.is-open')) return;
    if (event.key === 'Escape' && drawer.classList.contains('is-open')) close();
  });
})();

(function () {
  'use strict';
  var modal = null;
  var modalImage = null;
  var modalTitle = null;
  var modalClose = null;
  var imageLastFocus = null;

  function ensureModal() {
    if (modal) return;
    modal = document.createElement('div');
    modal.className = 'w-help-image-modal';
    modal.setAttribute('aria-hidden', 'true');
    modal.innerHTML = '<div class="w-help-image-modal__backdrop" data-help-image-close></div><div class="w-help-image-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="w-help-image-modal-title"><div class="w-help-image-modal__head"><h2 class="w-help-image-modal__title" id="w-help-image-modal-title"></h2><button class="w-help-image-modal__close" type="button" data-help-image-close aria-label="Bildansicht schließen">&times;</button></div><div class="w-help-image-modal__viewport"><img class="w-help-image-modal__image" alt=""></div></div>';
    document.body.appendChild(modal);
    modalImage = modal.querySelector('.w-help-image-modal__image');
    modalTitle = modal.querySelector('.w-help-image-modal__title');
    modalClose = modal.querySelector('.w-help-image-modal__close');
  }

  function openImage(trigger) {
    ensureModal();
    imageLastFocus = trigger;
    var src = trigger.getAttribute('data-help-image-src') || trigger.querySelector('img').getAttribute('src');
    var alt = trigger.getAttribute('data-help-image-alt') || trigger.querySelector('img').getAttribute('alt') || 'Hilfebild';
    modalImage.src = src;
    modalImage.alt = alt;
    modalTitle.textContent = alt;
    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden', 'false');
    document.documentElement.classList.add('w-help-image-modal-open');
    modalClose.focus();
  }

  function closeImage() {
    if (!modal || !modal.classList.contains('is-open')) return;
    modal.classList.remove('is-open');
    modal.setAttribute('aria-hidden', 'true');
    document.documentElement.classList.remove('w-help-image-modal-open');
    modalImage.removeAttribute('src');
    if (imageLastFocus && typeof imageLastFocus.focus === 'function') imageLastFocus.focus();
  }

  document.addEventListener('click', function (event) {
    var trigger = event.target.closest('[data-help-image-open]');
    if (trigger) { event.preventDefault(); openImage(trigger); return; }
    if (event.target.closest('[data-help-image-close]')) closeImage();
  });
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && modal && modal.classList.contains('is-open')) {
      event.preventDefault();
      closeImage();
    }
  });
})();
