(() => {
    'use strict';
    // Decision 09.11.2026: one tenant per user; the role list shows only the roles of the chosen tenant.
    // Required-field pattern as in offer-freight-import-validation.js: own check on submit, red field (aria-invalid),
    // message at the field, jump to and focus the first missing field; other fields keep native validation.
    document.querySelectorAll('[data-user-tenant-assignment]').forEach((group) => {
        const tenant = group.querySelector('[name="tenant_id"]');
        const role = group.querySelector('[name="tenant_role_id"]');
        const form = group.closest('form');
        if (!tenant || !form) return;
        const messages = {
            tenant_id: 'Bitte einen Mandanten auswählen.',
            tenant_role_id: 'Bitte eine Rolle im Mandanten auswählen.',
        };
        const errorOf = (field) => document.getElementById(field.getAttribute('aria-describedby') || '');
        const clear = (field) => {
            field.removeAttribute('aria-invalid');
            const error = errorOf(field);
            if (error) { error.textContent = ''; error.hidden = true; }
        };
        const mark = (field) => {
            field.setAttribute('aria-invalid', 'true');
            const error = errorOf(field);
            if (error) { error.textContent = messages[field.name]; error.hidden = false; }
        };
        const syncRoles = () => {
            if (!role) return;
            const selected = tenant.value;
            role.querySelectorAll('optgroup[data-tenant-roles]').forEach((optgroup) => {
                const visible = optgroup.dataset.tenantRoles === selected;
                optgroup.hidden = !visible;
                optgroup.disabled = !visible;
            });
            const current = role.selectedOptions[0];
            if (current && current.value !== '' && current.parentElement?.disabled) role.value = '';
            role.disabled = selected === '';
        };
        [tenant, role].filter(Boolean).forEach((field) => {
            field.addEventListener('change', () => { if (field.value !== '') clear(field); });
        });
        tenant.addEventListener('change', syncRoles);
        form.addEventListener('submit', (event) => {
            if (event.defaultPrevented) return;
            const missing = [tenant, role].filter((field) => field && field.value === '');
            [tenant, role].filter(Boolean).forEach((field) => (missing.includes(field) ? mark(field) : clear(field)));
            if (!missing.length) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            missing[0].scrollIntoView({block: 'center', behavior: 'auto'});
            missing[0].focus({preventScroll: true});
        }, true);
        syncRoles();
    });
})();
