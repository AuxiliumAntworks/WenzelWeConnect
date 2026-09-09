(function () {
  'use strict';
  function selectValue(select, value) {
    if (value !== '' && !Array.from(select.options).some(function (option) { return option.value === value; })) {
      select.add(new Option(value, value));
    }
    select.value = value;
  }
  window.WenzelSpotOptions = {
    hydrate: function (root, countryOptions, loadingUnitOptions) {
      root.querySelectorAll('select.js-spot-lazy-options').forEach(function (select) {
        if (select.dataset.spotOptionsHydrated === '1') { return; }
        var value = String(select.dataset.selected || select.value || '');
        select.innerHTML = select.dataset.spotOptions === 'country' ? countryOptions : loadingUnitOptions;
        if (value !== '') { selectValue(select, value); }
        select.dataset.spotOptionsHydrated = '1';
      });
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
