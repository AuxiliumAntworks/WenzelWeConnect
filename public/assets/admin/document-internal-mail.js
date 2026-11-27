/* Nutzerauftrag 26.11.2026: Empfängerlisten An/CC/BCC mit der gemeinsamen Livesuche (company-picker), mehrere Personen je Liste. */
(() => {
    'use strict';
    const enhance = select => window.WenzelCompanyPicker?.enhanceSelect(select, {kind: 'contact'});
    const init = () => document.querySelectorAll('[data-document-internal-mail] [data-recipient-list]').forEach(list => {
        const choices = list.querySelector('[data-recipient-choices]');
        const add = list.querySelector('[data-recipient-add]');
        const errorId = list.dataset.fieldError || '';
        const refresh = () => choices.querySelectorAll('[data-recipient-remove]').forEach(button => { button.hidden = choices.children.length === 1; });
        const markInvalid = () => {
            if (!errorId) return;
            const input = choices.querySelector('.wc-company-picker input, select');
            input?.setAttribute('aria-invalid', 'true'); input?.setAttribute('aria-describedby', errorId);
        };
        const clearInvalid = () => {
            if (!errorId || ![...choices.querySelectorAll('select')].some(select => select.value !== '')) return;
            choices.querySelectorAll('[aria-invalid]').forEach(el => el.removeAttribute('aria-invalid'));
            document.getElementById(errorId)?.remove();
        };
        choices.querySelectorAll('select').forEach(enhance);
        add.hidden = false;
        add.addEventListener('click', () => {
            const choice = choices.firstElementChild.cloneNode(true);
            const select = choice.querySelector('select');
            choice.querySelectorAll('.wc-company-picker').forEach(picker => picker.remove());
            choice.querySelectorAll('[aria-invalid]').forEach(el => el.removeAttribute('aria-invalid'));
            select.value = ''; select.hidden = false; select.tabIndex = 0; delete select.dataset.companyPickerReady;
            choices.appendChild(choice);
            const picker = enhance(select);
            refresh();
            (picker?.root.querySelector('input') || select).focus();
        });
        choices.addEventListener('click', event => {
            const button = event.target.closest('[data-recipient-remove]');
            if (!button || choices.children.length === 1) return;
            button.closest('.wc-recipient-choice').remove(); refresh();
        });
        choices.addEventListener('change', clearInvalid);
        refresh(); markInvalid();
    });
    const focusFirstError = () => {
        const field = document.querySelector('[data-document-internal-mail] [aria-invalid="true"]');
        if (!field) return;
        field.scrollIntoView({block: 'center'}); field.focus({preventScroll: true});
    };
    const validate = form => form.addEventListener('submit', event => {
        const list = form.querySelector('[data-recipient-list="to_user_ids"]');
        if (list && ![...list.querySelectorAll('select')].some(select => select.value !== '')) {
            event.preventDefault();
            const input = list.querySelector('.wc-company-picker input, select');
            let error = document.getElementById('document-mail-to_user_ids-error');
            if (!error) { error = document.createElement('div'); error.className = 'wc-field__error'; error.id = 'document-mail-to_user_ids-error'; error.setAttribute('role', 'alert'); error.textContent = 'Bitte mindestens einen Empfänger auswählen.'; list.querySelector('[data-recipient-add]').parentElement.after(error); }
            list.dataset.fieldError = error.id;
            input?.setAttribute('aria-invalid', 'true'); input?.setAttribute('aria-describedby', error.id);
            focusFirstError();
        }
    });
    const start = () => { init(); document.querySelectorAll('[data-document-internal-mail]').forEach(validate); focusFirstError(); };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
