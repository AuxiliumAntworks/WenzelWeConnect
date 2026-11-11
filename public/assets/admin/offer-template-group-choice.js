(function () {
    'use strict';
    // Nutzerauftrag 10.11.2026: Vorlage in vorhandene oder mit neuer Leistungsgruppe einfügen.
    var form = document.getElementById('offerTemplateLoadForm');
    var modal = document.getElementById('offer-template-group-choice');
    var choice = document.getElementById('template-group-choice-form');
    var dataElement = document.getElementById('template-group-choice-data');
    if (!form || !modal || !choice || !dataElement) return;
    var data = JSON.parse(dataElement.textContent);
    var existing = document.getElementById('template-existing-group');
    var existingFields = choice.querySelector('[data-template-existing]');
    var submit = form.querySelector('button[type="submit"]');
    var confirmed = false;
    var sending = false;
    // The dialog replaces the browser confirmation of the unchanged form.
    form.removeAttribute('onsubmit');
    form.onsubmit = null;

    function updateChoice() {
        var isNew = choice.elements.template_group_choice.value === 'new';
        existingFields.hidden = isNew;
        existing.disabled = isNew;
    }
    choice.addEventListener('change', updateChoice);
    modal.addEventListener('shown', function (event) {
        if (event.target === modal) choice.querySelector('input[type="radio"]:checked').focus();
    });
    modal.addEventListener('hidden', function (event) {
        if (event.target === modal && !sending && submit) submit.focus();
    });
    form.addEventListener('submit', function (event) {
        if (sending) { event.preventDefault(); return; }
        if (confirmed) { sending = true; return; }
        event.preventDefault();
        if (!window.UIkit || typeof window.UIkit.modal !== 'function') {
            window.alert('Die Leistungsgruppenauswahl konnte nicht geöffnet werden. Bitte die Seite neu laden.');
            return;
        }
        var requested = data.restored.group_id || '';
        existing.value = Array.from(existing.options).some(function (option) { return option.value !== '' && option.value === requested; }) ? requested : '';
        choice.elements.template_group_choice.value = data.restored.template_group_choice === 'new' ? 'new' : 'existing';
        updateChoice();
        window.UIkit.modal(modal).show();
    });
    choice.addEventListener('submit', function (event) {
        event.preventDefault();
        if (sending || !choice.reportValidity()) return;
        var values = new FormData(choice);
        form.querySelectorAll('[data-template-choice-input]').forEach(function (input) { input.remove(); });
        ['template_group_choice', 'group_id'].forEach(function (name) {
            if (!values.has(name)) return;
            var input = document.createElement('input');
            input.type = 'hidden'; input.name = name; input.value = values.get(name);
            input.dataset.templateChoiceInput = '1'; form.appendChild(input);
        });
        confirmed = true;
        form.requestSubmit(submit);
        if (sending) choice.querySelector('button[type="submit"]').disabled = true;
        else confirmed = false;
    });
}());
