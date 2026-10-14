(function () {
  'use strict';
  function selectValue(select, value) {
    if (value !== '' && !Array.from(select.options).some(function (option) { return option.value === value; })) {
      select.add(new Option(value, value));
    }
    select.value = value;
  }
  function syncCustomName(select) {
    var row = select.closest('.js-ltl-position');
    var field = row && row.querySelector('.js-ltl-custom-name');
    if (!field) return;
    var code = String(select.value || '').trim().toLowerCase();
    var label = String(select.selectedOptions[0] ? select.selectedOptions[0].textContent : '').toLowerCase();
    var custom = ['custom', 'sonderformat', 'special', 'special_format'].indexOf(code) !== -1 || label.indexOf('sonderformat') !== -1;
    field.hidden = !custom;
    field.querySelector('input').disabled = !custom;
  }
  document.addEventListener('change', function (event) {
    if (event.target.matches('select[name$="[loading_unit_code]"]')) syncCustomName(event.target);
  });
  window.WenzelSpotOptions = {
    hydrate: function (root, countryOptions, loadingUnitOptions) {
      root.querySelectorAll('select.js-spot-lazy-options').forEach(function (select) {
        if (select.dataset.spotOptionsHydrated === '1') { return; }
        var value = String(select.dataset.selected || select.value || '');
        select.innerHTML = select.dataset.spotOptions === 'country' ? countryOptions : loadingUnitOptions;
        if (value !== '') { selectValue(select, value); }
        select.dataset.spotOptionsHydrated = '1';
      });
      root.querySelectorAll('select[name$="[loading_unit_code]"]').forEach(syncCustomName);
    },
    countryHtml: function (options, country) {
      var select = document.createElement('select');
      select.innerHTML = options;
      selectValue(select, String(country));
      Array.from(select.options).forEach(function (option) {
        option.toggleAttribute('selected', option.value === select.value);
      });
      return select.innerHTML;
    }
  };
}());
