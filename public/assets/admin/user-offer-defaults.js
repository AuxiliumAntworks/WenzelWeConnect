// Nutzerauftrag 26.11.2026: Profil „Vorbelegung für neue Angebote“ – Felder je Mandant nur bei aktivierter Vorbelegung bearbeitbar.
(() => {
    const sync = (tenant) => {
        const enable = tenant.querySelector('[data-offer-default-enable]');
        if (!enable) return;
        // Ausgeblendet und deaktiviert: nicht aktivierte Mandanten senden keine Werte (Nutzerentscheidung 26.11.2026).
        tenant.querySelectorAll('[data-offer-default-fields]').forEach((fields) => { fields.hidden = !enable.checked; });
        tenant.querySelectorAll('[data-offer-default-fields] input').forEach((input) => { input.disabled = !enable.checked; });
        const state = tenant.querySelector('[data-offer-default-state]');
        if (state) state.textContent = enable.checked ? 'Eigene Vorbelegung' : 'Bisheriges Verhalten';
    };
    const init = () => document.querySelectorAll('[data-offer-default-tenant]').forEach((tenant) => {
        tenant.querySelector('[data-offer-default-enable]')?.addEventListener('change', () => sync(tenant));
        tenant.closest('form')?.addEventListener('reset', () => setTimeout(() => sync(tenant), 0));
        sync(tenant);
    });
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
