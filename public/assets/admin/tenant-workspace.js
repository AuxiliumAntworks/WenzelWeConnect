(() => {
    'use strict';
    const root = document.querySelector('[data-tenant-workspace]');
    if (!root) return;
    let dirty = false, stale = false;
    const isEdit = form => form && form.method.toLowerCase() === 'post' && !form.matches('[data-tenant-switch-form]');
    document.addEventListener('input', event => { if (isEdit(event.target.form || event.target.closest('form')) || event.target.isContentEditable) dirty = true; });
    document.addEventListener('change', event => { if (isEdit(event.target.form || event.target.closest('form')) || event.target.isContentEditable) dirty = true; });
    document.addEventListener('submit', event => {
        const form = event.target;
        if (stale && form.method.toLowerCase() === 'post') {
            event.preventDefault(); event.stopImmediatePropagation();
            window.alert('Der Arbeitsmandant wurde in einem anderen Tab geändert. Bitte diese Seite neu laden.');
            return;
        }
        if (!form.matches('[data-tenant-switch-form]')) { if (isEdit(form)) dirty = false; return; }
        if (dirty && !window.confirm('Ungespeicherte Änderungen verwerfen und zum anderen Mandanten wechseln?')) {
            event.preventDefault(); event.stopImmediatePropagation(); return;
        }
        dirty = false;
        document.dispatchEvent(new Event('tenant:discard-approved'));
    }, true);
    const key = 'weconnect-workspace-revision-' + root.dataset.workspaceUser;
    const revision = root.dataset.workspaceRevision;
    window.addEventListener('storage', event => {
        if (event.key !== key || !event.newValue || event.newValue === revision || stale) return;
        stale = true;
        const notice = document.createElement('div');
        notice.className = 'wc-alert wc-alert--warning'; notice.setAttribute('role', 'alert');
        notice.textContent = 'Arbeitsmandant in einem anderen Tab geändert. Vor weiteren Änderungen diese Seite neu laden.';
        const link = document.createElement('a');link.href = '/system/tenant-home';link.textContent = ' Zur Mandantenstartseite';notice.append(link);
        root.closest('nav')?.insertAdjacentElement('afterend', notice);
    });
    try { localStorage.setItem(key, revision); } catch (_) { /* Server-side context checks remain authoritative. */ }
    document.addEventListener('click', event => {
        const menu = root.querySelector('details[open]');
        if (menu && !menu.contains(event.target)) menu.open = false;
    });
    root.addEventListener('keydown', event => {if (event.key === 'Escape') {const menu = root.querySelector('details');if(menu){menu.open=false;menu.querySelector('summary').focus();}}});
})();
