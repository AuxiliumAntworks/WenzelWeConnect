(function () {
  'use strict';
  var form = document.getElementById('tenderLiveSearchForm');
  var results = document.getElementById('tenderLiveSearchResults');
  var feedback = document.getElementById('tenderLiveSearchFeedback');
  if (!form || !results || !feedback) return;
  var input = document.getElementById('tenderLiveSearchInput');
  var timer, controller, sequence = 0, failed = false;

  function search(delay) {
    window.clearTimeout(timer);
    if (controller) controller.abort();
    var current = ++sequence;
    timer = window.setTimeout(function () {
      var params = new URLSearchParams(new FormData(form));
      params.set('page', '1');
      var url = form.action + '?' + params.toString();
      controller = new AbortController();
      results.setAttribute('aria-busy', 'true');
      feedback.textContent = 'Ausschreibungen werden gesucht …';
      fetch(url, {credentials:'same-origin', headers:{'X-Requested-With':'XMLHttpRequest'}, signal:controller.signal})
        .then(function (response) { if (!response.ok) throw new Error('HTTP ' + response.status); return response.text(); })
        .then(function (html) {
          if (current !== sequence) return;
          var doc = new DOMParser().parseFromString(html, 'text/html');
          var next = doc.getElementById('tenderLiveSearchResults');
          if (!next) throw new Error('Suchergebnis fehlt');
          results.innerHTML = next.innerHTML;
          results.dataset.total = next.dataset.total;
          results.setAttribute('aria-busy', 'false');
          var total = Number(next.dataset.total) || 0;
          feedback.textContent = total === 1 ? '1 Ausschreibung gefunden' : total + ' Ausschreibungen gefunden';
          failed = false;
          history.replaceState({tenderSearch:true}, '', url);
          if (window.UIkit && window.UIkit.update) window.UIkit.update(results);
        }).catch(function (error) {
          if (current !== sequence || error.name === 'AbortError') return;
          results.setAttribute('aria-busy', 'false');
          failed = true;
          feedback.textContent = 'Livesuche fehlgeschlagen. „Filtern“ lädt die Seite erneut. Die bisherigen Treffer bleiben sichtbar.';
        });
    }, delay);
  }
  input.addEventListener('input', function (event) { if (!event.isComposing) search(250); });
  input.addEventListener('compositionend', function () { search(250); });
  form.querySelectorAll('select').forEach(function (select) {
    select.addEventListener('change', function () { search(0); });
  });
  form.addEventListener('submit', function (event) {
    if (failed) return;
    event.preventDefault();
    search(0);
  });
  window.addEventListener('popstate', function () { window.location.reload(); });
}());
