(() => {
  'use strict';
  const rows = [...document.querySelectorAll('[data-pallet-toll-row]')];
  const amount = value => {
    const match = value.trim().match(/^(\d{1,8})(?:[,.](\d{1,2}))?$/);
    return match ? Number(match[1]) * 100 + Number((match[2] || '').padEnd(2, '0')) : null;
  };
  const draft = document.getElementById('pallet-toll-draft');
  const form = document.getElementById('customerMatrixForm');
  if (draft && form) {
    const data = JSON.parse(draft.textContent);
    [...form.elements].forEach(field => {
      if (!field.name.startsWith('matrix_basis_') && field.name !== 'block_edit_status' && !field.name.startsWith('offer_row_')) return;
      const match = field.name.match(/^([^[]+)\[([^\]]+)\]$/);
      const value = match ? data[match[1]]?.[match[2]] : data[field.name];
      if (field.type === 'checkbox') field.checked = value !== undefined;
      else if (typeof value === 'string') field.value = value;
    });
  }
  const mark = input => {
    const parts = [...input.closest('[data-pallet-toll-row]').querySelectorAll('input[name^="offer_line_price["]')].map(field => amount(field.value));
    const overflow = parts.length === 2 && parts.every(value => value !== null) && parts[0] + parts[1] > 9999999999;
    const valid = amount(input.value) !== null && !overflow;
    const id = 'pallet-toll-error-' + input.name.replace(/\D/g, '');
    let message = document.getElementById(id);
    if (!message) {
      message = document.createElement('span');
      message.id = id; message.className = 'wc-field__error';
      input.insertAdjacentElement('afterend', message);
    }
    message.textContent = overflow ? 'Gesamt darf höchstens 99.999.999,99 € betragen.' : 'Bitte einen gültigen Betrag eingeben.';
    message.hidden = valid;
    if (valid) { input.removeAttribute('aria-invalid'); input.removeAttribute('aria-describedby'); }
    else { input.setAttribute('aria-invalid', 'true'); input.setAttribute('aria-describedby', id); }
    return valid;
  };
  const update = row => {
    const values = [...row.querySelectorAll('input[name^="offer_line_price["]')].map(input => amount(input.value));
    const output = row.querySelector('[data-pallet-toll-total]');
    const total = values.length === 2 && values.every(value => value !== null) ? values[0] + values[1] : null;
    output.textContent = total === null ? '—' : (total / 100).toLocaleString('de-AT', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' €';
  };
  rows.forEach(row => {
    row.addEventListener('input', event => { if (event.target.matches('input[name^="offer_line_price["]')) row.querySelectorAll('[aria-invalid]').forEach(mark); update(row); });
    update(row);
  });
  const validate = () => {
    let first = null;
    rows.forEach(row => row.querySelectorAll('input[name^="offer_line_price["]').forEach(input => {
      if (!mark(input) && !first) first = input;
    }));
    if (first) {
      for (let parent = first.parentElement; parent; parent = parent.parentElement) if (parent.tagName === 'DETAILS') parent.open = true;
      first.scrollIntoView({block: 'center'}); first.focus({preventScroll: true});
    }
    return !first;
  };
  if (form) form.addEventListener('submit', event => {
    if (event.submitter?.hasAttribute('formnovalidate')) return;
    if (!validate()) event.preventDefault();
  });
  if (draft) validate();
})();
