(() => {
  'use strict';
  document.querySelectorAll('[data-transport-size]').forEach(select => select.addEventListener('change', () => select.form.requestSubmit()));
  document.querySelectorAll('[data-transport-form]').forEach(form => {
    const row = form.closest('[data-transport-row]');
    const status = row.querySelector('[data-transport-status]');
    const button = form.querySelector('button[type="submit"]');
    const fields = ['internal_order_number', 'price_eur'];
    const clear = name => {
      const input = form.elements.namedItem(name);
      input.removeAttribute('aria-invalid');
      const error = row.querySelector(`[data-transport-error="${name}"]`);
      error.hidden = true; error.textContent = '';
    };
    fields.forEach(name => form.elements.namedItem(name).addEventListener('input', () => {
      // Server remains authoritative; clear a field only once its basic format is valid.
      const value = form.elements.namedItem(name).value.trim();
      const valid = name === 'internal_order_number' ? value.length <= 120 && !/[\x00-\x1f\x7f]/.test(value)
        : value === '' || /^\d{1,10}([,.]\d{1,2})?$/.test(value) || /^\d{1,3}(\.\d{3})+[,]\d{1,2}$/.test(value);
      if (valid) clear(name);
      status.textContent = ''; row.classList.remove('wc-record-highlight');
    }));
    form.addEventListener('submit', async event => {
      event.preventDefault(); if (button.disabled) return;
      fields.forEach(clear); status.textContent = 'Wird gespeichert …'; button.disabled = true;
      const body = new FormData(form);
      // Prevent edits from being overwritten by the response to an older submission.
      fields.forEach(name => form.elements.namedItem(name).readOnly = true);
      try {
        const response = await fetch(form.action, {method: 'POST', body, credentials: 'same-origin', headers: {'Accept': 'application/json'}});
        const result = await response.json();
        if (!response.ok || !result.ok) {
          let first = null;
          fields.forEach(name => {
            if (!result.errors?.[name]) return;
            const input = form.elements.namedItem(name); input.setAttribute('aria-invalid', 'true');
            const error = row.querySelector(`[data-transport-error="${name}"]`);
            error.textContent = result.errors[name]; error.hidden = false; first ||= input;
          });
          status.textContent = result.message || 'Bitte die markierten Felder prüfen.';
          if (first) {
            for (let ancestor = first.parentElement; ancestor; ancestor = ancestor.parentElement) if (ancestor.tagName === 'DETAILS') ancestor.open = true;
            first.focus(); first.scrollIntoView({block: 'center', behavior: 'auto'});
          }
          return;
        }
        form.elements.context.value = result.form.context; form.elements.signature.value = result.form.signature;
        form.elements.internal_order_number.value = result.internal_order_number;
        form.elements.price_eur.value = result.price_eur === null ? '' : result.price_eur.replace('.', ',');
        status.textContent = 'Zuletzt gespeichert.'; row.classList.add('wc-record-highlight');
      } catch (_) {status.textContent = 'Speichern konnte nicht bestätigt werden. Ihre Eingaben bleiben erhalten. Bitte den gespeicherten Stand vor einem erneuten Versuch prüfen.';}
      finally {button.disabled = false; fields.forEach(name => form.elements.namedItem(name).readOnly = false);}
    });
  });
})();
