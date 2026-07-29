(function () {
  'use strict';

  var pickerCounter = 0;

  function update(picker) {
    var input = picker.querySelector('.wc-file-picker__input');
    var output = picker.querySelector('.wc-file-picker__name');
    if (!input || !output) return;

    var files = Array.prototype.slice.call(input.files || []);
    var names = files.map(function (file) { return file.name; });
    output.textContent = files.length === 0
      ? (picker.dataset.emptyLabel || 'Dateien hier ablegen oder auswählen')
      : (files.length === 1 ? names[0] : files.length + ' Dateien ausgewählt');
    output.title = names.join('\n');
    picker.dataset.hasFiles = files.length > 0 ? '1' : '0';
  }

  function bind(picker) {
    if (!picker || picker.dataset.wcFilePickerReady === '1') return;
    var input = picker.querySelector('input[type="file"]');
    if (!input) return;
    input.classList.add('wc-file-picker__input');
    picker.dataset.wcFilePickerReady = '1';
    input.addEventListener('change', function () { update(picker); });
    ['dragenter', 'dragover'].forEach(function (eventName) {
      picker.addEventListener(eventName, function (event) {
        event.preventDefault();
        if (input.disabled) return;
        if (event.dataTransfer) event.dataTransfer.dropEffect = 'copy';
        picker.classList.add('is-drag-over');
      });
    });
    ['dragleave', 'drop'].forEach(function (eventName) {
      picker.addEventListener(eventName, function (event) {
        event.preventDefault();
        if (eventName === 'dragleave' && event.relatedTarget && picker.contains(event.relatedTarget)) return;
        picker.classList.remove('is-drag-over');
      });
    });
    picker.addEventListener('drop', function (event) {
      if (input.disabled || !event.dataTransfer || !event.dataTransfer.files.length) return;
      var droppedFiles = event.dataTransfer.files;
      if (!input.multiple && droppedFiles.length > 1 && window.DataTransfer) {
        var singleFile = new DataTransfer();
        singleFile.items.add(droppedFiles[0]);
        droppedFiles = singleFile.files;
      }
      try {
        input.files = droppedFiles;
        input.dispatchEvent(new Event('change', { bubbles: true }));
      } catch (error) {
        input.click();
      }
    });
    update(picker);
  }

  function enhance(input) {
    if (!input) return;
    var existing = input.closest('[data-wc-file-picker]');
    if (existing) {
      bind(existing);
      return;
    }

    pickerCounter += 1;
    if (!input.id) input.id = 'wc-file-picker-input-' + pickerCounter;
    var multiple = input.multiple;
    var buttonLabel = input.dataset.fileButtonLabel || (multiple ? 'Dateien auswählen' : 'Datei auswählen');
    var emptyLabel = input.dataset.fileEmptyLabel || (multiple ? 'Dateien hier ablegen oder auswählen' : 'Datei hier ablegen oder auswählen');

    var picker = document.createElement('div');
    picker.className = 'wc-file-picker';
    picker.dataset.wcFilePicker = '';
    picker.dataset.emptyLabel = emptyLabel;

    var button = document.createElement('label');
    button.className = 'wc-button wc-button--secondary wc-file-picker__button';
    button.htmlFor = input.id;
    button.innerHTML = '<span aria-hidden="true" uk-icon="folder"></span><span></span>';
    button.lastElementChild.textContent = buttonLabel;

    var output = document.createElement('span');
    output.className = 'wc-file-picker__name';
    output.setAttribute('aria-live', 'polite');
    output.textContent = emptyLabel;

    input.parentNode.insertBefore(picker, input);
    picker.appendChild(input);
    picker.appendChild(button);
    picker.appendChild(output);
    bind(picker);
  }

  function inputsIn(root) {
    var inputs = [];
    if (root && root.matches && root.matches('input[type="file"]')) inputs.push(root);
    if (root && root.querySelectorAll) {
      inputs = inputs.concat(Array.prototype.slice.call(root.querySelectorAll('input[type="file"]')));
    }
    return inputs;
  }

  function init(root) {
    inputsIn(root || document).forEach(enhance);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { init(document); });
  } else {
    init(document);
  }

  if (window.MutationObserver) {
    var observer = new MutationObserver(function (mutations) {
      mutations.forEach(function (mutation) {
        Array.prototype.forEach.call(mutation.addedNodes || [], function (node) {
          if (node.nodeType === 1) init(node);
        });
      });
    });
    var observe = function () {
      if (document.body) observer.observe(document.body, { childList: true, subtree: true });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', observe);
    else observe();
  }

  window.WcFilePicker = { init: init, update: update, enhance: enhance };
})();
