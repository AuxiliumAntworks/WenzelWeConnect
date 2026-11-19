/* Nutzerauftrag 12.11.2026: PDF-Icon in der Bausteinleiste.
 * Beim Absenden wird im Nutzerklick ein benannter Tab geöffnet, danach speichert das Formular wie gewohnt.
 * Capture-Phase: editorjs-init.js hält das Absenden an und sendet nach dem Sichern der Editoren nativ ab
 * (ohne neues submit-Ereignis); die Vormerkung muss daher vor diesen Handlern erfolgen.
 * Jedes andere Absenden verwirft eine offene Vormerkung. Nach dem erfolgreichen Speichern lädt die Seite
 * das gespeicherte Angebot als PDF in diesen Tab. */
(function () {
  'use strict';
  if (window.wcOfferSaveDockPdf) return;
  window.wcOfferSaveDockPdf = true;
  var KEY = 'wcOfferPdfAfterSave';
  var MAX_AGE = 120000;

  function store(value) {
    try { if (value) sessionStorage.setItem(KEY, JSON.stringify(value)); else sessionStorage.removeItem(KEY); } catch (e) {}
  }
  function pending() {
    try { return JSON.parse(sessionStorage.getItem(KEY) || 'null'); } catch (e) { return null; }
  }

  document.addEventListener('submit', function (event) {
    var button = event.submitter;
    if (!button || !button.hasAttribute('data-offer-pdf-url')) { store(null); return; }
    var url = button.getAttribute('data-offer-pdf-url');
    var target = button.getAttribute('data-offer-pdf-target') || '_blank';
    var tab = null;
    try { tab = window.open('', target); } catch (e) {}
    if (tab) {
      try {
        if (tab.location.href === 'about:blank' && tab.document.body) {
          tab.document.title = 'PDF wird vorbereitet';
          tab.document.body.textContent = 'Das Angebot wird gespeichert. Das PDF öffnet sich hier, sobald das Speichern abgeschlossen ist.';
        }
      } catch (e) {}
    }
    store({url: url, target: target, at: Date.now()});
  }, true);

  function openAfterSave() {
    var request = pending();
    if (!request) return;
    store(null);
    var button = document.querySelector('[data-offer-pdf-url][data-offer-pdf-saved="1"]');
    if (!button || button.getAttribute('data-offer-pdf-url') !== request.url || Date.now() - Number(request.at || 0) > MAX_AGE) return;
    var tab = null;
    try { tab = window.open(request.url, request.target); } catch (e) {}
    if (tab) return;
    var dock = button.closest('.w-block-save-dock');
    if (!dock || dock.querySelector('[data-offer-pdf-fallback]')) return;
    var hint = document.createElement('div');
    hint.className = 'uk-alert-warning';
    hint.setAttribute('data-offer-pdf-fallback', '1');
    hint.setAttribute('role', 'status');
    hint.style.gridColumn = '1 / -1';
    hint.appendChild(document.createTextNode('Gespeichert. Der Browser hat das automatische Öffnen blockiert: '));
    var link = document.createElement('a');
    link.href = request.url;
    link.target = request.target;
    link.textContent = 'PDF öffnen';
    hint.appendChild(link);
    dock.appendChild(hint);
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', openAfterSave);
  else openAfterSave();
})();
