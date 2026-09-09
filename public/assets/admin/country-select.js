(function () {
  'use strict';

  function norm(value) {
    return String(value || '')
      .toLowerCase()
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .trim();
  }

  function enhanceCountrySelect(select) {
    if (!select || select.dataset.countryEnhanced === '1') return;
    select.dataset.countryEnhanced = '1';

    var wrapper = document.createElement('div');
    wrapper.className = 'w-country-combobox';

    var input = document.createElement('input');
    input.type = 'search';
    input.className = 'uk-input w-country-combobox-input';
    input.autocomplete = 'off';
    input.placeholder = 'Land suchen ...';

    var list = document.createElement('div');
    list.className = 'w-country-combobox-list';
    list.hidden = true;

    select.parentNode.insertBefore(wrapper, select);
    wrapper.appendChild(select);
    wrapper.appendChild(input);
    wrapper.appendChild(list);
    select.classList.add('w-country-original-select');

    var options = Array.prototype.map.call(select.options, function (opt) {
      return { value: opt.value, label: opt.textContent || opt.innerText || opt.value, disabled: opt.disabled };
    });

    function currentLabel() {
      var opt = select.options[select.selectedIndex];
      return opt ? (opt.textContent || opt.innerText || opt.value) : '';
    }

    function syncInput() {
      input.value = currentLabel();
    }

    function positionList() {
      if (list.hidden) return;
      list.style.transform = '';
      var rect = list.getBoundingClientRect();
      var viewportWidth = document.documentElement.clientWidth;
      var shift = Math.max(16 - rect.left, Math.min(0, viewportWidth - 16 - rect.right));
      list.style.transform = 'translateX(' + shift + 'px)';
    }

    function renderList(query) {
      var q = norm(query);
      var matches = options.filter(function (item) {
        if (item.disabled) return false;
        return !q || norm(item.label).indexOf(q) !== -1 || norm(item.value).indexOf(q) !== -1;
      });

      list.innerHTML = '';
      if (!matches.length) {
        var empty = document.createElement('div');
        empty.className = 'w-country-combobox-empty';
        empty.textContent = 'Kein Land gefunden';
        list.appendChild(empty);
      } else {
        matches.forEach(function (item) {
          var btn = document.createElement('button');
          btn.type = 'button';
          btn.className = 'w-country-combobox-option' + (item.value === select.value ? ' is-selected' : '');
          btn.textContent = item.label;
          btn.addEventListener('mousedown', function (event) {
            event.preventDefault();
            select.value = item.value;
            select.dispatchEvent(new Event('change', { bubbles: true }));
            syncInput();
            list.hidden = true;
          });
          list.appendChild(btn);
        });
      }
      list.hidden = false;
      positionList();
    }

    window.addEventListener('resize', positionList);

    input.addEventListener('focus', function () {
      input.select();
      renderList('');
    });
    input.addEventListener('input', function () {
      renderList(input.value);
    });
    input.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') {
        list.hidden = true;
        syncInput();
      }
    });
    input.addEventListener('blur', function () {
      window.setTimeout(function () {
        list.hidden = true;
        syncInput();
      }, 140);
    });
    select.addEventListener('change', syncInput);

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

    input.addEventListener('input', update);
    update();
  }

  function init(root) {
    root = root || document;
    root.querySelectorAll('select.js-country-select, select[data-country-select="1"]').forEach(enhanceCountrySelect);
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
