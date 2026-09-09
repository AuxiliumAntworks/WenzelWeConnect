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
    customers.addEventListener('change', function () {
      var current = ++addressSequence;
      if (addressController) addressController.abort();
      addresses.replaceChildren(option('Hauptadresse', ''));
      if (!customers.value) return;
      addressController = new AbortController();
      fetch('/admin/settings/shippingnet-companies/search?customer_id=' + encodeURIComponent(customers.value), {credentials:'same-origin', signal:addressController.signal})
        .then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
        .then(function (data) {
          if (current !== addressSequence) return;
          data.results.forEach(function (row) { addresses.add(option(row.label || row.name || ('Adresse #' + row.id), row.id)); });
        }).catch(function (error) { if (current === addressSequence && error.name !== 'AbortError') feedback.textContent = 'Adressen konnten nicht geladen werden.'; });
    });
  });
}());
