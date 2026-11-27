(function () {
    'use strict';

    var contexts = Array.from(document.querySelectorAll('[data-document-live-context]'));
    if (!contexts.length) return;

    function escapeHtml(value) {
        return String(value || '').replace(/[&<>"']/g, function (character) {
            return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'}[character];
        });
    }

    function initials(value) {
        var parts = String(value || '').trim().split(/\s+/).filter(Boolean);
        return ((parts[0] || 'K').charAt(0) + (parts.length > 1 ? parts[parts.length - 1].charAt(0) : '')).toUpperCase();
    }

    function normalize(value) {
        return String(value || '').toLocaleLowerCase('de-DE').normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();
    }

    function fetchJson(url) {
        return fetch(url, {credentials: 'same-origin', headers: {'Accept': 'application/json'}}).then(function (response) {
            if (!response.ok) throw new Error('HTTP ' + response.status);
            return response.json();
        });
    }

    contexts.forEach(function (context) {
        function scopedUrl(url) {
            if (!context.dataset.documentTenant) return url;
            var parsed = new URL(url.replace('/system/leads/customer-search', '/system/documents/customer-search').replace('/system/leads/contact-search', '/system/documents/contact-search'), window.location.origin);
            parsed.searchParams.set('tenant', context.dataset.documentTenant);
            parsed.searchParams.set('workspace', context.dataset.documentWorkspace || '');
            return parsed.pathname + parsed.search;
        }
        var pickers = Array.from(context.querySelectorAll('[data-document-live-picker]'));
        var customerPicker = pickers.find(function (picker) { return picker.dataset.kind === 'customer'; });
        var contactPicker = pickers.find(function (picker) { return picker.dataset.kind === 'contact'; });
        var offerPicker = pickers.find(function (picker) { return picker.dataset.kind === 'offer'; });
        var offerOpenButton = context.querySelector('[data-offer-open-button]');

        function syncOfferOpenButton() {
            if (!offerOpenButton || !offerPicker) return;
            var offerId = offerPicker.querySelector('[data-value-input]').value;
            offerOpenButton.disabled = !offerId;
            offerOpenButton.dataset.offerId = offerId || '';
        }

        if (offerOpenButton) {
            offerOpenButton.addEventListener('click', function () {
                var offerId = offerOpenButton.dataset.offerId || '';
                if (!offerId) return;
                var opened = window.open(scopedUrl('/system/offers/show?id=' + encodeURIComponent(offerId)), '_blank', 'noopener');
                if (opened) opened.opener = null;
            });
        }

        function setup(picker) {
            var kind = picker.dataset.kind;
            var valueInput = picker.querySelector('[data-value-input]');
            var searchInput = picker.querySelector('[data-search-input]');
            var results = picker.querySelector('[data-search-results]');
            var timer = null;
            var selectedLabel = searchInput.value;

            function close() {
                results.classList.remove('is-open');
                results.innerHTML = '';
            }

            function setState(message) {
                results.innerHTML = '<div class="w-lead-live-empty">' + escapeHtml(message) + '</div>';
                results.classList.add('is-open');
            }

            function customerValue() {
                if (!customerPicker) return '';
                return customerPicker.querySelector('[data-value-input]').value;
            }

            function clearContact() {
                if (!contactPicker || picker !== customerPicker) return;
                var contactValue = contactPicker.querySelector('[data-value-input]');
                var contactSearch = contactPicker.querySelector('[data-search-input]');
                contactValue.value = '';
                contactSearch.value = '';
                contactSearch.dataset.selectedLabel = '';
                contactSearch.setCustomValidity('');
            }

            function clearOffer(force) {
                if (!offerPicker || (!force && picker !== customerPicker)) return;
                var offerValue = offerPicker.querySelector('[data-value-input]');
                var offerSearch = offerPicker.querySelector('[data-search-input]');
                offerValue.value = '';
                offerSearch.value = '';
                offerSearch.dataset.selectedLabel = '';
                offerSearch.setCustomValidity('');
                syncOfferOpenButton();
            }

            function selectItem(item) {
                var label;
                valueInput.value = String(item.id || '');
                if (kind === 'customer') {
                    label = [item.name, item.number].filter(Boolean).join(' · ');
                    if (valueInput.dataset.previousValue !== valueInput.value) {
                        clearContact();
                        clearOffer();
                    }
                } else if (kind === 'contact') {
                    label = [item.name, item.email].filter(Boolean).join(' · ');
                    if (customerPicker && item.customer_id) {
                        var customerValueInput = customerPicker.querySelector('[data-value-input]');
                        var customerSearchInput = customerPicker.querySelector('[data-search-input]');
                        if (customerValueInput.value !== String(item.customer_id)) {
                            clearOffer(true);
                            customerValueInput.value = String(item.customer_id);
                            customerValueInput.dataset.previousValue = String(item.customer_id);
                            customerSearchInput.value = item.customer_name || ('Kunde #' + item.customer_id);
                            customerSearchInput.dataset.selectedLabel = customerSearchInput.value;
                            customerSearchInput.setCustomValidity('');
                            customerSearchInput.companyPicker?.sync();
                        }
                    }
                } else {
                    label = [item.number, item.title].filter(Boolean).join(' · ');
                }
                valueInput.dataset.previousValue = valueInput.value;
                selectedLabel = label || '';
                searchInput.value = selectedLabel;
                searchInput.dataset.selectedLabel = selectedLabel;
                searchInput.setCustomValidity('');
                close();
                if (kind === 'offer') syncOfferOpenButton();
                searchInput.dispatchEvent(new CustomEvent('document-live-selection', {bubbles: true, detail: item}));
            }

            if (kind === 'customer') {
                results.hidden = true;
                valueInput.dataset.previousValue = valueInput.value;
                searchInput.dataset.selectedLabel = selectedLabel;
                const api = WenzelCompanyPicker.mount({input:searchInput, value:valueInput,
                    initial:{id:valueInput.value,name:searchInput.dataset.initialName || searchInput.value,number:searchInput.dataset.initialNumber,place:searchInput.dataset.initialPlace},
                    search:async(q,signal)=>{const response=await fetch(scopedUrl('/system/leads/customer-search?q='+encodeURIComponent(q)),{signal,headers:{Accept:'application/json'}});if(!response.ok)throw Error();return (await response.json()).items||[];},
                    onSelect:selectItem,
                    onClear:()=>{clearContact();clearOffer();searchInput.dataset.selectedLabel='';valueInput.dataset.previousValue='';searchInput.dispatchEvent(new CustomEvent('document-live-selection',{bubbles:true}));}
                });
                picker._documentLive = {search:api.search, clear:()=>api.clear.click()};
                return;
            }

            function render(items) {
                results.innerHTML = '';
                if (!items.length) {
                    setState(kind === 'customer'
                        ? 'Keine passenden Kunden gefunden.'
                        : (kind === 'contact' ? 'Keine passenden Ansprechpartner gefunden.' : 'Keine passenden Angebote gefunden.'));
                    return;
                }
                items.forEach(function (item) {
                    var name = item.name || (kind === 'offer' ? 'Angebot ohne Angebotsnummer' : (kind === 'customer' ? 'Kunde #' : 'Kontakt #') + item.id);
                    var meta = kind === 'customer'
                        ? [item.number, item.place].filter(Boolean).join(' · ')
                        : (kind === 'contact'
                            ? [item.role, item.email, item.phone, customerValue() ? '' : item.customer_name].filter(Boolean).join(' · ')
                            : [item.project, item.status, item.date].filter(Boolean).join(' · '));
                    var button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'w-lead-live-result';
                    button.setAttribute('role', 'option');
                    button.innerHTML = '<span class="w-lead-live-result__avatar ' + (kind === 'contact' ? 'contact' : '') + '">' + escapeHtml(initials(name)) + '</span>'
                        + '<span class="w-lead-live-result__copy"><strong>' + escapeHtml(name) + '</strong><span>' + escapeHtml(meta || (kind === 'customer' ? 'Kunde' : (kind === 'contact' ? 'Ansprechpartner' : 'Angebot'))) + '</span></span>';
                    button.addEventListener('click', function () { selectItem(item); });
                    results.appendChild(button);
                });
                results.classList.add('is-open');
            }

            function search() {
                var query = searchInput.value.trim();
                var selectedCustomerId = customerValue();
                if (kind === 'customer' && query.length < 2) {
                    if (query !== '') setState('Mindestens zwei Zeichen eingeben.');
                    else close();
                    return;
                }
                if (kind === 'contact' && !selectedCustomerId && query.length < 2) {
                    if (query !== '') setState('Mindestens zwei Zeichen eingeben oder zuerst einen Kunden auswählen.');
                    else close();
                    return;
                }
                if (kind === 'offer' && !selectedCustomerId) {
                    setState('Bitte zuerst einen Kunden auswählen.');
                    return;
                }
                setState(kind === 'customer'
                    ? 'Kunden werden gesucht …'
                    : (kind === 'contact' ? 'Ansprechpartner werden gesucht …' : 'Angebote werden gesucht …'));
                var url = kind === 'customer'
                    ? '/system/leads/customer-search?q=' + encodeURIComponent(query)
                    : (kind === 'contact'
                        ? '/system/leads/contact-search?customer_id=' + encodeURIComponent(selectedCustomerId) + '&q=' + encodeURIComponent(query)
                        : '/system/documents/offer-search?customer_id=' + encodeURIComponent(selectedCustomerId) + '&q=' + encodeURIComponent(query));
                fetchJson(scopedUrl(url)).then(function (data) {
                    render(data && data.ok ? (data.items || []) : []);
                }).catch(function () {
                    setState('Livesuche derzeit nicht verfügbar.');
                });
            }

            searchInput.dataset.selectedLabel = selectedLabel;
            valueInput.dataset.previousValue = valueInput.value;
            searchInput.addEventListener('input', function () {
                if (normalize(searchInput.value) !== normalize(searchInput.dataset.selectedLabel)) {
                    valueInput.value = '';
                    if (kind === 'offer') syncOfferOpenButton();
                    if (kind === 'customer') {
                        clearContact();
                        clearOffer();
                    }
                }
                searchInput.setCustomValidity('');
                clearTimeout(timer);
                timer = setTimeout(search, (Number(document.documentElement.dataset.liveSearchDelay)||300));
            });
            searchInput.addEventListener('focus', function () {
                if (!valueInput.value || kind === 'contact' || kind === 'offer') {
                    clearTimeout(timer);
                    timer = setTimeout(search, 0);
                }
            });
            searchInput.addEventListener('keydown', function (event) {
                var buttons = Array.from(results.querySelectorAll('button.w-lead-live-result'));
                var current = results.querySelector('.is-keyboard-active');
                var index = buttons.indexOf(current);
                if (event.key === 'ArrowDown' && buttons.length) {
                    event.preventDefault();
                    index = Math.min(buttons.length - 1, index + 1);
                } else if (event.key === 'ArrowUp' && buttons.length) {
                    event.preventDefault();
                    index = index <= 0 ? 0 : index - 1;
                } else if (event.key === 'Enter' && current) {
                    event.preventDefault();
                    current.click();
                    return;
                } else if (event.key === 'Escape') {
                    close();
                    return;
                } else {
                    return;
                }
                buttons.forEach(function (button) { button.classList.remove('is-keyboard-active'); });
                buttons[index].classList.add('is-keyboard-active');
                buttons[index].scrollIntoView({block: 'nearest'});
            });
            document.addEventListener('click', function (event) {
                if (!picker.contains(event.target)) close();
            });
            picker._documentLive = {search: search, clear: function () {
                valueInput.value = '';
                searchInput.value = '';
                searchInput.dataset.selectedLabel = '';
                close();
            }};
        }

        pickers.forEach(setup);
        syncOfferOpenButton();
        context.addEventListener('submit', function (event) {
            pickers.forEach(function (picker) {
                var kind = picker.dataset.kind;
                var valueInput = picker.querySelector('[data-value-input]');
                var searchInput = picker.querySelector('[data-search-input]');
                var required = searchInput.required;
                if (required && !valueInput.value) {
                    searchInput.setCustomValidity('Bitte einen Kunden aus der Trefferliste auswählen.');
                } else if (kind === 'customer' && searchInput.value.trim() && !valueInput.value) {
                    searchInput.setCustomValidity('Bitte den Kunden aus der Trefferliste auswählen oder das Feld leeren.');
                } else if (kind === 'contact' && searchInput.value.trim() && !valueInput.value) {
                    searchInput.setCustomValidity('Bitte den Ansprechpartner aus der Trefferliste auswählen oder das Feld leeren.');
                } else if (kind === 'offer' && searchInput.value.trim() && !valueInput.value) {
                    searchInput.setCustomValidity('Bitte das Angebot aus der Trefferliste auswählen oder das Feld leeren.');
                } else {
                    searchInput.setCustomValidity('');
                }
            });
            if (!context.checkValidity()) {
                event.preventDefault();
                context.reportValidity();
            }
        });
    });

    var newLetterButton = document.getElementById('documentNewLetterButton');
    if (newLetterButton) {
        function pickerValue(contextName, kind) {
            var context = document.querySelector('[data-document-live-context="' + contextName + '"]');
            var picker = context && context.querySelector('[data-document-live-picker][data-kind="' + kind + '"]');
            var input = picker && picker.querySelector('[data-value-input]');
            return input ? input.value : '';
        }
        function syncNewLetterLink() {
            var customerId = pickerValue('upload', 'customer') || pickerValue('filter', 'customer');
            var contactId = pickerValue('upload', 'contact');
            var parameters = new URLSearchParams();
            if (customerId) parameters.set('customer_id', customerId);
            if (customerId && contactId) parameters.set('customer_contact_id', contactId);
            if (contexts[0] && contexts[0].dataset.documentTenant) parameters.set('tenant', contexts[0].dataset.documentTenant);
            newLetterButton.href = '/system/documents/edit' + (parameters.toString() ? '?' + parameters.toString() : '');
        }
        document.addEventListener('document-live-selection', syncNewLetterLink);
        document.addEventListener('input', function (event) {
            if (event.target && event.target.closest && event.target.closest('[data-document-live-picker]')) syncNewLetterLink();
        });
        syncNewLetterLink();
    }
})();
