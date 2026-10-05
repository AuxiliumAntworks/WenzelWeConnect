(function () {
    'use strict';

    var seconds = document.querySelector('[name="toast_duration_seconds"]');
    var milliseconds = document.getElementById('toast-duration-ms');
    function syncToastDuration() {
        if (!seconds || !milliseconds) return;
        var value = parseFloat(String(seconds.value).replace(',', '.'));
        if (!Number.isFinite(value)) value = 5;
        milliseconds.value = String(Math.round(Math.max(1.5, Math.min(30, value)) * 1000));
    }
    if (seconds) {
        seconds.addEventListener('input', syncToastDuration);
        if (seconds.form) seconds.form.addEventListener('submit', syncToastDuration);
        syncToastDuration();
    }

    document.querySelectorAll('.wc-color-input').forEach(function (input) {
        function syncColor() {
            var valueLabel = input.parentElement && input.parentElement.querySelector('small');
            if (valueLabel) valueLabel.textContent = input.value.toUpperCase();
            var cssVariable = input.getAttribute('data-button-css-variable');
            var preview = input.closest('[data-button-variant-preview]');
            if (cssVariable && preview) preview.style.setProperty(cssVariable, input.value);
        }
        input.addEventListener('input', syncColor);
        input.addEventListener('change', syncColor);
    });

    function openHashSection() {
        var hash = window.location.hash;
        if (!hash) return;
        var section = document.getElementById(hash.slice(1));
        if (section && section.tagName === 'DETAILS') section.open = true;
    }
    window.addEventListener('hashchange', openHashSection);
    openHashSection();

    document.querySelectorAll('.wc-file-picker__input[data-preview-target]').forEach(function (input) {
        input.addEventListener('change', function () {
            var file = input.files && input.files[0];
            var target = document.getElementById(input.getAttribute('data-preview-target'));
            if (!file || !target) return;
            if (target.hasAttribute('data-mail-logo-preview')) {
                target.querySelectorAll('[data-mail-logo-sample]').forEach(function (sample) {
                    var previewUrl = URL.createObjectURL(file);
                    var preview = document.createElement('img');
                    preview.alt = 'Neues Logo für Mail';
                    preview.style.cssText = 'width:min(220px,80%);height:72px;object-fit:contain';
                    preview.onload = preview.onerror = function () { URL.revokeObjectURL(previewUrl); };
                    preview.src = previewUrl;
                    sample.replaceChildren(preview);
                });
                return;
            }
            var url = URL.createObjectURL(file);
            var image = document.createElement('img');
            image.alt = 'Neue Icon-Vorschau';
            image.src = url;
            if (target.classList.contains('wc-design-upload__preview--brand')) {
                image.style.width = 'min(220px, 80%)';
                image.style.height = '72px';
                image.style.objectFit = 'contain';
            }
            image.onload = function () { URL.revokeObjectURL(url); };
            target.replaceChildren(image);
        });
    });
}());
