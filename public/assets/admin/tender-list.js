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
          var cockpitCount = document.getElementById('tenderCockpitCount');
          var nextCockpitCount = doc.getElementById('tenderCockpitCount');
          if (cockpitCount && nextCockpitCount) cockpitCount.textContent = nextCockpitCount.textContent;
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
  results.addEventListener('click', function (event) {
    var link = event.target.closest('a[data-tender-signal]');
    if (!link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    var next = new URL(link.href);
    document.getElementById('tenderSignalFilter').value = link.dataset.tenderSignal;
    document.getElementById('tenderLiveSearchStatus').value = next.searchParams.get('status') || '';
    search(0);
  });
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
