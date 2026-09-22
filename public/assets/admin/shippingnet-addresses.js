(function () {
  'use strict';
  var queueStatus = document.getElementById('snQueueStatus');
  if (queueStatus && ['queued', 'running'].includes(queueStatus.dataset.status)) {
    var poll = function () {
      var requestController = new AbortController();
      var timeout = window.setTimeout(function () { requestController.abort(); }, 10000);
      fetch('/system/settings/shippingnet-companies/status?id=' + encodeURIComponent(queueStatus.dataset.job), {credentials:'same-origin', cache:'no-store', signal:requestController.signal})
        .then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
        .then(function (data) {
          queueStatus.dataset.status = data.status;
          queueStatus.querySelector('.sn-queue-message').textContent = data.message;
          queueStatus.querySelector('.sn-queue-live-error').hidden = true;
          var waiting = queueStatus.querySelector('.sn-queue-waiting');
          if (waiting) waiting.hidden = data.status !== 'queued';
          var progress = data.progress;
          queueStatus.querySelector('.sn-queue-progress-box').hidden = data.status === 'queued';
          var bar = queueStatus.querySelector('.sn-queue-progress');
          var percent = progress && progress.phase === 'matching' && progress.total > 0 ? Math.min(100, Math.floor(100 * progress.processed / progress.total)) : null;
          if (percent == null) bar.removeAttribute('value'); else bar.value = percent;
          var elapsed = Math.max(0, Number(data.elapsed_seconds || 0));
          queueStatus.querySelector('.sn-queue-timing').textContent = (percent == null ? '' : 'Zeilenprüfung: ' + percent + ' % · ') + 'Laufzeit: ' + Math.floor(elapsed / 60) + ' Min. ' + (elapsed % 60) + ' Sek.';
          var age = data.heartbeat_age_seconds;
          queueStatus.querySelector('.sn-queue-heartbeat').textContent = age == null ? 'Noch keine Fortschrittsmeldung des Workers.' : 'Letzte Fortschrittsmeldung vor ' + age + ' Sekunden.' + (age >= 30 ? ' Seit mindestens 30 Sekunden kein neuer Fortschritt gemeldet.' : '');
          var counts = progress && progress.counts || {};
          queueStatus.querySelector('.sn-queue-counts').hidden = !Object.keys(counts).length;
          queueStatus.querySelectorAll('[data-progress-count]').forEach(function (element) { element.textContent = counts[element.dataset.progressCount] || 0; });
          if (['completed', 'failed'].includes(data.status)) { window.location.reload(); return; }
          window.setTimeout(poll, 3000);
        }).catch(function () {
          var error = queueStatus.querySelector('.sn-queue-live-error');
          error.textContent = 'Live-Abfrage momentan nicht verfügbar. Der zuletzt gemeldete Fortschritt bleibt sichtbar; die Abfrage wird wiederholt.';
          error.hidden = false;
          window.setTimeout(poll, 10000);
        }).finally(function () { window.clearTimeout(timeout); });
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
    function companyOption(item) { var parts=item.textContent.split(' · ');return {id:item.value,name:parts.shift(),subline:item.dataset.companyMeta || parts.join(' · ')}; }
    customers.dataset.companyPickerReady='1'; customers.hidden=true; customers.parentElement.hidden=true;
    const companyPicker=WenzelCompanyPicker.mount({input:search,value:customers,label:'Unternehmen / Vorschläge',minLength:0,optionItem:companyOption,
      search:async function(q,signal){
        if(q.length<2)return Array.from(customers.options).filter(o=>o.value).map(companyOption);
        const response=await fetch('/system/settings/shippingnet-companies/search?q='+encodeURIComponent(q),{signal:signal,headers:{Accept:'application/json'}});
        if(!response.ok)throw Error();return (await response.json()).results||[];
      }
    });
    function updateCompanyOption(customer) {
      var id=String(customer.customer_id);
      var item=Array.from(customers.options).find(function (entry) {return entry.value===id;});
      if (!item) {item=option(customer.customer_name,id);customers.add(item);}
      item.textContent=customer.customer_name;
      item.dataset.companyMeta=[customer.number,[customer.fields.zip,customer.fields.city].filter(Boolean).join(' ')].filter(Boolean).join(' · ');
      companyPicker.refresh();
    }
    var comparison = box.closest('article').querySelector('.sn-comparison');
    var comparisonData = null;
    function showVatCheck(target) {
      var panel = comparison.querySelector('.sn-vat-check');
      var check = target && target.vat_check;
      panel.querySelector('.sn-vat-empty').hidden = !!check;
      panel.querySelector('.sn-vat-empty').textContent = target ? 'Keine gespeicherte UID-Prüfung vorhanden.' : 'Bitte ein Unternehmen zum Vergleich auswählen.';
      panel.querySelector('.sn-vat-result').hidden = !check;
      panel.querySelector('.sn-vat-status').textContent = check ? ({valid:'UID gültig',invalid:'UID ungültig',failed:'Prüfung nicht erfolgreich'}[check.status] || '') : '';
      panel.querySelectorAll('[data-vat-field]').forEach(function (element) {
        var key = element.dataset.vatField;
        var value = check ? check[key] : null;
        element.textContent = key.endsWith('_score') ? (value == null ? 'nicht prüfbar' : value + ' %') : (value || '—');
      });
      var normalizeUid = function (value) { return String(value || '').replace(/[^a-z0-9]/gi, '').toUpperCase(); };
      var importUid = comparison.querySelector('tr[data-field="uid_number"]').dataset.source;
      var mismatch = !!check && [importUid, target.fields.uid_number].some(function (uid) { return !!uid && normalizeUid(uid) !== normalizeUid(check.uid); });
      panel.querySelector('.sn-vat-uid-warning').hidden = !mismatch;
    }
    function showComparison(target, message) {
      comparison.dispatchEvent(new CustomEvent('sn:comparison-changed',{detail:{target:target}}));
      showVatCheck(target);
      var hint = comparison.querySelector('.sn-comparison-hint');
      hint.textContent = message || '';
      hint.hidden = !message;
      var link = comparison.querySelector('.sn-comparison-link');
      link.hidden = !target;
      if (target) link.href = '/system/customers/show?id=' + encodeURIComponent(target.customer_id);
      else link.removeAttribute('href');
      comparison.querySelectorAll('tr[data-field]').forEach(function (row) {
        var value = target ? String(target.fields[row.dataset.field] || '') : '';
        var normalize = function (text) { return ShippingnetFormat.key(text,row.dataset.field); };
        var displayed = target && target.display_fields ? target.display_fields[row.dataset.field] || '' : value;
        var different = !!target && normalize(row.querySelector('.sn-source-value').textContent.replace(/^—$/, '')) !== normalize(displayed);
        row.querySelector('.sn-local-value').textContent = (row.dataset.field==='country_code' ? ShippingnetFormat.country(displayed) : displayed) || '—';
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
    comparison.addEventListener('sn:field-adopted',function(event) {
      comparisonData=event.detail.comparison;
      if (!Array.from(customers.options).some(function(item) {return item.value===String(event.detail.customerId);})) customers.add(option(comparisonData.customer.customer_name,event.detail.customerId));
      customers.value=String(event.detail.customerId);
      updateCompanyOption(comparisonData.customer);
      addresses.replaceChildren(option('Hauptadresse',''));
      comparisonData.addresses.forEach(function(row) {addresses.add(option(row.label,row.address_id));});
      addresses.value=event.detail.addressId ? String(event.detail.addressId) : '';
      selectedComparison();
    });
    function loadComparison(customerId, addressId) {
      var current = ++addressSequence;
      if (addressController) addressController.abort();
      comparisonData = null;
      addresses.replaceChildren(option('Hauptadresse', ''));
      if (!customerId) { addresses.disabled = false; showComparison(null, 'Bitte ein Unternehmen zum Vergleich auswählen.'); return; }
      addresses.disabled = true;
      showComparison(null, 'WeConnect-Adresse wird geladen …');
      addressController = new AbortController();
      fetch('/system/settings/shippingnet-companies/comparison?customer_id=' + encodeURIComponent(customerId), {credentials:'same-origin', signal:addressController.signal})
        .then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
        .then(function (data) {
          if (current !== addressSequence) return;
          comparisonData = data;
          updateCompanyOption(data.customer);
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
