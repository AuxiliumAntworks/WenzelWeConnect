(() => {
    'use strict';
    const root = document.querySelector('[data-contact-settings]');
    if (!root) return;
    const department = root.querySelector('#contactDepartment');
    const derivedArea = root.querySelector('#contactAreaDerived');
    department?.addEventListener('change', () => {
        if (derivedArea) derivedArea.value = department.selectedOptions[0]?.dataset.departmentArea || 'Noch nicht zugeordnet';
    });
    const tabs = [...root.querySelectorAll('[data-contact-tab]')];
    const panels = [...root.querySelectorAll('[data-contact-panel]')];
    root.querySelector('[data-contact-tabs]')?.setAttribute('role', 'tablist');
    tabs.forEach(tab => { tab.setAttribute('role', 'tab'); tab.setAttribute('aria-controls', 'panel-' + tab.dataset.contactTab); });
    panels.forEach(panel => { panel.id ||= 'panel-' + panel.dataset.contactPanel; panel.setAttribute('role', 'tabpanel'); });
    // The contacts panel retains its existing anchor ID.
    tabs.forEach(tab => tab.setAttribute('aria-controls', panels.find(panel => panel.dataset.contactPanel === tab.dataset.contactTab).id));
    function reveal(target) {
        for (let parent = target; parent && parent !== root; parent = parent.parentElement) {
            if (parent.tagName === 'DETAILS') parent.open = true;
        }
    }
    function activate(key, focus = false) {
        tabs.forEach(tab => {
            const active = tab.dataset.contactTab === key;
            tab.setAttribute('aria-selected', String(active));
            tab.tabIndex = active ? 0 : -1;
            tab.parentElement.classList.toggle('uk-active', active);
            if (active && focus) tab.focus();
        });
        panels.forEach(panel => { panel.hidden = panel.dataset.contactPanel !== key; });
    }
    function fromLocation(scroll = false) {
        const hash = location.hash.slice(1);
        const target = document.getElementById(hash);
        const parent = target?.closest('[data-contact-panel]');
        const params = new URLSearchParams(location.search);
        const fallback = {area: 'areas', department_assignment: 'areas', role: 'roles', department: 'departments'}[params.get('edit')] || 'contacts';
        activate(parent?.dataset.contactPanel || fallback);
        if (target) {
            reveal(target);
            if (scroll && !tabs.some(tab => tab.dataset.contactTab === hash)) target.scrollIntoView({block: 'start'});
        }
    }
    tabs.forEach((tab, index) => {
        tab.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            history.pushState(null, '', tab.getAttribute('href'));
            activate(tab.dataset.contactTab);
        });
        tab.addEventListener('keydown', event => {
            let next;
            if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
            if (event.key === 'ArrowLeft') next = (index + tabs.length - 1) % tabs.length;
            if (event.key === 'Home') next = 0;
            if (event.key === 'End') next = tabs.length - 1;
            if (next === undefined) return;
            event.preventDefault(); tabs[next].click(); tabs[next].focus();
        });
    });
    root.addEventListener('invalid', event => {
        const panel = event.target.closest('[data-contact-panel]');
        if (panel) activate(panel.dataset.contactPanel);
        reveal(event.target);
    }, true);
    addEventListener('hashchange', () => fromLocation(true));
    addEventListener('popstate', () => fromLocation(true));
    fromLocation(true);
})();
