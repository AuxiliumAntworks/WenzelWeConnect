(function (root) {
  'use strict';
  root.WenzelLtlPricing = {
    update: function (relation, number, format) {
      if (!relation) return;
      const mode = relation.querySelector('.js-ltl-price-mode');
      const totalInput = relation.querySelector('.js-ltl-total-price');
      const summary = relation.querySelector('.js-ltl-price-summary');
      const rows = [...relation.querySelectorAll('.js-ltl-position')];
      const quantity = row => {
        const value = number(row.querySelector('[name$="[quantity]"]')?.value);
        return value > 0 ? value : 1;
      };
      const totalQuantity = rows.reduce((sum, row) => sum + quantity(row), 0);
      const useTotal = mode?.value === 'total';
      const total = number(totalInput?.value);
      const hasTotal = String(totalInput?.value || '').trim() !== '';
      const unit = totalQuantity > 0 ? total / totalQuantity : 0;
      rows.forEach(row => {
        const price = row.querySelector('.js-spot-unit-price');
        const upTo = !!row.querySelector('.js-ltl-price-up-to')?.checked;
        const basis = row.querySelector('.js-ltl-price-basis');
        if (basis) basis.textContent = upTo ? 'Pauschalpreis bis zur angegebenen Menge.' : 'Preis je Lademittel.';
        if (!price) return;
        price.setAttribute('aria-label', upTo ? 'Pauschalpreis bis zur angegebenen Menge' : 'Preis je Lademittel');
        price.readOnly = !!useTotal;
        if (useTotal) price.value = hasTotal ? format(unit * (upTo ? quantity(row) : 1)) : '';
      });
      if (totalInput) totalInput.disabled = !useTotal;
      if (summary) summary.textContent = useTotal
        ? 'Gesamtmenge: ' + format(totalQuantity) + ' · Der Gesamtpreis wird nach Menge verteilt; Pauschalpreise gelten bis zur angegebenen Menge.'
        : 'Preis je Lademittel; mit „Preis bis x Lademittel“ gilt der eingegebene Preis pauschal bis zur angegebenen Menge.';
    }
  };
})(window);
