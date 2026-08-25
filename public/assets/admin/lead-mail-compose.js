(function () {
    'use strict';

    var form = document.querySelector('[data-lead-mail-compose]');
    if (!form) return;

    var customerSearch = document.getElementById('leadMailCustomerSearch');
    var customerId = document.getElementById('leadMailCustomerId');
    var customerResults = document.getElementById('leadMailCustomerResults');
    var contactSearch = document.getElementById('leadMailContactSearch');
    var contactId = document.getElementById('leadMailContactId');
    var contactResults = document.getElementById('leadMailContactResults');
    var customerTimer = null;
    var contactTimer = null;
    var mailEditor = null;

    var bodyTextarea = document.getElementById('leadExternalBody');
    if (bodyTextarea && typeof window.Jodit !== 'undefined') {
        mailEditor = window.Jodit.make(bodyTextarea, {
            height: 360,
            language: 'de',
            toolbarAdaptive: false,
            askBeforePasteHTML: false,
            askBeforePasteFromWord: false,
            defaultActionOnPaste: 'insert_clear_html',
            enter: 'P',
            buttons: ['bold', 'italic', 'underline', 'strikethrough', '|', 'ul', 'ol', '|', 'paragraph', 'align', 'link', 'hr', '|', 'eraser', 'undo', 'redo'],
            placeholder: 'Kundenmail verfassen …'
        });
    }

    function close(box) {
        box.classList.remove('is-open');
        box.innerHTML = '';
    }

    function state(box, message) {
        box.innerHTML = '';
        var item = document.createElement('div');
        item.className = 'w-lead-live-empty';
        item.textContent = message;
        box.appendChild(item);
        box.classList.add('is-open');
    }

    function initials(name) {
        var parts = String(name || '').trim().split(/\s+/).filter(Boolean);
        return ((parts[0] || 'U').charAt(0) + (parts.length > 1 ? parts[parts.length - 1].charAt(0) : '')).toUpperCase();
    }

    function resultButton(item, type, select) {
        var button = document.createElement('button');
        var avatar = document.createElement('span');
        var copy = document.createElement('span');
        var title = document.createElement('strong');
        var meta = document.createElement('span');
        button.type = 'button';
        button.className = 'w-lead-live-result';
        button.setAttribute('role', 'option');
        if (type === 'contact' && !item.email) {
            button.disabled = true;
            button.title = 'Bei diesem Ansprechpartner fehlt eine E-Mail-Adresse.';
        }
        avatar.className = 'w-lead-live-result__avatar' + (type === 'contact' ? ' contact' : '');
        avatar.textContent = initials(item.name);
        copy.className = 'w-lead-live-result__copy';
        title.textContent = item.name || (type === 'contact' ? 'Ansprechpartner' : 'Unternehmen');
        meta.textContent = type === 'contact' ? (item.subline || item.email || 'Keine E-Mail-Adresse hinterlegt') : (item.subline || 'Unternehmen');
        copy.appendChild(title);
        copy.appendChild(meta);
        button.appendChild(avatar);
        button.appendChild(copy);
        button.addEventListener('click', function () { select(item); });
        return button;
    }

    function request(url) {
        return fetch(url, {credentials: 'same-origin', headers: {'Accept': 'application/json'}}).then(function (response) {
            if (!response.ok) throw new Error('HTTP ' + response.status);
            return response.json();
        });
    }

    function renderCustomers() {
        var query = customerSearch.value.trim();
        if (query.length < 2) {
            state(customerResults, 'Mindestens zwei Zeichen eingeben.');
            return;
        }
        state(customerResults, 'Unternehmen werden gesucht …');
        request('/admin/leads/customer-search?q=' + encodeURIComponent(query)).then(function (data) {
            var items = data && data.items ? data.items : [];
            customerResults.innerHTML = '';
            if (!items.length) {
                state(customerResults, 'Keine passenden Unternehmen gefunden.');
                return;
            }
            items.forEach(function (item) {
                customerResults.appendChild(resultButton(item, 'customer', function (selected) {
                    customerId.value = String(selected.id || '');
                    customerSearch.value = selected.name || '';
                    contactId.value = '';
                    contactSearch.value = '';
                    contactSearch.disabled = !customerId.value;
                    close(customerResults);
                    contactSearch.focus();
                }));
            });
            customerResults.classList.add('is-open');
        }).catch(function () { state(customerResults, 'Unternehmenssuche derzeit nicht verfügbar.'); });
    }

    function renderContacts() {
        if (!customerId.value) {
            state(contactResults, 'Bitte zuerst ein Unternehmen auswählen.');
            return;
        }
        state(contactResults, 'Ansprechpartner werden gesucht …');
        request('/admin/leads/contact-search?customer_id=' + encodeURIComponent(customerId.value) + '&q=' + encodeURIComponent(contactSearch.value.trim())).then(function (data) {
            var items = data && data.items ? data.items : [];
            contactResults.innerHTML = '';
            if (!items.length) {
                state(contactResults, 'Keine passenden Ansprechpartner gefunden.');
                return;
            }
            items.forEach(function (item) {
                contactResults.appendChild(resultButton(item, 'contact', function (selected) {
                    if (!selected.email) return;
                    contactId.value = String(selected.id || '');
                    contactSearch.value = [selected.name || '', selected.email || ''].filter(Boolean).join(' · ');
                    close(contactResults);
                }));
            });
            contactResults.classList.add('is-open');
        }).catch(function () { state(contactResults, 'Kontaktsuche derzeit nicht verfügbar.'); });
    }

    customerSearch.addEventListener('input', function () {
        customerId.value = '';
        contactId.value = '';
        contactSearch.value = '';
        contactSearch.disabled = true;
        window.clearTimeout(customerTimer);
        customerTimer = window.setTimeout(renderCustomers, 180);
    });
    customerSearch.addEventListener('focus', function () {
        window.clearTimeout(customerTimer);
        customerTimer = window.setTimeout(renderCustomers, 80);
    });
    contactSearch.addEventListener('input', function () {
        contactId.value = '';
        window.clearTimeout(contactTimer);
        contactTimer = window.setTimeout(renderContacts, 180);
    });
    contactSearch.addEventListener('focus', function () {
        window.clearTimeout(contactTimer);
        contactTimer = window.setTimeout(renderContacts, 80);
    });
    document.addEventListener('click', function (event) {
        if (!customerResults.parentElement.contains(event.target)) close(customerResults);
        if (!contactResults.parentElement.contains(event.target)) close(contactResults);
    });
    form.addEventListener('submit', function (event) {
        if (mailEditor) mailEditor.synchronizeValues();
        if (!customerId.value || !contactId.value) {
            event.preventDefault();
            window.UIkit && window.UIkit.notification({message: 'Bitte Unternehmen und Ansprechpartner aus den Trefferlisten auswählen.', status: 'warning'});
            (!customerId.value ? customerSearch : contactSearch).focus();
        }
    });
}());
