(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var shell = document.querySelector('[data-mail-template-tabs]');
        if (!shell) return;
        var form = shell.closest('form');
        var tabs = Array.from(shell.querySelectorAll('[role="tab"]'));
        var panels = tabs.map(function (tab) {
            return document.getElementById(tab.getAttribute('aria-controls'));
        });
        if (!tabs.length || panels.some(function (panel) { return !panel; })) return;

        var activeIndex = 0;
        function revealActiveTab() {
            var nav = tabs[activeIndex].parentElement;
            var tabBounds = tabs[activeIndex].getBoundingClientRect();
            var navBounds = nav.getBoundingClientRect();
            if (tabBounds.left < navBounds.left) nav.scrollLeft += tabBounds.left - navBounds.left;
            else if (tabBounds.right > navBounds.right) nav.scrollLeft += tabBounds.right - navBounds.right;
        }

        function activate(index, focus, updateHash) {
            tabs.forEach(function (tab, current) {
                var selected = current === index;
                tab.setAttribute('aria-selected', String(selected));
                tab.tabIndex = selected ? 0 : -1;
                panels[current].hidden = !selected;
                panels[current].setAttribute('role', 'tabpanel');
            });
            activeIndex = index;
            revealActiveTab();
            if (focus) {
                tabs[index].focus({preventScroll: true});
                tabs[index].scrollIntoView({block: 'nearest', inline: 'nearest'});
            }
            var section = panels[index].querySelector('section[id]');
            var fragment = '#' + (section ? section.id : panels[index].id);
            // Redirects inherit the submitted URL fragment, not the document's fragment.
            form.action = form.action.split('#')[0] + fragment;
            if (updateHash) history.replaceState(history.state, '', fragment);
        }

        function hashIndex() {
            var id;
            try { id = decodeURIComponent(location.hash.slice(1)); } catch (_) { return -1; }
            var target = document.getElementById(id);
            return panels.findIndex(function (panel) { return target && panel.contains(target); });
        }

        tabs.forEach(function (tab, index) {
            tab.addEventListener('click', function () { activate(index, false, true); });
            tab.addEventListener('keydown', function (event) {
                var next = index;
                if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
                else if (event.key === 'ArrowLeft') next = (index + tabs.length - 1) % tabs.length;
                else if (event.key === 'Home') next = 0;
                else if (event.key === 'End') next = tabs.length - 1;
                else return;
                event.preventDefault();
                activate(next, true, true);
            });
        });

        // Reveal the first invalid field before native validation focuses it.
        var validating = false;
        form.addEventListener('invalid', function (event) {
            if (validating) return;
            var index = panels.findIndex(function (panel) { return panel.contains(event.target); });
            if (index < 0) return;
            validating = true;
            activate(index, false, true);
            setTimeout(function () { validating = false; }, 0);
        }, true);
        window.addEventListener('hashchange', function () {
            var index = hashIndex();
            if (index >= 0) activate(index, false, false);
        });
        window.addEventListener('resize', revealActiveTab);
        if (document.fonts) document.fonts.ready.then(revealActiveTab);
        var initial = hashIndex();
        shell.hidden = false;
        activate(initial >= 0 ? initial : 0, false, false);
    });
}());
