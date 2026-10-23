(function () {
    'use strict';
    var picker = document.getElementById('offerBlockPickerForm');
    var target = document.getElementById('block-target-group');
    if (!picker || !target) return;
    var blocks = new Map((window.offerBlockPickerData || []).map(function (block) {
        return [String(block.id), block];
    }));
    var selection = document.getElementById('offerBlockPickerSelect');
    var choice = document.getElementById('destination-group-choice-form');

    function bindErrors(form) {
        var firstInvalid = null;
        function messageFor(field) {
            if (field === target) return document.getElementById('block-target-group-error');
            var id = field.id + '-error';
            var message = document.getElementById(id);
            if (!message) {
                message = document.createElement('div');
                message.id = id;
                message.className = 'w-small uk-text-danger';
                message.hidden = true;
                field.after(message);
            }
            return message;
        }
        function clear(field) {
            if (!field.matches('[aria-invalid="true"]')) return;
            var message = messageFor(field);
            message.hidden = true;
            field.removeAttribute('aria-invalid');
            var ids = (field.getAttribute('aria-describedby') || '').split(/\s+/).filter(function (id) {
                return id && id !== message.id;
            });
            if (ids.length) field.setAttribute('aria-describedby', ids.join(' '));
            else field.removeAttribute('aria-describedby');
        }
        form.addEventListener('invalid', function (event) {
            var field = event.target;
            event.preventDefault();
            var message = messageFor(field);
            message.textContent = field.validity.valueMissing
                ? (field === target || field.name === 'group_id' ? 'Bitte eine Leistungsgruppe auswählen.' : 'Bitte eine Leistung auswählen.')
                : field.validationMessage;
            message.hidden = false;
            field.setAttribute('aria-invalid', 'true');
            var ids = new Set((field.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean));
            ids.add(message.id);
            field.setAttribute('aria-describedby', Array.from(ids).join(' '));
            if (!firstInvalid) {
                firstInvalid = field;
                for (var parent = field.parentElement; parent; parent = parent.parentElement) {
                    if (parent.tagName === 'DETAILS') parent.open = true;
                }
                field.scrollIntoView({block: 'center'});
                field.focus({preventScroll: true});
                // Native constraint validation emits all invalid events synchronously.
                queueMicrotask(function () { firstInvalid = null; });
            }
        }, true);
        ['input', 'change'].forEach(function (type) {
            form.addEventListener(type, function (event) {
                var field = event.target;
                if (field.validity && (field.disabled || field.validity.valid)) clear(field);
            });
        });
        return clear;
    }
    var clearTarget = bindErrors(picker);
    var clearChoice = choice ? bindErrors(choice) : null;
    function updateRequired() {
        var block = blocks.get(selection.value);
        // Offer-wide basis blocks have no group. Repeated destinations choose
        // an existing or a new group explicitly in the established dialog.
        target.required = !block || (block.requires_service_group !== false
            && !(choice && block.code === 'route.destinations'));
        if (!target.required || target.value) clearTarget(target);
    }
    selection.addEventListener('change', updateRequired);
    document.getElementById('offerBlockPickerFilter').addEventListener('input', updateRequired);
    if (choice) choice.addEventListener('change', function () {
        choice.querySelectorAll('[aria-invalid="true"]').forEach(function (field) {
            if (field.disabled || field.validity.valid) clearChoice(field);
        });
    });
    updateRequired();
}());
