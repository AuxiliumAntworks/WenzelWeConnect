(() => {
    'use strict';
    document.querySelectorAll('[data-user-tenant-assignment]').forEach((group) => {
        const primary = group.querySelector('[name="primary_tenant_id"]');
        const checks = Array.from(group.querySelectorAll('[name="allowed_tenants[]"]'));
        const update = () => {
            const allowed = new Set(checks.filter((input) => input.checked).map((input) => input.value));
            const sysadmin = group.dataset.sysadmin === '1';
            Array.from(primary.options).forEach((option) => {
                option.disabled = option.value !== '0' && !sysadmin && !allowed.has(option.value);
            });
            if (primary.selectedOptions[0]?.disabled) primary.value = '0';
            primary.required = sysadmin || allowed.size > 0;
            primary.setCustomValidity(primary.required && primary.value === '0' ? 'Bitte einen Hauptmandanten auswählen.' : '');
        };
        checks.forEach((input) => input.addEventListener('change', update));
        primary.addEventListener('change', update);
        update();
    });
})();
