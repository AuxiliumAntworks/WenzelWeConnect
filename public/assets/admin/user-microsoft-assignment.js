(() => {
    'use strict';
    document.querySelectorAll('[data-user-microsoft-assignment]').forEach((root) => {
        const form = root.closest('form');
        const tenants = Array.from(root.querySelectorAll('[data-microsoft-tenant]'));
        const visibility = () => {
            const sysadmin = form.querySelector('[data-user-tenant-assignment]')?.dataset.sysadmin === '1';
            // One tenant per user (09.11.2026): the chosen tenant replaces the former checkbox list.
            const allowed = new Set(Array.from(form.querySelectorAll('[name="tenant_id"]')).map(select => select.value).filter(Boolean));
            tenants.forEach(group => {
                group.hidden = !sysadmin && !allowed.has(group.dataset.microsoftTenant) && group.dataset.hasBinding !== '1';
            });
        };
        form.querySelectorAll('[name="tenant_id"]').forEach(select => select.addEventListener('change', visibility));
        tenants.forEach((group) => {
            const account = group.querySelector('[data-microsoft-connection]');
            const sources = Array.from(group.querySelectorAll('[data-microsoft-source]'));
            const mailbox = sources.find(select => select.dataset.microsoftSource === 'mailbox');
            let mailboxRequired = group.dataset.hasBinding !== '1';
            const error = group.querySelector('[data-microsoft-error]');
            const refresh = group.querySelector('[data-microsoft-refresh]');
            let pending = null;
            const validate = () => {
                const enabled = account.value !== '0';
                refresh.disabled = !enabled || pending !== null;
                refresh.setAttribute('aria-busy', pending !== null ? 'true' : 'false');
                sources.forEach(select => {
                    select.required = enabled && (select.dataset.microsoftSource !== 'mailbox' || mailboxRequired);
                    select.disabled = !enabled;
                });
                const appointment = sources.find(select => select.dataset.microsoftSource === 'appointments');
                const leads = sources.find(select => select.dataset.microsoftSource === 'leads');
                leads.setCustomValidity(enabled && leads.value && leads.value === appointment.value ? 'Bitte zwei verschiedene Kalender auswählen.' : '');
            };
            const options = (select, rows, key, label) => {
                const previous = select.value;
                const placeholder = select.options[0].cloneNode(true);
                select.replaceChildren(placeholder);
                rows.forEach(row => {
                    const option = document.createElement('option');
                    option.value = String(row[key]);
                    const duplicate = label === 'name' && rows.filter(other => other.name === row.name).length > 1;
                    option.textContent = row[label] + (duplicate ? ' · ' + (row.owner ? row.owner + ' · ' : '') + '…' + option.value.slice(-12) : '');
                    option.title = row[label] + (row.owner ? ' · ' + row.owner : '') + (duplicate ? ' · ' + option.value : '');
                    select.append(option);
                });
                select.value = Array.from(select.options).some(option => option.value === previous) ? previous : '';
            };
            const load = async (clear, notify = false) => {
                pending?.abort();
                pending = null;
                if (clear) sources.forEach(select => select.replaceChildren(select.options[0].cloneNode(true)));
                error.hidden = true;
                validate();
                if (account.value === '0') return;
                if (notify && !mailbox.value) {
                    mailboxRequired = true; validate();
                    error.textContent = 'Bitte zuerst das Postfach für diesen Mandanten auswählen.';
                    error.hidden = false; group.open = true; return;
                }
                const controller = new AbortController(); pending = controller;
                validate();
                try {
                    const url = new URL(root.dataset.catalogUrl, window.location.origin);
                    url.searchParams.set('user_id', root.dataset.userId);
                    url.searchParams.set('connection_id', account.value);
                    url.searchParams.set('mailbox_id', mailbox.value || '0');
                    const request = {credentials:'same-origin', signal:controller.signal, headers:{Accept:'application/json'}};
                    if (notify) {
                        const body = new URLSearchParams({user_id:root.dataset.userId, tenant_id:group.dataset.microsoftTenant,
                            connection_id:account.value, mailbox_id:mailbox.value,
                            expected:form.querySelector('[name="microsoft_assignment_expected"]').value,
                            _csrf:form.querySelector('[name="_csrf"]').value});
                        request.method = 'POST'; request.body = body;
                    }
                    const response = await fetch(url, request);
                    const data = await response.json();
                    if (!response.ok) throw new Error(data.error || 'Die Microsoft-Auswahl konnte nicht geladen werden.');
                    if (pending !== controller) return;
                    if (!Array.isArray(data.calendars) || !Array.isArray(data.mailboxes)) throw new Error('Die Microsoft-Auswahl konnte nicht geladen werden. Bitte erneut versuchen.');
                    sources.forEach(select => {
                        if (select === mailbox) options(select, data.mailboxes, 'id', 'mailbox_address');
                        else {
                            options(select, mailbox.value || !clear ? data.calendars : [], 'id', 'name');
                            const suggested = data.selection?.[select.dataset.microsoftSource];
                            if (!select.value && suggested && Array.from(select.options).some(option => option.value === suggested)) select.value = suggested;
                        }
                    });
                    if (notify) {
                        const message = {
                            status: 'success',
                            title: 'Microsoft-Auswahl geladen',
                            message: data.calendars.length + ' Kalender und ' + data.mailboxes.length + ' Postfächer geladen. ' + (data.created?.length ? data.created.length + ' fehlende Kalender im gewählten Postfach angelegt. ' : '') + 'Die Zuordnung wird erst mit „Speichern“ übernommen.'
                        };
                        if (window.WenzelToast) window.WenzelToast.show(message);
                        else (window.WenzelToastQueue ||= []).push(message);
                    }
                } catch (reason) {
                    if (reason.name === 'AbortError' || pending !== controller) return;
                    error.textContent = reason.message; error.hidden = false; group.open = true;
                } finally {
                    if (pending === controller) { pending = null; validate(); }
                }
            };
            account.addEventListener('change', () => { mailboxRequired = true; return load(true); });
            mailbox.addEventListener('change', () => {
                mailboxRequired = true;
                sources.filter(select => select !== mailbox).forEach(select => select.replaceChildren(select.options[0].cloneNode(true)));
                return load(false);
            });
            sources.forEach(select => {
                if (select !== mailbox) select.addEventListener('change', validate);
                select.addEventListener('invalid', () => { group.open = true; });
            });
            refresh.addEventListener('click', () => load(false, true));
            validate();
            if (sources.some(select => select.dataset.needsLoad === '1')) load(false);
        });
        visibility();
    });
})();
