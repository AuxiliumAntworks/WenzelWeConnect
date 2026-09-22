(function () {
  'use strict';
  function address(target) {
    if (!target) return '—';
    if (target.address_display !== undefined) return target.address_display || '—';
    var fields = target.fields || {};
    return [fields.street, [fields.zip, fields.city].filter(Boolean).join(' ')+(fields.country_code ? ',' : ''), ShippingnetFormat.country(fields.country_code)].filter(Boolean).join('\n') || '—';
  }
  document.querySelectorAll('.sn-comparison').forEach(function (comparison) {
    function update(target) {
      var cell = comparison.querySelector('.sn-formatted-local');
      if (cell) cell.textContent = address(target);
      var live = comparison.querySelector('[data-vies-local="address"]');
      if (live) live.textContent = address(target);
    }
    comparison.addEventListener('sn:comparison-changed', function (event) { update(event.detail.target); });
    comparison.addEventListener('sn:field-adopted', function (event) {
      var data = event.detail;
      update(data.addressId ? data.comparison.addresses.find(function (item) { return item.address_id === data.addressId; }) : data.comparison.customer);
    });
  });
  // One registry request at a time; off-screen rows do not delay the page.
  var pending = Promise.resolve();
  document.querySelectorAll('.sn-vies-live').forEach(function (panel) {
    var comparison = panel.closest('.sn-comparison');
    var button = panel.querySelector('.sn-vies-retry');
    var status = panel.querySelector('.sn-vies-status');
    var started = false;
    function markDifferences() {
      panel.querySelectorAll('[data-vies-result]').forEach(function (cell) {
        var key=cell.dataset.viesResult;
        var source=cell.closest('tr') && cell.closest('tr').querySelector(key==='legal_name' ? '.sn-local-value' : '.sn-source-value');
        var value=cell.dataset.registryValue || '';
        cell.classList.toggle('sn-vies-different', !!(value && source && source.textContent.trim()!=='' && source.textContent.trim()!=='—' && ShippingnetFormat.key(source.textContent,key)!==ShippingnetFormat.key(value,key)));
      });
    }
    comparison.addEventListener('sn:comparison-changed', function () { queueMicrotask(markDifferences); });
    comparison.addEventListener('sn:field-adopted', function () { queueMicrotask(markDifferences); });
    function check() {
      if (button.disabled) return;
      started = true;
      button.disabled = true;
      status.textContent = 'VIES-Prüfung wartet …';
      panel.querySelectorAll('[data-vies-result]').forEach(function (cell) { cell.textContent = '—'; cell.dataset.registryValue=''; cell.classList.remove('sn-vies-different'); });
      var note = panel.querySelector('.sn-vies-address-note');
      if (note) note.textContent = '';
      pending = pending.then(async function () {
        var controller = new AbortController();
        var timeout = window.setTimeout(function () { controller.abort(); }, 25000);
        try {
          status.textContent = 'Import-UID wird in VIES geprüft …';
          var body = new URLSearchParams();
          comparison.querySelectorAll('.sn-adopt-token input').forEach(function (input) { body.set(input.name, input.value); });
          body.set('job_id', comparison.dataset.sourceJob);
          body.set('run_id', comparison.dataset.sourceRun);
          body.set('line', comparison.dataset.sourceLine);
          var response = await fetch('/system/settings/shippingnet-companies/vies', {method:'POST', credentials:'same-origin', cache:'no-store', body:body, signal:controller.signal});
          var data = await response.json();
          if (!response.ok) throw new Error();
          status.textContent = (data.ok ? (data.valid ? 'UID gültig. ' : 'UID ungültig. ') : 'Prüfung nicht möglich. ') + (data.message || '') + (data.checked_at ? ' Abfrage: ' + new Date(data.checked_at).toLocaleString('de-AT') : '');
          panel.querySelectorAll('[data-vies-result]').forEach(function (cell) {
            var key = cell.dataset.viesResult;
            var value = key === 'uid_number' ? data.uid : (key === 'legal_name' ? data.name : (key === 'address' ? data.address_display || data.address : (data.address_fields || {})[key]));
            var available = !!value && (key === 'uid_number' || (data.ok && data.valid));
            cell.textContent = available ? (key==='country_code' ? ShippingnetFormat.country(value) : value) : (data.ok && data.valid ? 'Nicht bereitgestellt' : 'Nicht verfügbar');
            cell.dataset.registryValue=available ? value : '';
          });
          markDifferences();
          if (note) note.textContent = data.address_format_error || (data.address_country ? 'Erkanntes VIES-Adressland: ' + ShippingnetFormat.country(data.address_country) : 'Kein eindeutiges Land in der VIES-Adresse.');
        } catch (error) {
          status.textContent = 'VIES-Prüfung nicht möglich. Bitte erneut versuchen.';
          panel.querySelectorAll('[data-vies-result]').forEach(function (cell) { cell.textContent = 'Nicht verfügbar'; });
        } finally {
          window.clearTimeout(timeout);
          button.disabled = false;
        }
      });
    }
    comparison.addEventListener('sn:comparison-changed', function (event) {
      var fields = event.detail.target ? event.detail.target.fields : {};
      panel.querySelectorAll('[data-vies-local]').forEach(function (cell) {
        var key = cell.dataset.viesLocal;
        cell.textContent = (key === 'address' ? address(event.detail.target) : fields[key]) || '—';
      });
    });
    button.addEventListener('click', check);
    if ('IntersectionObserver' in window) {
      var observer = new IntersectionObserver(function (entries) {
        if (entries.some(function (entry) { return entry.isIntersecting; })) {
          observer.disconnect();
          if (!started) check();
        }
      });
      observer.observe(panel);
    } else check();
  });
}());
