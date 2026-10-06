(function () {
    document.addEventListener('DOMContentLoaded', function () {
        var picker = document.querySelector('[data-mail-header-logo-picker]');
        var input = document.getElementById('system_mail_template_logo_url');
        if (!picker || !input) return;
        function sync() {
            picker.disabled = input.disabled;
            picker.value = Array.from(picker.options).some(function (option) { return option.value === input.value; }) ? input.value : '';
            picker.title = picker.selectedOptions[0]?.textContent || ''; 
        }
        picker.addEventListener('change', function () {
            if (picker.disabled || !picker.value) return;
            input.value = picker.value;
            input.dispatchEvent(new Event('input', {bubbles: true}));
            input.dispatchEvent(new Event('change', {bubbles: true}));
        });
        input.addEventListener('input', sync);
        input.addEventListener('change', sync);
        new MutationObserver(sync).observe(input, {attributes: true, attributeFilter: ['disabled']});
        sync();
    });
}());
