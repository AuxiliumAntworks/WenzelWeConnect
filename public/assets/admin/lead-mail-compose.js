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
    var offerSearch = document.getElementById('leadMailOfferSearch');
    var offerId = document.getElementById('leadMailOfferId');
    var offerResults = document.getElementById('leadMailOfferResults');
    var offerClear = document.getElementById('leadMailOfferClear');
    var offerRequest = 0;
    var offerTimer = null;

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
        window.WenzelEditorVariables?.jodit(mailEditor, bodyTextarea);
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
        return fetch((function(){var field=document.querySelector('[name="_lead_tenant"]');return field?url+(url.indexOf('?')<0?'?':'&')+'tenant='+encodeURIComponent(field.value):url;})(), {credentials: 'same-origin', headers: {'Accept': 'application/json'}}).then(function (response) {
            if (!response.ok) throw new Error('HTTP ' + response.status);
            return response.json();
        });
    }

    customerResults.hidden=true;customerSearch.required=true;
    customerSearch.parentElement.querySelector('.uk-form-icon')?.remove();
    function resetCustomerContact(){resetOffer();clearTimeout(contactTimer);contactId.value='';contactSearch.value='';contactSearch.disabled=!customerId.value;close(contactResults);}
    WenzelCompanyPicker.mount({input:customerSearch,value:customerId,label:'Unternehmen *',
        search:async(q,signal)=>{const response=await fetch('/system/leads/customer-search?q='+encodeURIComponent(q)+(form.elements._lead_tenant?'&tenant='+encodeURIComponent(form.elements._lead_tenant.value):''),{signal,headers:{Accept:'application/json'}});if(!response.ok)throw Error();return (await response.json()).items||[];},
        onSelect:()=>{resetCustomerContact();contactSearch.focus();},onClear:resetCustomerContact
    });

    function resetOffer() {
        window.clearTimeout(offerTimer);
        offerRequest++;
        offerId.value = '';
        offerSearch.value = '';
        offerSearch.disabled = !(Number(customerId.value) > 0);
        offerClear.hidden = true;
        offerSearch.setCustomValidity('');
        close(offerResults);
    }

    function renderOffers() {
        var requestedCustomer = customerId.value;
        var query = offerSearch.value.trim().toLocaleLowerCase('de');
        var sequence = ++offerRequest;
        if (!(Number(requestedCustomer) > 0)) return;
        state(offerResults, 'Angebote werden gesucht …');
        request('/system/leads/customer-context?customer_id=' + encodeURIComponent(requestedCustomer)).then(function (data) {
            if (sequence !== offerRequest || requestedCustomer !== customerId.value) return;
            var items = (data.offers || []).filter(function (item) {
                return String(item.label || '').toLocaleLowerCase('de').includes(query);
            });
            offerResults.innerHTML = '';
            if (!items.length) {
                state(offerResults, 'Keine passenden Angebote gefunden.');
                return;
            }
            items.forEach(function (item) {
                offerResults.appendChild(resultButton({id: item.id, name: item.label, subline: 'Angebot des ausgewählten Kunden'}, 'offer', function () {
                    offerRequest++;
                    offerId.value = String(item.id);
                    offerSearch.value = item.label;
                    offerSearch.setCustomValidity('');
                    offerClear.hidden = false;
                    close(offerResults);
                }));
            });
            offerResults.classList.add('is-open');
        }).catch(function () {
            if (sequence === offerRequest && requestedCustomer === customerId.value) state(offerResults, 'Angebotssuche derzeit nicht verfügbar.');
        });
    }

    offerSearch.addEventListener('input', function () {
        offerId.value = '';
        offerRequest++;
        offerClear.hidden = !offerSearch.value;
        offerSearch.setCustomValidity(offerSearch.value.trim() ? 'Bitte ein Angebot aus der Trefferliste auswählen oder die Suche leeren.' : '');
        window.clearTimeout(offerTimer);
        offerTimer = window.setTimeout(renderOffers, 180);
    });
    offerSearch.addEventListener('focus', function () {
        if (!(Number(offerId.value) > 0)) renderOffers();
    });
    offerClear.addEventListener('click', resetOffer);

    function renderContacts() {
        if (!customerId.value) {
            state(contactResults, 'Bitte zuerst ein Unternehmen auswählen.');
            return;
        }
        state(contactResults, 'Ansprechpartner werden gesucht …');
        const requestedCustomer=customerId.value;
        request('/system/leads/contact-search?customer_id=' + encodeURIComponent(customerId.value) + '&q=' + encodeURIComponent(contactSearch.value.trim())).then(function (data) {
            if(requestedCustomer!==customerId.value)return;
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
        if (!offerResults.parentElement.contains(event.target)) { offerRequest++; close(offerResults); }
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
