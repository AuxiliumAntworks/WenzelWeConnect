// Nutzerauftrag 26.11.2026: Profil „Persönliche Einstellungen“ – Bereiche starten zugeklappt; zuvor geöffnete
// Bereiche bleiben nach Speichern/Neuladen im selben Browser-Tab offen (sessionStorage, nur Anzeigezustand).
(() => {
    const key = 'weconnect.profile.openSections';
    const read = () => { try { const v = JSON.parse(sessionStorage.getItem(key) || '[]'); return Array.isArray(v) ? v : []; } catch { return []; } };
    const write = (ids) => { try { sessionStorage.setItem(key, JSON.stringify(ids)); } catch { /* ohne Speicher bleibt alles zu */ } };
    const init = () => {
        const sections = [...document.querySelectorAll('details[data-profile-section]')];
        if (!sections.length) return;
        const open = new Set(read());
        const target = window.location.hash ? document.querySelector(window.location.hash.replace(/[^#\w-]/g, '')) : null;
        sections.forEach((section) => {
            if (open.has(section.dataset.profileSection) || section === target) section.open = true;
            section.addEventListener('toggle', () => write(sections.filter((s) => s.open).map((s) => s.dataset.profileSection)));
        });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
