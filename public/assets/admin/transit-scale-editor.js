(function () {
    function bindRows(editor) {
        editor.addEventListener('click', function (event) {
            var add = event.target.closest('[data-transit-scale-add]');
            var remove = event.target.closest('[data-transit-scale-remove]');
            if (!add && !remove) return;
            var scale = (add || remove).closest('[data-transit-scale]');
            var list = scale.querySelector('[data-transit-scale-rows]');
            if (add) {
                var index = Number(scale.dataset.nextIndex || 0);
                scale.dataset.nextIndex = String(index + 1);
                var wrapper = document.createElement('div');
                wrapper.innerHTML = scale.querySelector('template').innerHTML.replaceAll('__INDEX__', String(index));
                var row = wrapper.firstElementChild;
                list.appendChild(row);
                row.querySelector('input').focus();
                scale.querySelector('[data-transit-scale-status]').textContent = 'Staffelzeile ergänzt. Noch nicht gespeichert.';
            } else {
                var removed = remove.closest('[data-transit-scale-row]');
                var next = removed.nextElementSibling || removed.previousElementSibling;
                removed.remove();
                (next ? next.querySelector('input') : scale.querySelector('[data-transit-scale-add]')).focus();
                scale.querySelector('[data-transit-scale-status]').textContent = 'Staffelzeile entfernt. Noch nicht gespeichert.';
            }
        });
    }

    document.querySelectorAll('[data-transit-time-service-editor]').forEach(function (editor) {
        if (editor.dataset.scaleBound === '1') return;
        editor.dataset.scaleBound = '1';
        var select = editor.querySelector('[data-transit-time-service-select]');
        function sync() {
            editor.querySelectorAll('[data-transit-scale]').forEach(function (scale) {
                scale.disabled = scale.dataset.transitScale !== select.value;
            });
        }
        if (!select) return;
        select.addEventListener('change', sync);
        sync();
        bindRows(editor);
    });

    // Weitere Laufzeiten: jede Laufzeit hat ihre eigene, immer aktive Staffel.
    document.querySelectorAll('[data-transit-scale-editor]').forEach(function (editor) {
        if (editor.dataset.scaleBound === '1') return;
        editor.dataset.scaleBound = '1';
        bindRows(editor);
    });
})();
