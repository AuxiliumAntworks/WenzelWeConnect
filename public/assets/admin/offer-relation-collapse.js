(function () {
  'use strict';
  var sequence = 0;
  var bound = new WeakSet();
  var expanders = new WeakMap();
  // The view loads this asset after the saved cards, before binding their controls.
  // Keep only the first card in document order open; later additions start open.
  var initiallyCollapsed = new WeakSet(Array.from(document.querySelectorAll(
    '.js-spot-ltl-relation, .js-spot-ftl-relation'
  )).slice(1));
  // Match OfferFreightSpotService::decimalFloat for persisted and edited values.
  function decimal(value) {
    var normalized = String(value || '').replace(/[^0-9,.\-]/g, '');
    if (normalized.indexOf(',') !== -1) {
      normalized = normalized.lastIndexOf(',') > normalized.lastIndexOf('.')
        ? normalized.replace(/\./g, '').replace(/,/g, '.') : normalized.replace(/,/g, '');
    } else if (normalized.split('.').length > 2) {
      var last = normalized.lastIndexOf('.');
      normalized = normalized.slice(0, last).replace(/\./g, '') + normalized.slice(last);
    }
    return /^-?(?:\d+\.?\d*|\.\d+)$/.test(normalized) && Number.isFinite(Number(normalized)) ? Number(normalized) : 0;
  }
  window.WenzelRelationCollapse = {
    bind: function (relation) {
      if (bound.has(relation)) return;
      bound.add(relation);
      var head = relation.querySelector('.w-spot-relation-head');
      if (!head) return;
      relation.classList.add('w-collapsible-relation');
      relation.id = 'offer-relation-' + (++sequence);
      var button = head.querySelector('.js-toggle-relation');
      if (!button) {
        button = document.createElement('button');
        button.type = 'button';
      }
      button.className = 'js-toggle-relation w-relation-accordion-toggle';
      head.firstElementChild.prepend(button);
      button.setAttribute('aria-controls', Array.from(relation.children).filter(function (child) {
        return child !== head && !child.classList.contains('js-relation-page-break');
      }).map(function (child, index) {
        child.id = relation.id + '-content-' + index;
        return child.id;
      }).join(' '));
      var pageBreak = relation.querySelector('.js-relation-page-break');
      if (pageBreak) head.querySelector('.w-actions').prepend(pageBreak);
      var isFtl = relation.classList.contains('js-spot-ftl-relation');
      var summary = head.querySelector('.js-relation-route-summary');
      if (!summary) {
        summary = document.createElement(isFtl ? 'strong' : 'div');
        summary.className = (isFtl ? '' : 'w-small w-muted ') + 'js-relation-route-summary';
        head.firstElementChild.appendChild(summary);
      }
      var priceSummary = head.querySelector('.js-relation-price-summary');
      if (isFtl && !priceSummary) {
        priceSummary = document.createElement('div');
        priceSummary.className = 'w-small w-muted js-relation-price-summary';
        head.firstElementChild.appendChild(priceSummary);
      }
      function routeSide(side) {
        return ['zip', 'city'].map(function (field) {
          var input = relation.querySelector('[name$="[' + side + '_stops][0][' + field + ']"]') ||
            relation.querySelector('[name$="[' + side + '_' + field + ']"]');
          return input ? input.value.trim() : '';
        }).filter(Boolean).join(' ') || (side === 'sender' ? 'Absender offen' : 'Empfänger offen');
      }
      function updateSummary() {
        // Komplettladung „vice versa“: Doppelpfeil im Relationstitel (Nutzerentscheidung 11.11.2026).
        var viceVersa = isFtl && relation.querySelector('[name$="[vice_versa]"]');
        summary.textContent = routeSide('sender') + (viceVersa && viceVersa.checked ? ' ↔ ' : ' → ') + routeSide('recipient');
        if (priceSummary) {
          var total = 0;
          var hasPrice = false;
          relation.querySelectorAll('.js-ftl-position').forEach(function (position) {
            var price = position.querySelector('[name$="[price]"]');
            if (!price || !price.value.trim()) return;
            var quantity = position.querySelector('[name$="[quantity]"]');
            var count = decimal(quantity && quantity.value);
            total += decimal(price.value) * (count > 0 ? count : 1);
            hasPrice = true;
          });
          // Mautkosten je Relation zählen einmal zum Relationspreis (Nutzerauftrag 11.11.2026),
          // außer sie werden extra als „zzgl. Mautkosten“ ausgewiesen.
          var tollExtra = relation.querySelector('.js-ftl-toll-extra');
          var toll = tollExtra && tollExtra.checked ? 0 : decimal(relation.querySelector('.js-ftl-toll') && relation.querySelector('.js-ftl-toll').value);
          if (toll > 0) { total += toll; hasPrice = true; }
          priceSummary.textContent = 'Preis der Relation: ' + (hasPrice ? total.toLocaleString('de-DE', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' €' : '—');
        }
      }
      function expand(open, exclusive) {
        if (open && exclusive !== false) {
          var scope = relation.closest('form') || document;
          scope.querySelectorAll('.w-collapsible-relation:not(.is-relation-collapsed)').forEach(function (other) {
            if (other !== relation && expanders.has(other)) expanders.get(other)(false);
          });
        }
        relation.classList.toggle('is-relation-collapsed', !open);
        button.setAttribute('aria-expanded', String(open));
        var label = open ? 'Relation zuklappen' : 'Relation aufklappen';
        button.setAttribute('aria-label', label);
        button.setAttribute('title', label);
        button.innerHTML = '<span uk-icon="' + (open ? 'chevron-down' : 'chevron-right') + '" aria-hidden="true"></span>';
        updateSummary();
        if (open && window.UIkit && window.UIkit.update) window.UIkit.update(relation);
      }
      expanders.set(relation, expand);
      // New relations and duplicates always start open, even when copied from a closed card.
      expand(!initiallyCollapsed.has(relation));
      button.addEventListener('click', function (event) {
        // Replacing the icon detaches the click target before it reaches the head.
        // Do not let the same click toggle the relation a second time there.
        event.stopPropagation();
        expand(button.getAttribute('aria-expanded') !== 'true');
      });
      head.addEventListener('click', function (event) {
        if (event.target.closest('.w-actions, .js-toggle-relation')) return;
        button.click();
      });
      relation.addEventListener('input', updateSummary);
      relation.addEventListener('change', updateSummary);
      // Position buttons add/remove rows before this listener runs.
      if (isFtl) relation.addEventListener('click', updateSummary);
      // Browser validation must be able to focus fields in a closed relation.
      // Native validation checks every field before focusing the first invalid one.
      // Keep all invalid cards visible during that pass so focus is never hidden.
      relation.addEventListener('invalid', function () { expand(true, false); }, true);
    }
  };
})();
