(function () {
  'use strict';
  const form = document.querySelector('[data-ai-settings]');
  if (!form) return;
  const panels = Array.from(form.querySelectorAll('[data-ai-recognition]'));
  const tabs = Array.from(form.querySelectorAll('[data-ai-recognition-tab]'));
  const current = form.querySelector('[name="ui_recognition"]');
  const nav = form.querySelector('[data-ai-recognition-nav]');
  function selectRecognition(id, updateUrl) {
    if (!panels.some(panel => panel.dataset.aiRecognition === id)) return;
    panels.forEach(panel => {
      panel.hidden = panel.dataset.aiRecognition !== id;
      panel.setAttribute('role', 'tabpanel');
      panel.setAttribute('aria-labelledby', 'ai-tab-' + panel.dataset.aiRecognition);
    });
    tabs.forEach(tab => {
      const selected = tab.dataset.aiRecognitionTab === id;
      tab.setAttribute('aria-selected', String(selected));
      tab.tabIndex = selected ? 0 : -1;
    });
    current.value = id;
    if (updateUrl) window.history.replaceState(null, '', '#ai-recognition-' + id);
  }
  nav.setAttribute('role', 'tablist');
  tabs.forEach((tab, index) => {
    tab.setAttribute('role', 'tab');
    tab.setAttribute('aria-controls', 'ai-recognition-' + tab.dataset.aiRecognitionTab);
    tab.addEventListener('click', event => {
      event.preventDefault();
      selectRecognition(tab.dataset.aiRecognitionTab, true);
    });
    tab.addEventListener('keydown', event => {
      let next;
      if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
      if (event.key === 'ArrowLeft') next = (index + tabs.length - 1) % tabs.length;
      if (event.key === 'Home') next = 0;
      if (event.key === 'End') next = tabs.length - 1;
      if (next === undefined) return;
      event.preventDefault();
      selectRecognition(tabs[next].dataset.aiRecognitionTab, true);
      tabs[next].focus();
    });
  });
  function followHash() {
    const id = location.hash.replace(/^#ai-recognition-/, '');
    if (panels.some(panel => panel.dataset.aiRecognition === id)) selectRecognition(id, false);
  }
  selectRecognition(current.value, false);
  followHash();
  window.addEventListener('hashchange', followHash);
  // Native validation must be able to focus fields in collapsed options or another tab.
  form.addEventListener('invalid', event => {
    const panel = event.target.closest('[data-ai-recognition]');
    if (panel) selectRecognition(panel.dataset.aiRecognition, true);
    for (let parent = event.target.parentElement; parent && parent !== form; parent = parent.parentElement) {
      if (parent.tagName === 'DETAILS') parent.open = true;
    }
  }, true);
  const sourceInputs = Array.from(form.querySelectorAll('[data-holiday-source]'));
  sourceInputs.forEach(input => {
    input.addEventListener('invalid', () => {
      input.setAttribute('aria-invalid', 'true');
      const message = document.getElementById(input.id + '-error');
      message.textContent = 'Bitte eine gültige HTTPS-Adresse eingeben.';
      message.hidden = false;
    });
    input.addEventListener('input', () => {
      const raw = input.value.trim();
      let valid = raw === '';
      if (raw !== '' && input.validity.valid) {
        try {
          const url = new URL(raw);
          const hosts = JSON.parse(input.dataset.officialHosts);
          valid = url.protocol === 'https:' && !url.username && !url.password && !url.port && !url.hash
            && !/[\\\s]/.test(raw) && !/%(?:25|2f|5c)/i.test(raw.split('?')[0])
            && !decodeURIComponent(raw.split('?')[0]).includes('..')
            && hosts.some(host => url.hostname === host || url.hostname.endsWith('.' + host));
        } catch (_) { valid = false; }
      }
      if (valid) {
        input.removeAttribute('aria-invalid');
        const message = document.getElementById(input.id + '-error');
        message.textContent = '';
        message.hidden = true;
      }
    });
  });
  const firstSourceError = sourceInputs.find(input => input.getAttribute('aria-invalid') === 'true');
  if (firstSourceError) {
    selectRecognition('european_holidays', false);
    for (let parent = firstSourceError.parentElement; parent && parent !== form; parent = parent.parentElement) {
      if (parent.tagName === 'DETAILS') parent.open = true;
    }
    firstSourceError.focus();
    firstSourceError.scrollIntoView({block: 'center'});
  }
  panels.forEach(panel => {
    panel.addEventListener('input', event => {
      if (!event.target.name?.startsWith('recognitions[')) return;
      panel.querySelector('[data-ai-editor-status]').textContent = 'Ungespeicherte Änderungen. Mit „KI-Einstellungen speichern“ übernehmen.';
    });
  });
  form.querySelectorAll('[data-ai-version-history]').forEach(function (history) {
    const select = history.querySelector('[data-ai-version-select]');
    if (!select) return;
    const preview = history.querySelector('[data-ai-version-preview]');
    const options = history.querySelector('[data-ai-version-options]');
    function update() {
      const selected = select.options[select.selectedIndex];
      preview.value = selected?.dataset.instructions || '';
      options.textContent = selected?.dataset.options || '';
    }
    select.addEventListener('change', update);
    history.querySelector('[data-ai-version-edit]')?.addEventListener('click', function () {
      const selected = select.options[select.selectedIndex];
      if (!selected) return;
      const section = history.closest('[data-ai-recognition]');
      const editor = section.querySelector('[data-ai-editable-instructions]');
      editor.value = selected.dataset.editableInstructions || '';
      const rules = JSON.parse(selected.dataset.rules || '{}');
      const id = section.dataset.aiRecognition;
      ['additional_instructions', 'infer_salutation', 'normalize_phone'].forEach(function (field) {
        const input = section.querySelector('[name="recognitions[' + id + '][' + field + ']"]');
        if (!input || !(field in rules)) return;
        if (input.type === 'checkbox') input.checked = !!rules[field];
        else input.value = rules[field];
      });
      section.querySelectorAll('[data-ai-definition]').forEach(input => {
        const field = input.name.match(/\[([^\]]+)\]$/)?.[1];
        input.value = field in rules ? rules[field] : input.dataset.aiDefinitionDefault;
      });
      history.open = false;
      editor.dispatchEvent(new Event('input', {bubbles: true}));
      section.querySelector('[data-ai-editor-status]').textContent = 'Vorlage aus Version ' + selected.value + ' geladen – noch nicht gespeichert.';
      editor.focus();
      editor.scrollIntoView({block: 'center', behavior: 'smooth'});
    });
    update();
  });
})();
