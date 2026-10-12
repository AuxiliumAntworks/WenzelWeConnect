(() => {
    'use strict';
    const toggles = Array.from(document.querySelectorAll('[data-logistics-toggle]'));
    const offerId = document.getElementById('offer-blocks')?.dataset.offerId;
    const storageKey = offerId ? 'wc.offer-group-collapse.' + offerId : null;
    let collapsed = new Set();
    try {
        const saved = storageKey ? JSON.parse(sessionStorage.getItem(storageKey) || '[]') : [];
        if (Array.isArray(saved)) collapsed = new Set(saved.filter(id => typeof id === 'string'));
    } catch (_) { /* Storage may be unavailable; the controls still work. */ }
    function remember() {
        if (!storageKey) return;
        try { sessionStorage.setItem(storageKey, JSON.stringify(Array.from(collapsed))); } catch (_) {}
    }
    const children = button => (button.getAttribute('aria-controls') || '').split(/\s+/)
        .map(id => document.getElementById(id)).filter(Boolean);
    function setExpanded(button, expanded, persist = true) {
        button.setAttribute('aria-expanded', String(expanded));
        const label = button.dataset.logisticsTitle + (expanded ? ' zuklappen' : ' aufklappen');
        button.setAttribute('aria-label', label);
        button.title = label;
        children(button).forEach(row => { row.hidden = !expanded; });
        if (persist) {
            if (expanded) collapsed.delete(button.dataset.logisticsToggle);
            else collapsed.add(button.dataset.logisticsToggle);
            remember();
        }
    }
    toggles.forEach(button => {
        setExpanded(button, !collapsed.has(button.dataset.logisticsToggle), false);
        button.hidden = false;
        button.addEventListener('click', () => setExpanded(button, button.getAttribute('aria-expanded') !== 'true'));
    });
    function revealTarget(hash = location.hash) {
        let id;
        try { id = decodeURIComponent(hash.slice(1)); } catch (_) { return; }
        const target = document.getElementById(id);
        if (!target) return;
        let revealed = false;
        toggles.forEach(button => {
            if (children(button).some(row => row === target || row.contains(target))) {
                revealed = revealed || button.getAttribute('aria-expanded') !== 'true';
                setExpanded(button, true);
            }
        });
        if (revealed) target.scrollIntoView({block: 'nearest'});
    }
    window.addEventListener('hashchange', () => revealTarget());
    document.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        if (!link) return;
        const url = new URL(link.href, location.href);
        if (url.origin === location.origin && url.pathname === location.pathname && url.search === location.search && url.hash) revealTarget(url.hash);
    });
    revealTarget();
})();
