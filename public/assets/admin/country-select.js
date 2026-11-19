(function () {
  'use strict';

  function norm(value) {
    return String(value || '')
      .toLowerCase()
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .trim();
  }

  var nextId = 0;
  function enhanceCountrySelect(select) {
    if (!select || select.multiple || select.dataset.countryEnhanced === '1') return;
    select.dataset.countryEnhanced = '1';
    var labels = Array.from(select.labels || []);
    var wrapper = document.createElement('div');
    wrapper.className = 'w-country-combobox';
    var input = document.createElement('input');
    input.type = 'search';
    input.className = 'uk-input w-country-combobox-input';
    input.autocomplete = 'off';
    input.placeholder = select.dataset.searchPlaceholder || 'Land suchen ...';
    input.id = (select.id || 'country-picker-' + (++nextId)) + '-search';
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('aria-label', select.getAttribute('aria-label') || labels.map(function(label) { var copy = label.cloneNode(true); copy.querySelectorAll('select,input,button').forEach(function(node) { node.remove(); }); return copy.textContent.trim(); }).join(' ') || 'Land');
    if (select.hasAttribute('form')) input.setAttribute('form', select.getAttribute('form'));
    if (select.hasAttribute('aria-describedby')) input.setAttribute('aria-describedby', select.getAttribute('aria-describedby'));
    var list = document.createElement('div');
    list.className = 'w-country-combobox-list';
    list.id = input.id + '-options';
    list.setAttribute('role', 'listbox');
    input.setAttribute('aria-controls', list.id);
    list.hidden = true;
    select.parentNode.insertBefore(wrapper, select);
    wrapper.append(select, input, list);
    select.classList.add('w-country-original-select');
    select.tabIndex = -1;
    select.setAttribute('aria-hidden', 'true');
    labels.forEach(function(label) { if (label.htmlFor === select.id) label.htmlFor = input.id; });
    var active = -1;
    var blurTimer;
    function close() {
      list.hidden = true;
      input.setAttribute('aria-expanded', 'false');
      input.removeAttribute('aria-activedescendant');
      active = -1;
    }
    function currentLabel() {
      var opt = select.options[select.selectedIndex];
      return opt && opt.value !== '' ? opt.textContent : '';
    }
    function syncInput() {
      input.value = currentLabel();
      input.disabled = select.disabled;
      input.required = select.required;
      input.setCustomValidity('');
      close();
    }
    function positionList() {
      if (list.hidden) return;
      list.style.transform = '';
      var rect = list.getBoundingClientRect();
      var shift = Math.max(16 - rect.left, Math.min(0, document.documentElement.clientWidth - 16 - rect.right));
      list.style.transform = 'translateX(' + shift + 'px)';
    }
    function renderList(query) {
      if (select.disabled) return;
      var q = norm(query);
      var matches = Array.from(select.options).filter(function(opt) {
        return !opt.disabled && !opt.closest('optgroup[disabled]') && (!q || norm(opt.textContent).includes(q) || norm(opt.value).includes(q));
      });
      list.replaceChildren();
      active = -1;
      input.removeAttribute('aria-activedescendant');
      if (!matches.length) {
        var empty = document.createElement('div');
        empty.className = 'w-country-combobox-empty';
        empty.textContent = select.dataset.emptyText || 'Kein Land gefunden';
        list.appendChild(empty);
      }
      matches.forEach(function(opt, index) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.tabIndex = -1;
        btn.id = list.id + '-' + index;
        btn.setAttribute('role', 'option');
        btn.setAttribute('aria-selected', String(opt.value === select.value));
        btn.className = 'w-country-combobox-option' + (opt.value === select.value ? ' is-selected' : '');
        btn.textContent = opt.textContent;
        btn.addEventListener('mousedown', function(event) { event.preventDefault(); });
        btn.addEventListener('click', function(event) {
          event.preventDefault();
          if (select.disabled || opt.disabled) return;
          select.value = opt.value;
          select.dispatchEvent(new Event('input', {bubbles:true}));
          select.dispatchEvent(new Event('change', {bubbles:true}));
          syncInput();
        });
        list.appendChild(btn);
      });
      list.hidden = false;
      input.setAttribute('aria-expanded', 'true');
      positionList();
    }
    window.addEventListener('resize', positionList);
    input.addEventListener('focus', function() {
      window.clearTimeout(blurTimer);
      input.select();
      renderList('');
    });
    input.addEventListener('click', function() {
      // Selection and Escape close the list while the input keeps focus.
      if (list.hidden) renderList('');
    });
    input.addEventListener('input', function() {
      input.setCustomValidity(input.value === currentLabel() ? '' : (select.dataset.invalidText || 'Bitte ein Land aus der Liste auswählen.'));
      renderList(input.value);
    });
    input.addEventListener('keydown', function(event) {
      if (event.key === 'Escape') { event.preventDefault(); syncInput(); }
      if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        if (list.hidden) renderList('');
        var buttons = Array.from(list.querySelectorAll('button'));
        if (!buttons.length) return;
        active = (active + (event.key === 'ArrowDown' ? 1 : -1) + buttons.length) % buttons.length;
        buttons.forEach(function(btn, index) { btn.classList.toggle('is-active', index === active); });
        input.setAttribute('aria-activedescendant', buttons[active].id);
        buttons[active].scrollIntoView({block:'nearest'});
      }
      if (event.key === 'Enter' && !list.hidden) {
        event.preventDefault();
        var options = list.querySelectorAll('button');
        if (active >= 0 || options.length === 1) options[Math.max(0, active)].click();
      }
    });
    input.addEventListener('blur', function() {
      window.clearTimeout(blurTimer);
      blurTimer = window.setTimeout(syncInput, 140);
    });
    select.addEventListener('change', syncInput);
    select.addEventListener('invalid', function(event) { event.preventDefault(); input.focus(); });
    if (select.form) select.form.addEventListener('reset', function() { window.setTimeout(syncInput, 0); });
    new MutationObserver(syncInput).observe(select, {childList:true, subtree:true, characterData:true, attributes:true, attributeFilter:['disabled','required','selected','value','label']});
    syncInput();
  }

  function enhanceCountryCheckboxFilter(wrapper) {
    if (!wrapper || wrapper.dataset.countryFilterEnhanced === '1') return;
    wrapper.dataset.countryFilterEnhanced = '1';

    var input = wrapper.querySelector('.w-country-filter-input');
    var grid = wrapper.querySelector('.w-country-checkbox-grid');
    if (!input || !grid) return;

    var hint = document.createElement('div');
    hint.className = 'w-country-filter-count w-small w-muted';
    input.insertAdjacentElement('afterend', hint);

    function labels() {
      return Array.prototype.slice.call(grid.querySelectorAll('label'));
    }

    function update() {
      var q = norm(input.value);
      var visible = 0;
      labels().forEach(function (label) {
        var match = !q || norm(label.textContent || '').indexOf(q) !== -1;
        label.style.display = match ? '' : 'none';
        if (match) visible += 1;
      });
      hint.textContent = q ? (visible + ' Länder gefunden') : 'Tippen, um Länder schnell zu filtern.';
    }

    var euButton = wrapper.querySelector('[data-country-select-eu]');
    if (euButton) {
      // EU member states, verified 2026-10-19 against european-union.europa.eu.
      var euCountries = new Set('AT BE BG HR CY CZ DK EE FI FR DE GR HU IE IT LV LT LU MT NL PL PT RO SK SI ES SE'.split(' '));
      euButton.addEventListener('click', function () {
        grid.querySelectorAll('input[type="checkbox"]').forEach(function (checkbox) {
          // Include filtered-out countries; preserve other selections and disabled fields.
          if (!checkbox.checked && !checkbox.matches(':disabled') && euCountries.has(checkbox.value.toUpperCase())) {
            checkbox.checked = true;
            checkbox.dispatchEvent(new Event('input', {bubbles: true}));
            checkbox.dispatchEvent(new Event('change', {bubbles: true}));
          }
        });
      });
    }

    input.addEventListener('input', update);
    update();
  }

  function init(root) {
    root = root || document;
    var selects = Array.from(root.querySelectorAll('select'));
    if (root.matches && root.matches('select')) selects.unshift(root);
    selects.filter(function(select) {
      return select.matches('.js-country-select, [data-country-select="1"]') ||
        [select.name, select.id].some(function(value) { return /(?:^|[_\[-])country(?:_code)?(?:$|\])/.test(value); });
    }).forEach(enhanceCountrySelect);
    root.querySelectorAll('.js-country-checkbox-filter').forEach(enhanceCountryCheckboxFilter);
  }

  document.addEventListener('DOMContentLoaded', function () {
    init(document);
    var observer = new MutationObserver(function (mutations) {
      mutations.forEach(function (mutation) {
        mutation.addedNodes.forEach(function (node) {
          if (node.nodeType === 1) init(node);
        });
      });
    });
    observer.observe(document.body, { childList: true, subtree: true });
  });
})();
