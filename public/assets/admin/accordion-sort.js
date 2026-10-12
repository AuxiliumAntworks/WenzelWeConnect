(function () {
    'use strict';
    if (window.WcAccordionSort) return;
    var bindings = new WeakMap();

    function bind(root, options) {
        if (!root) return;
        if (bindings.has(root)) return bindings.get(root);
        var session = null, frame = 0, suppressClickUntil = 0;
        var status = document.createElement('span');
        status.className = 'wc-visually-hidden';
        status.setAttribute('role', 'status');
        status.setAttribute('aria-live', 'polite');
        root.appendChild(status);

        function rows() {
            return Array.from(root.children).filter(function (el) { return el.matches(options.itemSelector); });
        }
        function itemFor(handle) {
            var item = handle && handle.closest(options.itemSelector);
            return item && item.parentElement === root ? item : null;
        }
        function announce(item) {
            var items = rows(), title = item.querySelector('.wc-accordion__title');
            status.textContent = (title ? title.textContent : 'Eintrag') + ': Position ' + (items.indexOf(item) + 1) + ' von ' + items.length;
        }
        function changed(item) {
            options.onChange();
            refresh();
            announce(item);
            root.dispatchEvent(new Event('change', {bubbles: true}));
        }
        function refresh() {
            var items = rows();
            items.forEach(function (item) {
                var handle = item.querySelector('[data-accordion-sort-handle]');
                if (!handle) return;
                handle.disabled = items.length < 2;
                var title = item.querySelector('.wc-accordion__title');
                handle.setAttribute('aria-label', (title ? title.textContent : 'Eintrag') + ': Reihenfolge ändern');
                if (!session || session.handle !== handle) handle.setAttribute('aria-pressed', 'false');
            });
        }
        function start(item, handle, pointer) {
            finish(false);
            session = {item: item, handle: handle, before: rows(), next: item.nextSibling, pointer: pointer, active: !pointer};
            handle.focus({preventScroll: true});
            if (!pointer) {
                handle.setAttribute('aria-pressed', 'true');
                item.classList.add('wc-accordion--sorting');
                status.textContent = 'Mit Pfeil auf/ab verschieben, mit Eingabe bestätigen oder mit Escape abbrechen.';
            }
        }
        function finish(cancel, restoreFocus) {
            if (!session) return;
            var old = session;
            session = null;
            cancelAnimationFrame(frame);
            if (cancel && old.item.parentElement === root) {
                root.insertBefore(old.item, old.next && old.next.parentElement === root ? old.next : null);
            }
            old.item.classList.remove('wc-accordion--sorting');
            old.handle.setAttribute('aria-pressed', 'false');
            if (old.pointer && root.hasPointerCapture(old.pointer.id)) root.releasePointerCapture(old.pointer.id);
            if (old.pointer && old.active) suppressClickUntil = Date.now() + 400;
            var now = rows();
            if (now.some(function (item, i) { return old.before[i] !== item; })) changed(old.item);
            else if (cancel) status.textContent = 'Verschieben abgebrochen.';
            if (restoreFocus !== false) old.handle.focus({preventScroll: true});
        }
        function placeAt(y) {
            var others = rows().filter(function (item) { return item !== session.item; });
            if (!others.length) return;
            var before = others.find(function (item) {
                var summary = item.querySelector(':scope > summary');
                var rect = (summary || item).getBoundingClientRect();
                return y < rect.top + rect.height / 2;
            });
            root.insertBefore(session.item, before || others[others.length - 1].nextSibling);
            session.handle.focus({preventScroll: true});
        }
        function scrollFrame() {
            if (!session || !session.pointer || !session.active) return;
            var scroller = root.parentElement;
            while (scroller && !(scroller.scrollHeight > scroller.clientHeight && /auto|scroll/.test(getComputedStyle(scroller).overflowY))) scroller = scroller.parentElement;
            scroller = scroller || document.scrollingElement;
            var viewport = scroller === document.scrollingElement;
            var bounds = viewport ? {top: 0, bottom: innerHeight} : scroller.getBoundingClientRect();
            var y = session.pointer.y;
            var delta = y < bounds.top + 40 ? -12 : (y > bounds.bottom - 40 ? 12 : 0);
            if (delta) {
                var previous = scroller.scrollTop;
                scroller.scrollTop += delta;
                if (scroller.scrollTop !== previous) placeAt(y);
            }
            frame = requestAnimationFrame(scrollFrame);
        }
        root.addEventListener('pointerdown', function (event) {
            var handle = event.target.closest('[data-accordion-sort-handle]'), item = itemFor(handle);
            if (!item || handle.disabled || event.button !== 0 || !event.isPrimary) return;
            event.preventDefault();
            start(item, handle, {id: event.pointerId, x: event.clientX, startY: event.clientY, y: event.clientY});
            root.setPointerCapture(event.pointerId);
        });
        root.addEventListener('pointermove', function (event) {
            if (!session || !session.pointer || event.pointerId !== session.pointer.id) return;
            session.pointer.y = event.clientY;
            if (!session.active && Math.hypot(event.clientX - session.pointer.x, event.clientY - session.pointer.startY) < 5) return;
            event.preventDefault();
            if (!session.active) {
                session.active = true;
                session.item.classList.add('wc-accordion--sorting');
                frame = requestAnimationFrame(scrollFrame);
            }
            placeAt(event.clientY);
        });
        root.addEventListener('pointerup', function (event) {
            if (session && session.pointer && event.pointerId === session.pointer.id) finish(false);
        });
        ['pointercancel', 'lostpointercapture'].forEach(function (name) {
            root.addEventListener(name, function (event) {
                if (session && session.pointer && event.pointerId === session.pointer.id) finish(true);
            });
        });
        root.addEventListener('click', function (event) {
            var handle = event.target.closest('[data-accordion-sort-handle]'), item = itemFor(handle);
            if (!item) return;
            event.preventDefault();
            event.stopPropagation();
            if (handle.disabled || (event.detail && Date.now() < suppressClickUntil)) return;
            if (session && session.handle === handle && !session.pointer) finish(false);
            else start(item, handle, null);
        });
        root.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && session) { event.preventDefault(); event.stopPropagation(); finish(true); return; }
            var handle = event.target.closest('[data-accordion-sort-handle]'), item = itemFor(handle);
            if (!item || handle.disabled || !['ArrowUp', 'ArrowDown', 'Home', 'End'].includes(event.key)) return;
            event.preventDefault();
            event.stopPropagation();
            if (session && session.pointer) return;
            var items = rows(), index = items.indexOf(item);
            var next = event.key === 'Home' ? 0 : event.key === 'End' ? items.length - 1 : index + (event.key === 'ArrowUp' ? -1 : 1);
            if (next < 0 || next >= items.length || next === index) return;
            root.insertBefore(item, next > index ? items[next].nextSibling : items[next]);
            handle.focus({preventScroll: true});
            if (session) announce(item);
            else changed(item);
        });
        document.addEventListener('focusin', function (event) {
            if (session && !session.pointer && event.target !== session.handle) finish(false, false);
        });
        // Commit an active keyboard move before other form submit handlers serialize fields.
        if (root.closest('form')) root.closest('form').addEventListener('submit', function () { finish(false, false); }, true);
        window.addEventListener('blur', function () { finish(true, false); });
        var api = {refresh: refresh};
        bindings.set(root, api);
        refresh();
        return api;
    }
    window.WcAccordionSort = {bind: bind};
})();
