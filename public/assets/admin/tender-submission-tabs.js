(function () {
    'use strict';
    document.querySelectorAll('[data-tender-submission-tabs]').forEach(root => {
        const tabs = Array.from(root.querySelectorAll('[data-submission-tab]'));
        const panels = Array.from(root.querySelectorAll('[data-submission-panel]'));
        const nav = root.querySelector('nav');
        const documentation = root.querySelector('[data-submission-documentation]');
        nav.setAttribute('role', 'tablist');
        tabs.forEach(tab => {
            tab.setAttribute('role', 'tab');
            tab.setAttribute('aria-controls', 'tender-submission-' + tab.dataset.submissionTab);
        });
        panels.forEach(panel => {
            panel.setAttribute('role', 'tabpanel');
            panel.setAttribute('aria-labelledby', 'tender-submission-tab-' + panel.dataset.submissionPanel);
            panel.tabIndex = 0;
        });
        const select = (key, focus = false) => {
            // Keep one signed form and its entered values available in both manual paths.
            if (documentation && (key === 'download' || key === 'portal')) {
                panels.find(panel => panel.dataset.submissionPanel === key).append(documentation);
                const channel = documentation.querySelector('[data-submission-channel]');
                if (channel) channel.value = key === 'portal' ? 'portal' : 'other';
            }
            tabs.forEach(tab => {
                const active = tab.dataset.submissionTab === key;
                tab.setAttribute('aria-selected', String(active));
                tab.classList.toggle('is-active', active);
                tab.tabIndex = active ? 0 : -1;
                if (active && focus) tab.focus();
            });
            panels.forEach(panel => { panel.hidden = panel.dataset.submissionPanel !== key; });
        };
        const fromLocation = () => {
            const target = document.getElementById(window.location.hash.slice(1));
            const panel = target && target.closest('[data-submission-panel]');
            if (panel && root.contains(panel)) {
                select(panel.dataset.submissionPanel);
                const accordion = root.closest('details');
                if (accordion) accordion.open = true;
                return;
            }
            select(new URLSearchParams(window.location.search).has('result') || root.querySelector('[data-created-public-link]') ? 'mail' : 'download');
        };
        tabs.forEach(tab => tab.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            select(tab.dataset.submissionTab);
            history.replaceState(history.state, '', tab.getAttribute('href'));
        }));
        nav.addEventListener('keydown', event => {
            if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
            const index = tabs.indexOf(event.target);
            if (index < 0) return;
            event.preventDefault();
            const next = event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1 : (index + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
            tabs[next].click();
            tabs[next].focus();
        });
        root.addEventListener('invalid', event => {
            const panel = event.target.closest('[data-submission-panel]');
            if (panel) select(panel.dataset.submissionPanel);
        }, true);
        window.addEventListener('hashchange', fromLocation);
        fromLocation();
    });
})();
