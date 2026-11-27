/* Frachttabelle erzeugen (Nutzerauftrag 25.11.2026): Felder je Preisart, Live-Vorschau (Server baut die Struktur), Fehlerfokus. */
(() => {
  'use strict';
  const form = document.querySelector('[data-ft-form]');
  if (!form || form.dataset.ftReady) return;
  form.dataset.ftReady = '1';
  const field = (name) => document.querySelector(`[form="ft-form"][name="${name}"], #ft-form [name="${name}"]`);
  const basis = field('price_basis');
  const zoneKind = field('zone_kind');
  const preview = form.querySelector('[data-ft-preview]');
  const status = form.querySelector('[data-ft-preview-status]');
  const text = (value) => document.createTextNode(String(value));
  const MAX_ROWS = 50;
  const rowList = form.querySelector('[data-ft-row-list]');
  const rowTemplate = form.querySelector('[data-ft-row-template]');
  const addButton = form.querySelector('[data-ft-row-add]');
  let unitLabels = {};
  try { unitLabels = JSON.parse(form.getAttribute('data-ft-unit-labels') || '{}'); } catch (_error) { unitLabels = {}; }

  // Zeilenliste (Nutzerentscheidung 26.11.2026): Namen/IDs nach jeder Änderung fortlaufend neu vergeben.
  function renumber() {
    if (!rowList) return;
    const rows = Array.from(rowList.querySelectorAll('[data-ft-row]'));
    rows.forEach((row, index) => {
      row.querySelectorAll('[name^="quantity_rows["]').forEach((el) => { el.name = el.name.replace(/^quantity_rows\[[^\]]*\]/, `quantity_rows[${index}]`); });
      row.querySelectorAll('[id^="ft-quantity-rows-"]').forEach((el) => { el.id = el.id.replace(/^ft-quantity-rows-[^-]+/, `ft-quantity-rows-${index}`); });
      row.querySelectorAll('label[for^="ft-quantity-rows-"]').forEach((el) => { el.htmlFor = el.htmlFor.replace(/^ft-quantity-rows-[^-]+/, `ft-quantity-rows-${index}`); });
      row.querySelectorAll('[aria-describedby^="ft-quantity-rows-"]').forEach((el) => { el.setAttribute('aria-describedby', el.getAttribute('aria-describedby').replace(/^ft-quantity-rows-[^-]+/, `ft-quantity-rows-${index}`)); });
      const no = row.querySelector('[data-ft-row-no]');
      if (no) no.textContent = String(index + 1);
      const remove = row.querySelector('[data-ft-row-remove]');
      if (remove) { remove.setAttribute('aria-label', `Zeile ${index + 1} entfernen`); remove.disabled = rows.length < 2; }
    });
    if (addButton) addButton.disabled = rows.length >= MAX_ROWS;
  }

  function syncRow(row) {
    const formSelect = row.querySelector('[data-ft-row-form]');
    const perUnit = row.querySelector('[data-ft-per-unit]');
    if (!formSelect || !perUnit) return;
    // Platz in der Zeile bleibt erhalten (Klasse statt hidden, UIkit erzwingt display:none für [hidden]).
    const off = formSelect.value !== 'from';
    perUnit.classList.toggle('w-freight-table__per-unit--off', off);
    if (off) perUnit.setAttribute('aria-hidden', 'true'); else perUnit.removeAttribute('aria-hidden');
    const check = perUnit.querySelector('[data-ft-row-per-unit]');
    if (check) check.disabled = off;
  }

  function unitLabel() {
    const unit = field('load_unit_code');
    return (unit && unitLabels[unit.value]) || 'Lademittel';
  }

  function syncUnitLabels() {
    const label = `je ${unitLabel()}`;
    form.querySelectorAll('[data-ft-per-unit] .wc-check__text strong').forEach((el) => { el.textContent = label; });
    if (rowTemplate) rowTemplate.content.querySelectorAll('[data-ft-per-unit] .wc-check__text strong').forEach((el) => { el.textContent = label; });
  }

  function newRow(formValue, quantity, perUnit) {
    const fragment = rowTemplate.content.cloneNode(true);
    const row = fragment.querySelector('[data-ft-row]');
    row.querySelector('[data-ft-row-form]').value = formValue;
    row.querySelector('[name$="[quantity]"]').value = quantity === '' ? '' : String(quantity);
    const check = row.querySelector('[data-ft-row-per-unit]');
    if (check) check.checked = !!perUnit;
    syncRow(row);
    return row;
  }

  function lastQuantity() {
    const inputs = rowList ? Array.from(rowList.querySelectorAll('[name$="[quantity]"]')) : [];
    const values = inputs.map((el) => parseInt(el.value, 10)).filter((n) => !Number.isNaN(n));
    return values.length ? Math.max(...values) : 0;
  }

  function rebuildRows() {
    if (!rowList || !rowTemplate) return;
    const number = (name, fallback) => { const n = parseInt((field(name) || {}).value, 10); return Number.isNaN(n) || n < 1 ? fallback : n; };
    const start = number('quantity_start', 1);
    const step = number('quantity_step', 1);
    const count = Math.min(MAX_ROWS, number('row_count', 10));
    if (rowList.querySelector('[data-ft-row]') && !window.confirm('Vorhandene Zeilen ersetzen?')) return;
    rowList.replaceChildren();
    for (let i = 0; i < count; i += 1) rowList.appendChild(newRow('exact', start + i * step, false));
    renumber();
    schedule();
  }

  function toggle() {
    const value = basis ? basis.value : '';
    const weight = value === 'GW' || value === 'PP';
    form.querySelectorAll('[data-ft-group="weight"]').forEach((el) => { el.hidden = !weight; });
    form.querySelectorAll('[data-ft-group="quantity"]').forEach((el) => { el.hidden = weight; });
    form.querySelectorAll('[data-ft-only]').forEach((el) => { el.hidden = el.getAttribute('data-ft-only') !== value; });
    form.querySelectorAll('[data-ft-zone-rows]').forEach((el) => { el.hidden = zoneKind && zoneKind.value === 'none'; });
  }

  function cell(tag, value, className) {
    const el = document.createElement(tag);
    if (className) el.className = className;
    el.appendChild(text(value));
    return el;
  }

  function render(structure) {
    const table = document.createElement('table');
    table.className = 'wc-table w-freight-table__grid';
    const head = document.createElement('thead');
    const headRow = document.createElement('tr');
    headRow.appendChild(cell('th', ''));
    structure.zones.forEach((zone) => headRow.appendChild(cell('th', zone)));
    if (structure.hint) headRow.appendChild(cell('th', 'Hinweis'));
    head.appendChild(headRow);
    table.appendChild(head);
    const body = document.createElement('tbody');
    const addRow = (label, className, hint) => {
      const row = document.createElement('tr');
      row.appendChild(cell('th', label));
      structure.zones.forEach(() => row.appendChild(cell('td', '', className)));
      if (structure.hint) row.appendChild(cell('td', '', hint ? 'w-freight-table__input' : ''));
      body.appendChild(row);
    };
    for (let i = 0; i < structure.zone_rows; i += 1) addRow(structure.zone_label, 'w-freight-table__input', false);
    structure.rows.forEach((label) => addRow(label, 'w-freight-table__input', true));
    table.appendChild(body);
    preview.replaceChildren(table);
  }

  let timer = 0;
  let sequence = 0;
  async function refresh() {
    if (!preview) return;
    const current = ++sequence;
    const data = new FormData(form);
    data.delete('note');
    try {
      const response = await fetch(form.getAttribute('data-ft-preview-url'), { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json' } });
      const result = await response.json();
      if (current !== sequence) return;
      if (result.ok) {
        render(result.structure);
        status.textContent = `Vorschau: ${result.structure.zones.length} Zonen, ${result.structure.rows.length} Preiszeilen. Gelb = in Excel bearbeitbar.`;
      } else {
        preview.replaceChildren();
        status.textContent = `Vorschau nicht möglich: ${Object.values(result.errors || {}).join(' ')}`;
      }
    } catch (_error) {
      if (current === sequence) status.textContent = 'Die Vorschau konnte nicht geladen werden.';
    }
  }
  const schedule = () => { window.clearTimeout(timer); timer = window.setTimeout(refresh, 300); };

  function clearError(el) {
    if (el.getAttribute('aria-invalid') !== 'true') return;
    el.removeAttribute('aria-invalid');
    const message = document.getElementById(`${el.id}-error`);
    if (message) message.hidden = true;
  }

  document.addEventListener('input', (event) => {
    const el = event.target;
    if (!(el instanceof HTMLElement) || (el.getAttribute('form') !== 'ft-form' && !form.contains(el))) return;
    clearError(el);
    if (el.getAttribute('name') !== 'note' && el.getAttribute('name') !== 'template_name') schedule();
  });
  document.addEventListener('change', (event) => {
    const el = event.target;
    if (!(el instanceof HTMLElement) || (el.getAttribute('form') !== 'ft-form' && !form.contains(el))) return;
    clearError(el);
    if (el === basis || el === zoneKind) toggle();
    if (el.getAttribute('name') !== 'note' && el.getAttribute('name') !== 'template_name') schedule();
  });
  form.addEventListener('click', (event) => {
    const rebuild = event.target.closest('[data-ft-rows-rebuild]');
    if (rebuild) { rebuildRows(); return; }
    const add = event.target.closest('[data-ft-row-add]');
    if (add && rowList && rowTemplate && rowList.querySelectorAll('[data-ft-row]').length < MAX_ROWS) {
      const row = newRow('exact', lastQuantity() + 1, false);
      rowList.appendChild(row);
      renumber();
      row.querySelector('[data-ft-row-form]').focus();
      schedule();
      return;
    }
    const remove = event.target.closest('[data-ft-row-remove]');
    if (remove && rowList && rowList.querySelectorAll('[data-ft-row]').length > 1) {
      const row = remove.closest('[data-ft-row]');
      const next = row.nextElementSibling || row.previousElementSibling;
      row.remove();
      renumber();
      if (next) (next.querySelector('[data-ft-row-remove]') || next.querySelector('select')).focus();
      schedule();
    }
  });
  form.addEventListener('change', (event) => {
    const select = event.target.closest('[data-ft-row-form]');
    if (select) syncRow(select.closest('[data-ft-row]'));
    if (event.target === field('load_unit_code')) syncUnitLabels();
  });

  document.addEventListener('submit', (event) => {
    const confirmForm = event.target.closest('[data-ft-confirm]');
    if (confirmForm && !window.confirm(confirmForm.getAttribute('data-ft-confirm') || '')) event.preventDefault();
  });

  toggle();
  if (rowList) { rowList.querySelectorAll('[data-ft-row]').forEach(syncRow); renumber(); syncUnitLabels(); }
  refresh();
  const firstInvalid = document.querySelector('[form="ft-form"][aria-invalid="true"], #ft-form [aria-invalid="true"]');
  if (firstInvalid) {
    firstInvalid.scrollIntoView({ block: 'center' });
    firstInvalid.focus({ preventScroll: true });
  }
})();
