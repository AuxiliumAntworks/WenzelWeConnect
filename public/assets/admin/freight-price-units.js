(function () {
    'use strict';
    var form = document.querySelector('[data-price-units-form]');
    if (!form) return;
    var fields = Array.from(form.querySelectorAll('[required]'));
    function mark(field) {
        var valid = field.checkValidity() && (field.type === 'number' || field.value.trim() !== '');
        field.toggleAttribute('aria-invalid', !valid);
        if (!valid) field.setAttribute('aria-invalid', 'true');
        var message = document.getElementById(field.getAttribute('aria-describedby'));
        if (message) message.hidden = valid;
        return valid;
    }
    function focus(field) {
        for (var parent = field.parentElement; parent; parent = parent.parentElement) {
            if (parent.tagName === 'DETAILS') parent.open = true;
        }
        field.scrollIntoView({ block: 'center' });
        field.focus({ preventScroll: true });
    }
    fields.forEach(function (field) { field.addEventListener('input', function () { mark(field); }); });
    form.addEventListener('submit', function (event) {
        var invalid = fields.filter(function (field) { return !mark(field); });
        if (invalid.length) { event.preventDefault(); focus(invalid[0]); }
    });
    var serverInvalid = form.querySelector('[aria-invalid="true"]');
    if (serverInvalid) focus(serverInvalid);
}());
