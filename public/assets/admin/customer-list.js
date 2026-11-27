(function () {
  'use strict';
  var form = document.getElementById('customerLiveSearchForm');
  if (!form) return;
  var input = document.getElementById('customerLiveSearchInput');
  var initial = document.getElementById('customerAlphabetInitial');
  var results = document.getElementById('customerLiveSearchResults');
  var feedback = document.getElementById('customerLiveSearchFeedback');
  var timer, controller, sequence = 0;
  function clearAlphabet() { initial.value = ''; }
  function run(updateUrl) {
    window.clearTimeout(timer);
    if (controller) controller.abort();
    var current = ++sequence;
    timer = window.setTimeout(function () {
      var params = new URLSearchParams(new FormData(form));
      params.set('page', '1');
      var target = form.action + '?' + params.toString();
      controller = new AbortController();
      feedback.textContent = 'Unternehmen werden gesucht …';
      results.style.opacity = '.5';
      fetch(target, {headers:{'X-Requested-With':'XMLHttpRequest'}, signal:controller.signal})
        .then(function (response) { if (!response.ok) throw new Error('HTTP ' + response.status); return response.text(); })
        .then(function (html) {
          if (current !== sequence) return;
          var doc = new DOMParser().parseFromString(html, 'text/html');
          var next = doc.getElementById('customerLiveSearchResults');
          if (!next) throw new Error('Suchergebnis fehlt');
          results.innerHTML = next.innerHTML;
          results.style.opacity = '1';
          var table = results.closest('table'), nextTable = next.closest('table');
          table.querySelector('thead').innerHTML = nextTable.querySelector('thead').innerHTML;
          var pages = doc.querySelectorAll('[data-customer-pagination]');
          document.querySelectorAll('[data-customer-pagination]').forEach(function (container, index) {
            if (pages[index]) container.innerHTML = pages[index].innerHTML;
          });
          var alphabet = document.querySelector('.w-customer-alpha');
          var nextAlphabet = doc.querySelector('.w-customer-alpha');
          if (alphabet && nextAlphabet) alphabet.innerHTML = nextAlphabet.innerHTML;
          var meta = doc.querySelector('.wc-pagination__meta');
          feedback.textContent = meta ? meta.textContent + ' Unternehmen' : 'Suchergebnis aktualisiert.';
          if (updateUrl !== false) history.replaceState({...history.state, customerSearch:true}, '', target);
        }).catch(function (error) {
          if (current !== sequence || error.name === 'AbortError') return;
          results.style.opacity = '1';
          feedback.textContent = 'Livesuche fehlgeschlagen. Bitte die Seite neu laden.';
        });
    }, (Number(document.documentElement.dataset.liveSearchDelay)||300));
  }
  var country = document.getElementById('customerCountryFilter');
  var region = document.getElementById('customerRegionFilter');
  function syncRegions() {
    if (!country || !region) return;
    Array.from(region.options).forEach(function (option) {
      var available = !option.value || !country.value || option.dataset.country === country.value;
      option.hidden = !available;
      option.disabled = !available;
    });
    if (region.selectedOptions.length && region.selectedOptions[0].disabled) {
      region.value = '';
      region.dispatchEvent(new Event('change', {bubbles:true}));
    }
  }
  if (country) country.addEventListener('change', syncRegions);
  syncRegions();
  form.querySelectorAll('[data-customer-address-search]').forEach(function (field) {
    field.addEventListener('input', function () { run(true); });
  });
  input.addEventListener('input', function () { clearAlphabet(); run(true); });
  form.querySelectorAll('select, input[type="checkbox"], input[type="date"]').forEach(function (field) {
    field.addEventListener('change', function () { run(true); });
  });
  form.addEventListener('submit', function (event) {
    // Export uses native GET with every current form value, even before a search response arrives.
    if (event.submitter && event.submitter.hasAttribute('data-customer-export')) return;
    event.preventDefault();
    if (input.value.trim() !== '') clearAlphabet();
    run(true);
  });
  window.addEventListener('popstate', function () { window.location.reload(); });
}());
