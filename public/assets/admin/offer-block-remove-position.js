/*
 * Nutzerauftrag 12.11.2026: Nach dem Entfernen eines Angebotsbausteins springt die
 * neu geladene Angebotsansicht wieder an die Stelle des entfernten Bausteins.
 * Beim Klick auf „Baustein entfernen“ wird der nachfolgende (sonst vorherige) sichtbare
 * Baustein samt Bildschirmposition für kurze Zeit in der sessionStorage gemerkt.
 * Nur Darstellung: Entfernen-Link, Berechtigungen und Serverablauf bleiben unverändert.
 */
(function () {
  'use strict';
  var root = document.getElementById('offer-blocks');
  if (!root) { return; }
  var offerId = String(root.getAttribute('data-offer-id') || '');
  if (!/^[1-9][0-9]*$/.test(offerId)) { return; }
  var storageKey = 'wcOfferBlockRemovePosition:' + offerId;
  var maxAgeMs = 120000;

  function storage() {
    try { return window.sessionStorage; } catch (e) { return null; }
  }
  function visible(el) {
    return !!el && el.getClientRects().length > 0;
  }
  function blockRow(el) {
    return !!el && el.tagName === 'TR' && /^moved-[0-9]+$/.test(el.id || '');
  }
  function neighbour(row, forward) {
    var el = forward ? row.nextElementSibling : row.previousElementSibling;
    while (el) {
      if (blockRow(el) && visible(el)) { return el; }
      el = forward ? el.nextElementSibling : el.previousElementSibling;
    }
    return null;
  }

  root.addEventListener('click', function (event) {
    var link = event.target && event.target.closest ? event.target.closest('a[href*="/system/offers/remove-block"]') : null;
    if (!link || !root.contains(link)) { return; }
    var row = link.closest('tr');
    if (!blockRow(row)) { return; }
    var target = neighbour(row, true) || neighbour(row, false);
    var store = storage();
    if (!store) { return; }
    try {
      store.setItem(storageKey, JSON.stringify({
        removed: row.id,
        anchor: target ? target.id : '',
        top: Math.round(row.getBoundingClientRect().top),
        ts: Date.now()
      }));
    } catch (e) {}
  }, true);

  var params;
  try { params = new URLSearchParams(window.location.search); } catch (e) { return; }
  if (params.get('saved') !== '1' && params.get('remove_link_refreshed') !== '1') { return; }
  var store = storage();
  if (!store) { return; }
  var raw = null;
  try { raw = store.getItem(storageKey); store.removeItem(storageKey); } catch (e) { return; }
  if (!raw) { return; }
  var saved;
  try { saved = JSON.parse(raw); } catch (e) { return; }
  if (!saved || typeof saved !== 'object' || typeof saved.ts !== 'number' || Date.now() - saved.ts > maxAgeMs || saved.ts > Date.now() + 5000) { return; }
  var top = typeof saved.top === 'number' && isFinite(saved.top) ? saved.top : 0;
  top = Math.max(0, Math.min(top, window.innerHeight - 40));

  function restore() {
    // Wurde nicht entfernt (z. B. aktualisierter Link), bleibt der Baustein selbst das Ziel.
    var el = document.getElementById(String(saved.removed || ''));
    if (!blockRow(el) || !visible(el)) { el = document.getElementById(String(saved.anchor || '')); }
    if (!blockRow(el) || !visible(el)) { el = root; top = 0; }
    window.scrollTo(0, Math.max(0, window.pageYOffset + el.getBoundingClientRect().top - top));
  }
  if (document.readyState === 'complete') { window.requestAnimationFrame(restore); }
  else { window.addEventListener('load', function () { window.requestAnimationFrame(restore); }, { once: true }); }
})();
