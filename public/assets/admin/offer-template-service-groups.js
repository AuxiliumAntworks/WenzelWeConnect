(() => {
  'use strict';
  const root = document.querySelector('[data-template-services]');
  if (!root) return;
  const groups = root.querySelector('[data-template-groups]');
  let next = Math.max(-1, ...Array.from(groups.children, g => Number(g.dataset.templateGroup))) + 1;
  const refresh = () => {
    const definitions = Array.from(groups.children);
    document.querySelectorAll('[data-template-membership]').forEach(cell => {
      const bid = cell.dataset.templateMembership;
      Array.from(cell.children).forEach(row => {
        if (!definitions.some(g => g.dataset.templateGroup === row.dataset.membershipKey)) row.remove();
      });
      definitions.forEach(group => {
        const key = group.dataset.templateGroup;
        const kind = group.querySelector('[data-group-kind]');
        const label = group.querySelector('[data-group-title]').value.trim() || kind.selectedOptions[0].textContent;
        let row = Array.from(cell.children).find(r => r.dataset.membershipKey === key);
        if (!row) {
          row = document.createElement('div'); row.dataset.membershipKey = key;
          const wrap = document.createElement('label'), check = document.createElement('input'), text = document.createElement('span'), order = document.createElement('input');
          const orderWrap = document.createElement('label'), orderText = document.createElement('span');
          orderWrap.className = 'w-template-order'; orderText.className = 'w-small w-muted'; orderText.textContent = 'Reihenfolge';
          check.type = 'checkbox'; check.className = 'uk-checkbox'; check.name = `service_membership[${bid}][]`; check.value = key;
          order.type = 'number'; order.className = 'uk-input uk-form-width-xsmall'; order.min = '1'; order.value = '100'; order.name = `service_order[${bid}][${key}]`;
          wrap.append(check, ' ', text); orderWrap.append(orderText, order); row.append(wrap, orderWrap); cell.append(row);
        }
        row.querySelector('span').textContent = label;
        row.querySelector('input[type=number]').setAttribute('aria-label', `Reihenfolge ${cell.dataset.blockName || ''} in ${label}`);
        const allowed = JSON.parse(cell.dataset.serviceKinds || '[]');
        const check = row.querySelector('input[type=checkbox]');
        check.setAttribute('aria-label', `${cell.dataset.blockName || 'Baustein'} zuordnen: ${label}`);
        // Keep an existing selection visible for correction; the server checks every assignment.
        const order=row.querySelector('input[type=number]');
        order.disabled=!check.checked;order.hidden=!check.checked;
        const orderWrap = order.closest('.w-template-order');
        if (orderWrap) orderWrap.hidden = !check.checked;
        check.disabled = !check.checked && allowed.length > 0 && !allowed.includes(kind.value);
      });
    });
  };
  root.addEventListener('input', refresh);
  document.addEventListener('change', event => {
    const check = event.target;
    if (!check.matches('[data-template-membership] input[type=checkbox]')) return;
    // A new group assignment must also be submitted in the template's active list.
    // Only synchronize an explicit selection; keep deliberate deactivation intact.
    if (check.checked && !check.disabled) {
      const selected = check.closest('tr')?.querySelector('input[type=checkbox][name="block_ids[]"]');
      if (selected && !selected.disabled && !selected.checked) {
        selected.checked = true;
        selected.dispatchEvent(new Event('change', { bubbles: true }));
      }
    }
    // Correction of an assignment removes the marking; the server checks the result again.
    if (groups.children.length > 0) setGroupsError('');
    refresh();
  });
  // Global required-field pattern: mark the visible area, explain it there, keep the input.
  const form = root.closest('form');
  const addButton = root.querySelector('[data-add-template-group]');
  const groupsError = root.querySelector('[data-template-field-error="service_groups"]');
  const setGroupsError = text => {
    if (!groupsError) return;
    groupsError.textContent = text;
    groupsError.hidden = !text;
    root.classList.toggle('is-invalid', !!text);
    if (text) addButton.setAttribute('aria-describedby', groupsError.id);
    else addButton.removeAttribute('aria-describedby');
  };
  const nameField = form && form.querySelector('#template-name');
  const nameError = form && form.querySelector('[data-template-field-error="name"]');
  if (nameField && nameError) {
    nameField.addEventListener('input', () => {
      nameError.hidden = true;
      nameField.removeAttribute('aria-invalid');
      nameField.removeAttribute('aria-describedby');
    }, { once: true });
  }
  // Mandantenfreigabe (26.11.2026): Fokus auf den ersten Schalter, Markierung nach Korrektur entfernen.
  const tenantSet = form && form.querySelector('#template-tenants');
  const tenantError = form && form.querySelector('[data-template-field-error="tenant_release"]');
  if (tenantSet && tenantError) {
    tenantSet.addEventListener('change', () => {
      if (!tenantSet.querySelector('input[type="checkbox"]:checked')) return;
      tenantError.hidden = true;
      tenantSet.removeAttribute('aria-invalid');
      tenantSet.removeAttribute('aria-describedby');
      tenantSet.querySelectorAll('[aria-invalid]').forEach(input => input.removeAttribute('aria-invalid'));
    });
  }
  const focusTarget = error => {
    if (error.dataset.templateFieldError === 'name') return nameField;
    if (error.dataset.templateFieldError === 'tenant_release') return tenantSet && tenantSet.querySelector('input[type="checkbox"]');
    return addButton;
  };
  const jumpTo = error => {
    const target = focusTarget(error) || error;
    target.scrollIntoView({ block: 'center', behavior: 'auto' });
    target.focus({ preventScroll: true });
  };
  if (form) {
    form.addEventListener('submit', event => {
      if (event.submitter && event.submitter.name === 'action' && event.submitter.value === 'delete_template') return;
      if (groups.children.length > 0) return;
      event.preventDefault();
      setGroupsError(root.dataset.requiredMessage || 'Bitte mindestens eine Leistungsgruppe hinzufügen.');
      jumpTo(groupsError);
    });
    // A rejected server-side save comes back with the error marked; jump to the first one.
    const firstError = Array.from(form.querySelectorAll('[data-template-field-error]')).find(error => !error.hidden);
    if (firstError) jumpTo(firstError);
  }
  root.addEventListener('click', event => {
    if (event.target.closest('[data-add-template-group]')) {
      const group = root.querySelector('template').content.firstElementChild.cloneNode(true), key = String(next++);
      group.dataset.templateGroup = key;
      group.querySelector('[data-group-kind]').name = `service_groups[${key}][kind]`;
      group.querySelector('[data-group-title]').name = `service_groups[${key}][title]`;
      groups.append(group); setGroupsError(''); refresh(); group.querySelector('select').focus();
    }
    const remove = event.target.closest('[data-remove-template-group]');
    if (remove && confirm('Diese Gruppe aus der Vorlage entfernen? Die zugehörigen Zuordnungen in dieser Vorlage werden entfernt. Bestehende Angebote bleiben unverändert.')) {
      remove.closest('[data-template-group]').remove(); refresh();
    }
  });
  refresh();
})();
