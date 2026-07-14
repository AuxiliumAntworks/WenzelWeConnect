(function () {
  'use strict';

  var openDropdown = null;

  function enabledOptions(select) {
    return Array.prototype.filter.call(select.options, function (option) {
      return !option.disabled && !option.hidden;
    });
  }

  function close(dropdown, focusTrigger) {
    if (!dropdown) return;
    var trigger = dropdown.querySelector('.wc-dropdown__trigger');
    var list = dropdown.querySelector('.wc-dropdown__list');
    dropdown.classList.remove('is-open');
    trigger.setAttribute('aria-expanded', 'false');
    list.hidden = true;
    if (openDropdown === dropdown) openDropdown = null;
    if (focusTrigger) trigger.focus();
  }

  function sync(dropdown) {
    var select = dropdown.querySelector('.wc-dropdown__native');
    var value = dropdown.querySelector('.wc-dropdown__value');
    var options = dropdown.querySelectorAll('.wc-dropdown__option');
    var selected = select.options[select.selectedIndex];
    value.textContent = selected ? selected.textContent : '';
    Array.prototype.forEach.call(options, function (option) {
      var isSelected = option.dataset.value === select.value;
      option.setAttribute('aria-selected', isSelected ? 'true' : 'false');
      option.classList.remove('is-active');
    });
  }

  function activate(dropdown, index) {
    var options = dropdown.querySelectorAll('.wc-dropdown__option');
    if (!options.length) return;
    index = Math.max(0, Math.min(options.length - 1, index));
    Array.prototype.forEach.call(options, function (option, optionIndex) {
      option.classList.toggle('is-active', optionIndex === index);
    });
    options[index].scrollIntoView({ block: 'nearest' });
  }

  function activeIndex(dropdown) {
    var options = Array.prototype.slice.call(dropdown.querySelectorAll('.wc-dropdown__option'));
    var active = options.findIndex(function (option) { return option.classList.contains('is-active'); });
    if (active >= 0) return active;
    var selected = options.findIndex(function (option) { return option.getAttribute('aria-selected') === 'true'; });
    return selected >= 0 ? selected : 0;
  }

  function choose(dropdown, index) {
    var select = dropdown.querySelector('.wc-dropdown__native');
    var options = dropdown.querySelectorAll('.wc-dropdown__option');
    if (!options[index]) return;
    select.value = options[index].dataset.value;
    select.dispatchEvent(new Event('change', { bubbles: true }));
    sync(dropdown);
    close(dropdown, true);
  }

  function open(dropdown) {
    if (openDropdown && openDropdown !== dropdown) close(openDropdown, false);
    var trigger = dropdown.querySelector('.wc-dropdown__trigger');
    var list = dropdown.querySelector('.wc-dropdown__list');
    dropdown.classList.add('is-open');
    trigger.setAttribute('aria-expanded', 'true');
    list.hidden = false;
    openDropdown = dropdown;
    activate(dropdown, activeIndex(dropdown));
  }

  function initDropdown(dropdown, index) {
    if (dropdown.dataset.wcDropdownReady === '1') return;
    var select = dropdown.querySelector('.wc-dropdown__native');
    var trigger = dropdown.querySelector('.wc-dropdown__trigger');
    var list = dropdown.querySelector('.wc-dropdown__list');
    if (!select || !trigger || !list) return;

    dropdown.dataset.wcDropdownReady = '1';
    list.id = list.id || 'wc-dropdown-list-' + index;
    trigger.setAttribute('aria-controls', list.id);
    enabledOptions(select).forEach(function (nativeOption) {
      var option = document.createElement('button');
      option.type = 'button';
      option.className = 'wc-dropdown__option';
      option.dataset.value = nativeOption.value;
      option.setAttribute('role', 'option');
      option.textContent = nativeOption.textContent;
      option.addEventListener('click', function () {
        var optionIndex = Array.prototype.indexOf.call(list.children, option);
        choose(dropdown, optionIndex);
      });
      list.appendChild(option);
    });

    select.classList.add('is-enhanced');
    trigger.hidden = false;
    select.addEventListener('change', function () { sync(dropdown); });
    trigger.addEventListener('click', function () {
      dropdown.classList.contains('is-open') ? close(dropdown, false) : open(dropdown);
    });
    trigger.addEventListener('keydown', function (event) {
      var key = event.key;
      var indexNow = activeIndex(dropdown);
      if (key === 'ArrowDown' || key === 'ArrowUp' || key === 'Home' || key === 'End') {
        event.preventDefault();
        if (!dropdown.classList.contains('is-open')) open(dropdown);
        if (key === 'ArrowDown') activate(dropdown, indexNow + 1);
        if (key === 'ArrowUp') activate(dropdown, indexNow - 1);
        if (key === 'Home') activate(dropdown, 0);
        if (key === 'End') activate(dropdown, list.children.length - 1);
      } else if ((key === 'Enter' || key === ' ') && dropdown.classList.contains('is-open')) {
        event.preventDefault();
        choose(dropdown, activeIndex(dropdown));
      } else if (key === 'Escape' && dropdown.classList.contains('is-open')) {
        event.preventDefault();
        close(dropdown, true);
      }
    });
    var form = select.closest('form');
    if (form) form.addEventListener('reset', function () { window.setTimeout(function () { sync(dropdown); }, 0); });
    sync(dropdown);
  }

  function init(root) {
    Array.prototype.forEach.call((root || document).querySelectorAll('[data-wc-dropdown]'), initDropdown);
  }

  document.addEventListener('click', function (event) {
    if (openDropdown && !openDropdown.contains(event.target)) close(openDropdown, false);
  });
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { init(document); });
  } else {
    init(document);
  }
  window.WcDropdown = { init: init, close: close };
})();
