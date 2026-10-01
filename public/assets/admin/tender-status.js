(function () {
    'use strict';
    document.querySelectorAll('[data-tender-status-form]').forEach(form => {
        const select = form.querySelector('[name="status_code"]');
        const resume = form.querySelector('[data-status-resume]');
        const stop = form.querySelector('[data-status-stop]');
        const update = () => {
            const reopening = form.dataset.currentStatus === 'not_offered' && select.value === 'draft';
            if (resume) {
                resume.hidden = !reopening;
                resume.querySelector('textarea').required = reopening;
            }
            if (stop) stop.hidden = select.value !== 'not_offered' || form.dataset.currentStatus === 'not_offered';
        };
        select.addEventListener('change', update);
        update();
    });
})();
