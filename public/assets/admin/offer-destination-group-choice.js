(function () {
    'use strict';
    var picker = document.getElementById('offerBlockPickerForm');
    var modal = document.getElementById('offer-destination-group-choice');
    var choice = document.getElementById('destination-group-choice-form');
    var dataElement = document.getElementById('destination-group-choice-data');
    if (!picker || !modal || !choice || !dataElement) return;
    var data = JSON.parse(dataElement.textContent);
    var target = document.getElementById('block-target-group');
    var existing = document.getElementById('destination-existing-group');
    var kind = document.getElementById('destination-new-kind');
    var title = document.getElementById('destination-new-title');
    var existingFields = choice.querySelector('[data-destination-existing]');
    var newFields = choice.querySelector('[data-destination-new]');
    var submit = document.getElementById('offerBlockPickerSubmit');
    var confirmed = false;
    var sending = false;

    function updateChoice() {
        var isNew = choice.elements.destination_group_choice.value === 'new';
        existingFields.hidden = isNew;
        existing.disabled = isNew;
        newFields.hidden = !isNew;
        newFields.disabled = !isNew;
    }
    choice.addEventListener('change', updateChoice);
    modal.addEventListener('shown', function (event) {
        if (event.target === modal) choice.querySelector('input[type="radio"]:checked').focus();
    });
    modal.addEventListener('hidden', function (event) {
        if (event.target === modal && !sending) submit.focus();
    });
    picker.addEventListener('submit', function (event) {
        if (sending) { event.preventDefault(); return; }
        if (confirmed) { sending = true; return; }
        var blockId = document.getElementById('offerBlockPickerBlockId').value;
        if (!Object.prototype.hasOwnProperty.call(data.libraries, blockId)) return;
        event.preventDefault();
        if (!window.UIkit || typeof window.UIkit.modal !== 'function') {
            document.getElementById('offerBlockPickerInfo').textContent = 'Die Leistungsgruppenauswahl konnte nicht geöffnet werden. Bitte die Seite neu laden.';
            return;
        }
        var allowed = data.libraries[blockId];
        Array.from(existing.options).forEach(function (option) {
            // Legacy logistics headings have no kind and accept every non-basis block.
            var unavailable = option.value !== '' && !option.dataset.legacyGroup && allowed.length > 0 && allowed.indexOf(option.dataset.kind) < 0;
            option.disabled = unavailable;
            option.hidden = unavailable;
        });
        Array.from(kind.options).forEach(function (option) {
            option.disabled = allowed.length > 0 && allowed.indexOf(option.value) < 0;
            option.hidden = option.disabled;
        });
        var candidates = Array.from(existing.options).filter(function (option) { return option.value && !option.disabled; });
        var requested = target.value && target.value !== '0' ? target.value : data.restored.group_id;
        var selected = candidates.find(function (option) { return option.value === requested; });
        existing.value = selected ? selected.value : '';
        choice.elements.destination_group_choice.value = data.restored.destination_group_choice === 'new' ? 'new' : 'existing';
        var initialKind = data.restored.kind || selected?.dataset.kind;
        kind.value = Array.from(kind.options).some(function (option) { return option.value === initialKind && !option.disabled; })
            ? initialKind : (data.restored.kind ? '' : (Array.from(kind.options).find(function (option) { return !option.disabled; })?.value || ''));
        title.value = data.restored.title || '';
        updateChoice();
        window.UIkit.modal(modal).show();
    });
    choice.addEventListener('submit', function (event) {
        event.preventDefault();
        if (sending || !choice.reportValidity()) return;
        var values = new FormData(choice);
        picker.querySelectorAll('[data-destination-choice-input]').forEach(function (input) { input.remove(); });
        if (values.get('destination_group_choice') === 'existing') target.value = values.get('group_id');
        else target.value = '';
        ['destination_group_choice','kind','title'].forEach(function (name) {
            if (!values.has(name)) return;
            var input = document.createElement('input');
            input.type = 'hidden'; input.name = name; input.value = values.get(name);
            input.dataset.destinationChoiceInput = '1'; picker.appendChild(input);
        });
        confirmed = true;
        picker.requestSubmit(submit);
        if (sending) choice.querySelector('button[type="submit"]').disabled = true;
        else confirmed = false;
    });
}());
