(() => {
    'use strict';
    const form = document.getElementById('customerEditForm');
    const source = document.getElementById('customerEditSectionSource');
    if (!form || !source) return;

    const navigation = document.createElement('nav');
    navigation.className = 'wc-tabs';
    navigation.setAttribute('role', 'tablist');
    navigation.setAttribute('aria-label', 'Kundenbearbeitung');
    const sections = document.createElement('div');
    sections.className = 'wc-stack wc-stack--vertical';
    let currentBody;
    for (const node of [...source.children]) {
        if (node.matches('[data-section-key]')) {
            const panel = document.createElement('section');
            const grouped = node.dataset.sectionLayout === 'sections';
            panel.className = grouped ? 'wc-stack wc-stack--vertical' : 'wc-section';
            panel.id = node.id || 'customer-edit-' + node.dataset.sectionKey;
            panel.dataset.customerEditSection = node.dataset.sectionKey;
            panel.dataset.tabTitle = node.dataset.sectionTitle;
            panel.dataset.tabIcon = node.dataset.sectionIcon || 'settings';
            const header = document.createElement('header');
            header.className = 'wc-section__header';
            header.innerHTML = '<span class="wc-section__icon" aria-hidden="true"></span><div class="wc-section__heading"><h2 class="wc-section__title"></h2><p class="wc-section__subtitle"></p></div>';
            header.querySelector('.wc-section__icon').setAttribute('uk-icon', panel.dataset.tabIcon);
            header.querySelector('h2').textContent = node.dataset.sectionTitle;
            header.querySelector('p').textContent = node.dataset.sectionDescription || '';
            const body = document.createElement('div');
            body.className = 'wc-section__body';
            currentBody = document.createElement('div');
            currentBody.className = 'wc-form-grid';
            body.append(currentBody);
            if (grouped) { currentBody = panel; }
            else { panel.append(header, body); }
            sections.append(panel);
        } else if (currentBody) {
            if (node.classList.contains('uk-width-1-1')) node.classList.add('wc-form-grid__full');
            node.classList.remove('uk-width-1-1', 'uk-width-1-2@m');
            if (node.firstElementChild?.tagName === 'LABEL') {
                node.classList.add('wc-field');
                if (node.children.length > 3) {
                    const help = document.createElement('div');
                    help.className = 'wc-field__help';
                    help.append(...[...node.children].slice(2));
                    node.append(help);
                }
            }
            currentBody.append(node);
        }
    }
    source.replaceWith(navigation, sections);
    const access = document.getElementById('customer-edit-access');
    const panels = [...sections.children, ...(access ? [access] : [])];
    const tabs = panels.map(panel => {
        const tab = document.createElement('a');
        tab.className = 'wc-tabs__item';
        tab.id = 'customer-edit-tab-' + panel.dataset.customerEditSection;
        tab.href = '#' + panel.id;
        tab.setAttribute('role', 'tab');
        tab.setAttribute('aria-controls', panel.id);
        const icon = document.createElement('span');
        icon.setAttribute('aria-hidden', 'true');
        icon.setAttribute('uk-icon', panel.dataset.tabIcon);
        tab.append(icon, document.createTextNode(panel.dataset.tabTitle));
        panel.setAttribute('role', 'tabpanel');
        panel.setAttribute('aria-labelledby', tab.id);
        panel.tabIndex = 0;
        navigation.append(tab);
        return tab;
    });
    function activate(panel, focus = false) {
        form.elements.customer_form_tab.value = panel.dataset.customerEditSection;
        panels.forEach((item, index) => {
            const active = item === panel;
            item.hidden = !active;
            item.classList.toggle('uk-hidden', !active);
            tabs[index].classList.toggle('is-active', active);
            tabs[index].setAttribute('aria-selected', String(active));
            tabs[index].tabIndex = active ? 0 : -1;
            if (active && focus) {
                tabs[index].focus({preventScroll: true});
                tabs[index].scrollIntoView({block: 'nearest', inline: 'nearest'});
            }
        });
        if (window.UIkit?.update) window.UIkit.update(panel);
    }
    function reveal(target, scroll = false) {
        const panel = target?.closest('[data-customer-edit-section]');
        if (!panels.includes(panel)) return false;
        activate(panel);
        for (let node = target; node && node !== panel; node = node.parentElement) {
            if (node.tagName === 'DETAILS') node.open = true;
        }
        if (scroll) target.scrollIntoView({block: 'nearest'});
        return true;
    }
    function fromLocation(scroll = false) {
        let hash;
        try { hash = decodeURIComponent(location.hash.slice(1)); } catch (_) { hash = ''; }
        if (!reveal(document.getElementById(hash), scroll)) {
            activate(access?.dataset.initialActive === '1' ? access : panels[0]);
        }
    }
    tabs.forEach((tab, index) => {
        tab.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            history.pushState(null, '', tab.getAttribute('href'));
            activate(panels[index]);
        });
        tab.addEventListener('keydown', event => {
            let next;
            if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
            if (event.key === 'ArrowLeft') next = (index + tabs.length - 1) % tabs.length;
            if (event.key === 'Home') next = 0;
            if (event.key === 'End') next = tabs.length - 1;
            if (event.key === ' ') next = index;
            if (next === undefined) return;
            event.preventDefault();
            tabs[next].click();
            activate(panels[next], true);
        });
    });
    // A native form-validation pass can report errors in several tabs. Keep the
    // first invalid control visible; subsequent errors must not switch its tab away.
    let validationForm = null;
    function invalid(event) {
        if (validationForm === event.target.form) {
            event.preventDefault();
            return;
        }
        validationForm = event.target.form;
        setTimeout(() => { validationForm = null; }, 0);
        if (reveal(event.target)) {
            event.target.focus({preventScroll: true});
            event.target.scrollIntoView({block: 'center'});
        }
    }
    form.addEventListener('invalid', invalid, true);
    access?.addEventListener('invalid', invalid, true);
    window.addEventListener('hashchange', () => fromLocation(true));
    window.addEventListener('popstate', () => fromLocation(true));
    fromLocation(Boolean(location.hash));
})();
