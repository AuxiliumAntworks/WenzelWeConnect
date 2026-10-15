(function () {
  'use strict';
  const dialog = document.getElementById('spotAddressAiDialog');
  const form = document.getElementById('offerBlockEditForm');
  if (!dialog || !form) return;
  // Keep the editor and its helper fields outside the existing save form.
  document.body.append(dialog);
  const fields = ['name', 'street', 'country', 'zip', 'city'];
  const text = dialog.querySelector('#spotAddressAiText');
  const feedback = dialog.querySelector('[data-address-ai-feedback]');
  const preview = dialog.querySelector('[data-address-ai-preview]');
  const extract = dialog.querySelector('[data-address-ai-extract]');
  const apply = dialog.querySelector('[data-address-ai-apply]');
  let target = null, trigger = null, request = null, generation = 0, snapshot = null, sourceText = '';
  const field = (root, key) => root.querySelector('[name$="[' + key + ']"]');
  const suggestion = key => dialog.querySelector('[data-address-ai-field="' + key + '"]');
  const values = root => fields.map(key => field(root, key)?.value || '');
  function invalidate() { apply.disabled = true; preview.hidden = true; }
  function plain(html) {
    const template = document.createElement('template');
    template.innerHTML = String(html).replace(/<br\s*\/?\s*>/gi, '\n');
    return template.content.textContent || '';
  }
  async function inputText() {
    if (!text._wenzelEditorJS) return text.value.trim();
    await text._wenzelEditorJS.isReady;
    const data = await text._wenzelEditorJS.save();
    const items = rows => (rows || []).flatMap(row => typeof row === 'string' ? [plain(row)] : [plain(row.content || ''), ...items(row.items)]);
    return data.blocks.flatMap(block => block.type === 'list' ? items(block.data.items) : [plain(block.data.text || '')]).join('\n').trim();
  }
  function addButtons() {
    form.querySelectorAll('#spotLtlRelations .js-spot-stop, #spotFtlRelations .js-spot-stop').forEach(row => {
      if (row.querySelector('[data-address-ai-open]')) return;
      const side = row.closest('[data-stop-side]')?.dataset.stopSide;
      const bar = document.createElement('div');
      bar.className = 'w-actions uk-margin-small-bottom';
      const button = document.createElement('button');
      button.type = 'button'; button.className = 'uk-button uk-button-default';
      button.dataset.addressAiOpen = '1';
      button.textContent = (side === 'recipient' ? 'Empfänger' : 'Absender') + ' mit KI erkennen';
      button.setAttribute('aria-haspopup', 'dialog');
      bar.append(button); row.prepend(bar);
    });
  }
  async function open(button) {
    target = button.closest('.js-spot-stop'); trigger = button;
    if (!target) return;
    generation++; invalidate(); feedback.textContent = ''; text.value = '';
    snapshot = values(target);
    dialog.querySelector('#spotAddressAiTitle').textContent = (target.closest('[data-stop-side]')?.dataset.stopSide === 'recipient' ? 'Empfänger' : 'Absender') + ' mit KI erkennen';
    const country = suggestion('country');
    country.replaceChildren(new Option('Nicht erkannt / bitte wählen', ''));
    Array.from(field(target, 'country')?.options || []).filter(option => option.value && !option.disabled && !option.closest('optgroup[disabled]')).forEach(option => country.add(new Option(option.textContent, option.value)));
    country.value = ''; country.dispatchEvent(new Event('change', {bubbles:true}));
    fields.filter(key => key !== 'country').forEach(key => suggestion(key).value = '');
    dialog.hidden = false;
    dialog.showModal();
    if (text._wenzelEditorJS) {
      await text._wenzelEditorJS.isReady;
      await text._wenzelEditorJS.blocks.clear();
      text._wenzelEditorJS.caret.setToFirstBlock('start');
    } else text.focus();
  }
  form.addEventListener('click', event => {
    const button = event.target.closest('[data-address-ai-open]');
    if (button) { event.preventDefault(); open(button).catch(() => feedback.textContent = 'Der Texteditor konnte nicht geöffnet werden. Bitte erneut versuchen.'); }
  });
  dialog.querySelector('[data-address-ai-cancel]').addEventListener('click', () => dialog.close());
  dialog.addEventListener('close', () => {
    dialog.hidden = true;
    generation++; request?.abort(); request = null; invalidate();
    extract.disabled = dialog.dataset.configured !== '1';
    trigger?.focus(); target = null;
  });
  dialog.addEventListener('input', event => {
    if (preview.contains(event.target)) return;
    invalidate(); generation++; request?.abort();
    extract.disabled = dialog.dataset.configured !== '1';
  });
  extract.addEventListener('click', async () => {
    const current = ++generation;
    invalidate(); extract.disabled = true; feedback.textContent = 'Adresse wird erkannt …';
    try {
      sourceText = await inputText();
      if (!sourceText || [...sourceText].length > 12000) throw new Error('Bitte einen Adresstext mit höchstens 12.000 Zeichen einfügen.');
      if (current !== generation || !dialog.open) return;
      const body = new URLSearchParams();
      const csrf = form.querySelector('input[name="_csrf"]');
      if (!csrf) throw new Error('Das Formular ist nicht mehr gültig. Bitte die Seite neu öffnen.');
      body.set(csrf.name, csrf.value);
      body.set('offer_id', form.elements.offer_id.value); body.set('block_id', form.elements.id.value); body.set('text', sourceText);
      request = new AbortController();
      const response = await fetch('/system/offers/address-ai/extract', {method:'POST', credentials:'same-origin', headers:{Accept:'application/json'}, body, signal:request.signal});
      let data;
      try { data = await response.json(); } catch (_) { throw new Error('Die Antwort konnte nicht gelesen werden. Bitte Sitzung und Verbindung prüfen.'); }
      if (current !== generation || !dialog.open) return;
      if (!response.ok || !data.ok) throw new Error(data.error || 'Die Adresserkennung ist fehlgeschlagen.');
      if (!data.result || !fields.every(key => typeof data.result[key] === 'string')) throw new Error('Die KI hat keine gültige Adresse geliefert.');
      const country = data.result.country;
      const countryKnown = !country || Array.from(suggestion('country').options).some(option => option.value === country);
      fields.forEach(key => suggestion(key).value = key === 'country' && !countryKnown ? '' : data.result[key]);
      suggestion('country').dispatchEvent(new Event('change', {bubbles:true}));
      preview.hidden = false;
      apply.disabled = !fields.some(key => suggestion(key).value.trim());
      feedback.textContent = apply.disabled ? 'Keine eindeutige Adresse erkannt. Bitte den Text ergänzen und erneut erkennen.' : countryKnown ? 'Vorschlag bitte prüfen. Fehlende Angaben können ergänzt werden.' : 'Das erkannte Land ist hier nicht auswählbar. Bitte ein zulässiges Land wählen; übrige Angaben prüfen.';
    } catch (error) {
      if (current === generation && error.name !== 'AbortError') feedback.textContent = error.message || 'Die Erkennung ist fehlgeschlagen.';
    } finally {
      if (current === generation) { extract.disabled = dialog.dataset.configured !== '1'; request = null; }
    }
  });
  preview.addEventListener('input', () => { apply.disabled = !fields.some(key => suggestion(key).value.trim()); });
  preview.addEventListener('change', () => { apply.disabled = !fields.some(key => suggestion(key).value.trim()); });
  apply.addEventListener('click', async () => {
    apply.disabled = true;
    try {
      if (!target?.isConnected || !form.contains(target) || JSON.stringify(values(target)) !== JSON.stringify(snapshot)) throw new Error('Die Zieladresse wurde inzwischen geändert oder entfernt. Bitte den Dialog erneut öffnen.');
      if (await inputText() !== sourceText) { invalidate(); throw new Error('Der Adresstext wurde geändert. Bitte erneut erkennen.'); }
      const selectedCountry = suggestion('country').value;
      if (selectedCountry && !Array.from(field(target, 'country')?.options || []).some(option => option.value === selectedCountry && !option.disabled && !option.closest('optgroup[disabled]'))) throw new Error('Die verfügbaren Länder wurden inzwischen geändert. Bitte den Dialog erneut öffnen.');
      fields.forEach(key => {
        const value = suggestion(key).value.trim();
        const input = field(target, key);
        if (!value || !input) return;
        input.value = value;
        if (key === 'country') input.dataset.selected = value;
        input.dispatchEvent(new Event('input', {bubbles:true}));
        input.dispatchEvent(new Event('change', {bubbles:true}));
      });
      dialog.close();
    } catch (error) { feedback.textContent = error.message; }
  });
  addButtons();
  new MutationObserver(addButtons).observe(form, {childList:true, subtree:true});
}());
