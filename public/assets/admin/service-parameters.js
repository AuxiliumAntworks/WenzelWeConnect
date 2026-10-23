(function () {
    'use strict';
    var form = document.querySelector('[data-service-parameter-create]');
    if (!form) return;
    var kind = form.querySelector('[name="new_parameter[kind]"]');
    var unit = form.querySelector('[name="new_parameter[unit]"]');
    var preview = form.querySelector('[data-parameter-preview]');
    function update() {
        preview.textContent = (kind.value === 'percent' ? '25,00 % ' : '€ 25,00 ') + unit.value.trim();
    }
    form.querySelectorAll('button[type="submit"]').forEach(function (button) {
        button.addEventListener('click', function () {
            var creating = button.value === 'create';
            form.querySelector('[name="new_parameter[label]"]').required = creating;
            unit.required = creating;
        });
    });
    form.addEventListener('keydown', function (event) {
        if (event.key !== 'Enter' || event.isComposing || !event.target.matches('input[name^="new_parameter["]')) return;
        event.preventDefault();
        form.querySelector('[name="new_parameter[label]"]').required = true;
        unit.required = true;
        form.requestSubmit(form.querySelector('button[value="create"]'));
    });
    kind.addEventListener('change', update);
    unit.addEventListener('input', update);
    update();
}());
