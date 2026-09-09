(function () {
  'use strict';
  var queueStatus = document.getElementById('snQueueStatus');
  if (queueStatus && ['queued', 'running'].includes(queueStatus.dataset.status)) {
    var poll = function () {
      fetch('/admin/settings/shippingnet-companies/status?id=' + encodeURIComponent(queueStatus.dataset.job), {credentials:'same-origin'})
        .then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
        .then(function (data) {
          queueStatus.querySelector('.sn-queue-message').textContent = data.message;
          if (['completed', 'failed'].includes(data.status)) { window.location.reload(); return; }
          window.setTimeout(poll, 3000);
        }).catch(function () {
          queueStatus.querySelector('.sn-queue-message').textContent = 'Status momentan nicht verfügbar. Der Auftrag bleibt in der Warteschlange.';
          window.setTimeout(poll, 10000);
        });
    };
    window.setTimeout(poll, 1000);
  }
  document.querySelectorAll('.sn-address-choice[data-form]').forEach(function (box) {
    var search = box.querySelector('.sn-customer-search');
    var customers = box.querySelector('.sn-customer-choice');
    var addresses = box.querySelector('.sn-address-choice-select');
    var feedback = box.querySelector('.sn-choice-feedback');
    var timer, sequence = 0, addressSequence = 0, controller, addressController;
    function option(label, value) { return new Option(label, value); }
    search.addEventListener('input', function () {
      clearTimeout(timer);
      if (controller) controller.abort();
      var current = ++sequence;
      timer = setTimeout(function () {
        controller = new AbortController();
        feedback.textContent = 'Unternehmen werden gesucht …';
        fetch('/admin/settings/shippingnet-companies/search?q=' + encodeURIComponent(search.value), {credentials:'same-origin', signal:controller.signal})
          .then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
          .then(function (data) {
            if (current !== sequence) return;
            var selected = customers.selectedOptions[0];
            var selectedValue = customers.value;
            customers.replaceChildren(option('Bitte auswählen', ''));
            if (selectedValue) customers.add(option(selected.textContent, selectedValue));
            data.results.forEach(function (row) {
              if (String(row.id) !== selectedValue) customers.add(option(row.name + ' · ' + row.main_customer_number + ' · ' + row.zip + ' ' + row.city, row.id));
            });
            customers.value = selectedValue;
            feedback.textContent = data.results.length + ' Unternehmen gefunden. Bitte auswählen.';
          }).catch(function (error) { if (current === sequence && error.name !== 'AbortError') feedback.textContent = 'Suche fehlgeschlagen. Bitte erneut versuchen.'; });
      }, 250);
    });
    var comparison = box.closest('article').querySelector('.sn-comparison');
    var comparisonData = null;
    function showComparison(target, message) {
      comparison.querySelector('.sn-comparison-context').textContent = target
        ? target.customer_name + ' · ' + target.number + ' · ' + target.label
        : 'Kein WeConnect-Datensatz zum Vergleich verfügbar.';
      comparison.querySelector('.sn-comparison-hint').textContent = message || 'Aktuelle WeConnect-Stammdaten. Erst eine ausdrücklich gewählte Entscheidung wird übernommen.';
      var link = comparison.querySelector('.sn-comparison-link');
      link.hidden = !target;
      if (target) link.href = '/admin/customers/show?id=' + encodeURIComponent(target.customer_id);
      else link.removeAttribute('href');
      comparison.querySelectorAll('tr[data-field]').forEach(function (row) {
        var value = target ? String(target.fields[row.dataset.field] || '') : '';
        var normalize = function (text) { return text.trim().replace(/\s+/g, ' '); };
        var different = !!target && normalize(row.dataset.source) !== normalize(value);
        row.querySelector('.sn-local-value').textContent = value || '—';
        row.classList.toggle('is-different', different);
        row.querySelector('.sn-difference').hidden = !different;
      });
    }
    function selectedComparison() {
      if (!comparisonData) return;
      var id = Number(addresses.value || 0);
      var target = id ? comparisonData.addresses.find(function (item) { return Number(item.address_id) === id; }) : comparisonData.customer;
      showComparison(target || null, target ? '' : 'Diese Adresse ist nicht mehr verfügbar. Bitte eine vorhandene Adresse auswählen.');
    }
    function loadComparison(customerId, addressId) {
      var current = ++addressSequence;
      if (addressController) addressController.abort();
      comparisonData = null;
      addresses.replaceChildren(option('Hauptadresse', ''));
      if (!customerId) { addresses.disabled = false; showComparison(null, 'Bitte ein Unternehmen zum Vergleich auswählen.'); return; }
      addresses.disabled = true;
      showComparison(null, 'WeConnect-Adresse wird geladen …');
      addressController = new AbortController();
      fetch('/admin/settings/shippingnet-companies/comparison?customer_id=' + encodeURIComponent(customerId), {credentials:'same-origin', signal:addressController.signal})
        .then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
        .then(function (data) {
          if (current !== addressSequence) return;
          comparisonData = data;
          data.addresses.forEach(function (row) { addresses.add(option(row.label + ' · ' + row.fields.street + ' · ' + row.fields.zip + ' ' + row.fields.city, row.address_id)); });
          if (addressId && !data.addresses.some(function (row) { return String(row.address_id) === String(addressId); })) addresses.add(option('Adresse nicht mehr verfügbar', addressId));
          addresses.value = addressId || '';
          selectedComparison();
        }).catch(function (error) {
          if (current === addressSequence && error.name !== 'AbortError') {
            showComparison(null, 'Vergleich konnte nicht geladen werden. Unternehmen erneut auswählen.');
            feedback.textContent = 'Adressvergleich fehlgeschlagen. Bitte erneut versuchen.';
          }
        }).finally(function () { if (current === addressSequence) addresses.disabled = false; });
    }
    customers.addEventListener('change', function () { loadComparison(customers.value, ''); });
    addresses.addEventListener('change', function () {
      if (comparisonData) selectedComparison();
      else if (customers.value) loadComparison(customers.value, addresses.value);
    });
    addresses.addEventListener('focus', function () {
      if (!comparisonData && customers.value && !addresses.disabled) loadComparison(customers.value, addresses.value);
    });
    box.querySelectorAll('[data-sn-compare-customer]').forEach(function (button) {
      button.addEventListener('click', function () {
        customers.value = button.dataset.snCompareCustomer;
        customers.dispatchEvent(new Event('change'));
      });
    });
  });
}());
