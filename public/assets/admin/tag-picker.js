(function () {
  'use strict';

  function createChip(option) {
    var chip = document.createElement('span');
    chip.className = 'wc-tag-chip';
    chip.style.setProperty('--wc-tag-color', option.getAttribute('data-wc-tag-color') || '#667085');
    chip.textContent = option.getAttribute('data-wc-tag-name') || '';
    return chip;
  }

  function updatePicker(picker) {
    var inputs = Array.prototype.slice.call(picker.querySelectorAll('[data-wc-tag-picker-input]'));
    var selected = inputs.filter(function (input) { return input.checked; });
    var selection = picker.querySelector('[data-wc-tag-picker-selection]');
    var count = picker.querySelector('[data-wc-tag-picker-count]');
    var clear = picker.querySelector('[data-wc-tag-picker-clear]');
    var summary = picker.querySelector('summary');
    var maxChips = Math.max(1, parseInt(picker.getAttribute('data-max-chips') || '2', 10));

    if (selection) {
      selection.replaceChildren();
      if (!selected.length) {
        var placeholder = document.createElement('span');
        placeholder.className = 'wc-tag-picker__placeholder';
        placeholder.textContent = 'Alle Tags';
        selection.appendChild(placeholder);
      } else {
        selected.slice(0, maxChips).forEach(function (input) {
          selection.appendChild(createChip(input.closest('.wc-tag-picker__option')));
        });
        if (selected.length > maxChips) {
          var more = document.createElement('span');
          more.className = 'wc-tag-picker__more';
          more.textContent = '+' + (selected.length - maxChips);
          selection.appendChild(more);
        }
      }
    }

    if (count) {
      count.textContent = selected.length === 1 ? '1 ausgewählt' : selected.length + ' ausgewählt';
    }
    if (clear) {
      clear.disabled = selected.length === 0;
    }
    if (summary) {
      var names = selected.map(function (input) {
        return input.closest('.wc-tag-picker__option').getAttribute('data-wc-tag-name') || '';
      });
      summary.setAttribute('aria-label', selected.length ? 'Tags: ' + names.join(', ') : 'Tags: Alle Tags');
    }
    picker.classList.toggle('has-selection', selected.length > 0);
  }

  function initPicker(picker) {
    updatePicker(picker);

    picker.addEventListener('change', function (event) {
      if (event.target.matches('[data-wc-tag-picker-input]')) {
        updatePicker(picker);
      }
    });

    var clear = picker.querySelector('[data-wc-tag-picker-clear]');
    if (clear) {
      clear.addEventListener('click', function () {
        var selected = Array.prototype.slice.call(picker.querySelectorAll('[data-wc-tag-picker-input]:checked'));
        selected.forEach(function (input) { input.checked = false; });
        updatePicker(picker);
        if (selected.length) {
          selected[0].dispatchEvent(new Event('change', { bubbles: true }));
        }
      });
    }

    picker.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && picker.open) {
        picker.open = false;
        picker.querySelector('summary').focus();
      }
    });
  }

  var pickers = Array.prototype.slice.call(document.querySelectorAll('[data-wc-tag-picker]'));
  pickers.forEach(initPicker);

  document.addEventListener('pointerdown', function (event) {
    pickers.forEach(function (picker) {
      if (picker.open && !picker.contains(event.target)) {
        picker.open = false;
      }
    });
  });

  window.addEventListener('popstate', function () {
    pickers.forEach(updatePicker);
  });
}());
