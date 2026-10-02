(function () {
    'use strict';
    const nav = document.querySelector('[data-tender-guide]');
    if (!nav) return;
    const explainDisabledStep = link => {
        const message = link.getAttribute('title');
        if (!message) return;
        if (window.UIkit && window.UIkit.modal) {
            const paragraph = document.createElement('p');
            paragraph.textContent = message;
            window.UIkit.modal.alert(paragraph.outerHTML);
        } else {
            window.alert(message);
        }
    };
    nav.addEventListener('click', event => {
        const link = event.target.closest('[aria-disabled="true"]');
        if (!link) return;
        event.preventDefault();
        explainDisabledStep(link);
    });
    const openTimelineTarget = () => {
        const timeline = document.querySelector('[data-tender-timeline]');
        if (!timeline || !window.location.hash.startsWith('#tender-')) return;
        const target = document.getElementById(window.location.hash.slice(1));
        if (!target || (target !== timeline && !timeline.contains(target))) return;
        if (timeline.matches('details')) timeline.open = true;
        if (target.matches('details')) target.open = true;
        target.scrollIntoView({block: 'center'});
    };
    openTimelineTarget();
    window.addEventListener('hashchange', openTimelineTarget);
    const overviewCurrent = document.querySelector('[data-tender-overview-nav] [aria-current="page"]');
    if (overviewCurrent) {
        const list = overviewCurrent.closest('[data-tender-overview-nav]');
        if (list) list.scrollLeft += overviewCurrent.getBoundingClientRect().left - list.getBoundingClientRect().left - list.clientWidth / 2 + overviewCurrent.clientWidth / 2;
    }
    const current = nav.querySelector('[aria-current="step"]');
    if (current) nav.scrollLeft = Math.max(0, current.offsetLeft - nav.offsetLeft - nav.clientWidth / 2 + current.clientWidth / 2);
    nav.addEventListener('keydown', event => {
        const disabled = event.target.closest('[aria-disabled="true"]');
        if (disabled && ['Enter', ' '].includes(event.key)) {
            event.preventDefault();
            explainDisabledStep(disabled);
            return;
        }
        if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
        const links = Array.from(nav.querySelectorAll('a'));
        const index = links.indexOf(document.activeElement);
        if (index < 0) return;
        event.preventDefault();
        const next = event.key === 'Home' ? 0 : event.key === 'End' ? links.length - 1 : (index + (event.key === 'ArrowRight' ? 1 : -1) + links.length) % links.length;
        links[next].focus();
    });
    // Native page tabs must not silently discard unsaved input or selected files.
    let dirty = false;
    let submitting = false;
    document.addEventListener('input', event => { if (event.target.closest('form')) dirty = true; });
    document.addEventListener('change', event => { if (event.target.closest('form')) dirty = true; });
    document.addEventListener('submit', event => { queueMicrotask(() => { submitting = !event.defaultPrevented; }); });
    document.addEventListener('click', event => {
        const link = event.target.closest('[data-tender-guide] a[href], [data-guide-step-link]');
        if (!link || !dirty || submitting || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        if (!window.confirm('Es gibt ungespeicherte Eingaben. Diesen Schritt trotzdem verlassen?')) {
            event.preventDefault();
            event.stopImmediatePropagation();
            return;
        }
        dirty = false;
    }, true);
    document.addEventListener('tender-document-uploaded', () => { dirty = false; submitting = true; });
    window.addEventListener('beforeunload', event => {
        if (!dirty || submitting) return;
        event.preventDefault();
        event.returnValue = '';
    });
})();
