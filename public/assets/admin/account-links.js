/* Verknüpfte Mandantenkonten (Nutzerauftrag 09.11.2026).
 * Ohne Verknüpfung bleibt alles wie bisher (Fensternamen „wenzel-weconnect“/„wenzel-wemail“).
 * Bei verknüpften Konten erhalten Haupt- und WeMail-Fenster den bisherigen Namen plus Domain, damit
 * die Fenster der Mandanten getrennt bleiben. Das Wechsel-Icon holt ein bereits offenes Fenster des
 * Zielmandanten nach vorn, ohne es neu zu laden (offene Eingaben bleiben erhalten). */
(() => {
    'use strict';
    const script = document.currentScript;
    const linked = !!(script && script.dataset.accountLinks === '1');
    const host = String(window.location.hostname || '').toLowerCase();
    const scoped = name => (linked && host && (name === 'wenzel-weconnect' || name === 'wenzel-wemail')) ? name + '-' + host : name;
    if (linked && host) {
        try {
            const path = window.location.pathname || '';
            const isWeMail = path === '/mail' || path === '/system/wemail';
            window.name = (isWeMail ? 'wenzel-wemail-' : 'wenzel-weconnect-') + host;
        } catch (error) { /* Fensternamen sind optional. */ }
    }
    const open = (link, name) => {
        let target = null;
        try { target = window.open('', name); } catch (error) { target = null; }
        if (!target) return false; // Blockiert: normalen Link ausführen lassen.
        let fresh = false;
        try { fresh = target.location.href === 'about:blank'; } catch (error) { fresh = false; }
        if (fresh) target.location.href = link.href;
        try { target.focus(); } catch (error) { /* Browser entscheidet über den Fokus. */ }
        // Manche Browser holen einen bereits offenen Tab nicht nach vorn: dann nicht stumm bleiben.
        if (!fresh) {
            window.setTimeout(() => {
                if (!document.hasFocus() || document.visibilityState !== 'visible') return;
                const label = link.getAttribute('data-account-link-name') || 'des anderen Mandanten';
                const message = 'Das Fenster ' + label + ' ist bereits geöffnet. Bitte über die Tab- bzw. Fensterleiste dorthin wechseln.';
                if (window.WenzelToast && typeof window.WenzelToast.show === 'function') window.WenzelToast.show({ status: 'info', message });
                else window.alert(message);
            }, 400);
        }
        return true;
    };
    document.addEventListener('click', event => {
        const link = event.target instanceof Element ? event.target.closest('a[target]') : null;
        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        if (link.hasAttribute('data-account-link-jump')) {
            const name = link.getAttribute('target') || '';
            if (!name.startsWith('wenzel-weconnect-')) return;
            if (open(link, name)) {
                event.preventDefault();
                const menu = link.closest('details.wc-tenant-menu');
                if (menu) menu.open = false;
            }
            return;
        }
        // Bestehende WeMail-/WeConnect-Fensterlinks bei verknüpften Konten je Domain trennen.
        const name = link.getAttribute('target') || '';
        const next = scoped(name);
        if (next !== name) link.setAttribute('target', next);
    }, true);
    document.addEventListener('submit', event => {
        const form = event.target instanceof HTMLFormElement && event.target.matches('form[data-account-link-unlink]') ? event.target : null;
        if (form && !window.confirm(form.dataset.accountLinkUnlink || 'Verknüpfung lösen?')) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    }, true);
})();
