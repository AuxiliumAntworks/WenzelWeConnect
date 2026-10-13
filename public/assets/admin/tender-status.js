(function () {
    'use strict';
    document.querySelectorAll('[data-tender-status-form]').forEach(form => {
        const select = form.querySelector('[name="status_code"]');
        const resume = form.querySelector('[data-status-resume]');
        const reasonField = form.querySelector('[data-status-reason]');
        const reasonArea = reasonField || form.querySelector('[data-status-lost]');
        const reasonInput = reasonArea && reasonArea.querySelector('[name="reason"]');
        const reasonLabel = reasonArea && reasonArea.querySelector('[data-status-reason-label]');
        const reasonStatus = () => select.value === 'draft' ? 'Entwurf' : (select.value === 'not_offered' ? 'Nicht angeboten' : 'Verloren');
        const validateReason = () => {
            if (reasonInput) reasonInput.setCustomValidity(reasonInput.required && !reasonInput.value.trim() ? 'Bitte einen Grund für den Status „' + reasonStatus() + '“ angeben.' : '');
        };
        if (reasonInput) reasonInput.addEventListener('input', validateReason);
        const stop = form.querySelector('[data-status-stop]');
        const update = () => {
            const reopening = form.dataset.currentStatus === 'not_offered' && select.value === 'draft';
            if (resume) {
                resume.hidden = !reopening;
                resume.querySelector('textarea').required = reopening;
            }
            if (reasonArea) {
                const needsReason = select.value !== form.dataset.currentStatus && (select.value === 'lost' || (reasonField && (select.value === 'not_offered' || (form.dataset.currentStatus === 'done' && select.value === 'draft'))));
                reasonArea.hidden = !needsReason;
                reasonInput.required = Boolean(needsReason);
                reasonInput.setAttribute('aria-required', String(Boolean(needsReason)));
                if (reasonLabel) reasonLabel.textContent = 'Grund für „' + reasonStatus() + '“';
                validateReason();
            }
            if (stop) stop.hidden = select.value !== 'not_offered' || form.dataset.currentStatus === 'not_offered';
        };
        select.addEventListener('change', update);
        update();
    });
})();
