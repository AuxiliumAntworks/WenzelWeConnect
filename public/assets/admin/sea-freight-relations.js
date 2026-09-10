(function () {
  'use strict';
  const root = document.querySelector('[data-sea-relations]');
  const template = document.querySelector('[data-sea-template]');
  const customsTemplate = document.querySelector('[data-sea-customs-template]');
  if (!root || !template) return;

  function renumber() {
    const cards = root.querySelectorAll('[data-sea-relation]');
    cards.forEach(function (card, index) {
      card.querySelector('[data-sea-number]').textContent = String(index + 1);
      card.querySelectorAll('[name]').forEach(function (field) {
        field.name = field.name.replace(/sea_relations\[[^\]]+\]/, 'sea_relations[' + index + ']');
      });
      card.querySelectorAll('[id^="sea-customs-"]').forEach(function (field) {
        const label = Array.from(card.querySelectorAll('label[for]')).find(label => label.htmlFor === field.id);
        field.id = 'sea-customs-' + (field.name.endsWith('[notes]') ? 'notes-' : '') + index;
        if (label) label.htmlFor = field.id;
      });
      card.querySelector('[data-sea-up]').disabled = index === 0;
      card.querySelector('[data-sea-down]').disabled = index === cards.length - 1;
    });
  }

  function append(source) {
    const box = document.createElement('div');
    box.innerHTML = source.innerHTML.replaceAll('__INDEX__', String(root.children.length)).trim();
    const card = box.firstElementChild;
    root.appendChild(card);
    renumber();
    card.querySelector('input:not([type=hidden])')?.focus();
  }

  document.addEventListener('change', function (event) {
    const select = event.target.closest('[data-sea-load-equipment]');
    if (!select || !root.contains(select)) return;
    const label = select.closest('[data-sea-relation]').querySelector('[data-sea-load-equipment-label]');
    const option = select.options[select.selectedIndex];
    if (label && option) label.value = option.getAttribute('data-label') || option.textContent || '';
  });

  document.addEventListener('click', function (event) {
    const button = event.target.closest('[data-sea-add],[data-sea-add-customs],[data-sea-up],[data-sea-down],[data-sea-duplicate],[data-sea-remove],[data-sea-preset],[data-sea-copy-customer-place]');
    if (!button) return;
    if (button.hasAttribute('data-sea-add')) { append(template); return; }
    if (button.hasAttribute('data-sea-add-customs')) { if (customsTemplate) append(customsTemplate); return; }
    if (button.hasAttribute('data-sea-preset')) {
      const scope = button.closest('[data-sea-cost-scope]');
      if (!scope || scope.closest('form') !== root.closest('form')) return;
      const preset = button.getAttribute('data-sea-preset');
      scope.querySelectorAll('[data-sea-extra]').forEach(function (field) {
        const assigned = field.getAttribute('data-sea-extra-preset') || 'none';
        if (assigned === preset || assigned === 'both') field.checked = true;
      });
      return;
    }
    const card = button.closest('[data-sea-relation]');
    if (!card || !root.contains(card)) return;
    if (button.hasAttribute('data-sea-up') || button.hasAttribute('data-sea-down')) {
      const upwards = button.hasAttribute('data-sea-up');
      const sibling = upwards ? card.previousElementSibling : card.nextElementSibling;
      if (!sibling) return;
      root.insertBefore(upwards ? card : sibling, upwards ? sibling : card);
      renumber();
      // Keep keyboard focus on the moved card even if its boundary button is now disabled.
      (button.disabled ? card.querySelector(upwards ? '[data-sea-down]' : '[data-sea-up]') : button).focus();
      return;
    }
    if (button.hasAttribute('data-sea-copy-customer-place')) {
      const target = button.getAttribute('data-sea-copy-customer-place');
      const picker = card.querySelector('[data-sea-customer-place-select="' + target + '"]');
      const place = picker ? picker.value : button.getAttribute('data-sea-place') || '';
      const field = card.querySelector('[name$="[' + target + '_place]"]');
      if (field && place) { field.value = place; field.dispatchEvent(new Event('input', {bubbles:true})); field.focus(); }
      return;
    }
    if (button.hasAttribute('data-sea-remove')) {
      if (root.children.length === 1) {
        // Keep one editable row, preserving its type and catalog hidden fields.
        card.querySelectorAll('input:not([type=checkbox]):not([type=hidden]),textarea').forEach(function (field) {
          if (!['1', '2', 'EUR'].includes(field.value)) field.value = '';
        });
        card.querySelectorAll('input[type=checkbox]').forEach(field => { field.checked = false; });
      } else { card.remove(); renumber(); }
      return;
    }
    if (button.hasAttribute('data-sea-duplicate')) {
      const clone = card.cloneNode(true);
      const targets = clone.querySelectorAll('input,select,textarea');
      card.querySelectorAll('input,select,textarea').forEach(function (source, index) {
        if (source.type === 'checkbox') targets[index].checked = source.checked;
        else targets[index].value = source.value;
      });
      root.insertBefore(clone, card.nextSibling);
      renumber();
      return;
    }

  });
  root.closest('form')?.addEventListener('submit', renumber);
  renumber();
})();
