(function () {
  'use strict';

  var form = document.getElementById('offer-form');
  if (!form || form.dataset.offerLiveSearchReady === '1') return;
  form.dataset.offerLiveSearchReady = '1';

  var customerSelect = document.getElementById('offer-customer-select');
  var contactSelect = document.getElementById('offer-contact-select');
  var contactIdsSelect = document.getElementById('offer-contact-ids-select');
  var addressSelect = document.getElementById('offer-address-select');
  var customerInput = document.getElementById('offer-customer-search');
  var contactInput = document.getElementById('offer-contact-search');
  var customerResults = document.getElementById('offer-customer-results');
  var contactResults = document.getElementById('offer-contact-results');
  var customerSelected = document.getElementById('offer-customer-selected');
  var contactSelected = document.getElementById('offer-contact-selected');
  var customerClear = document.getElementById('offer-customer-clear');
  var contactClear = document.getElementById('offer-contact-clear');
  var contactHelp = document.getElementById('offer-contact-help');
  var newContactButton = document.getElementById('offer-new-contact-button');
  var openCustomerButton = document.getElementById('offer-open-customer-button');
  var customerPicker = document.getElementById('offerCustomerPicker');
  var contactPicker = document.getElementById('offerContactPicker');
  var contactNoneBox = document.getElementById('offer-contact-none');
  var contactRequiredMark = document.getElementById('offer-contact-required-mark');
  var customerUrl = form.getAttribute('data-customer-search-url') || '/system/offers/customer-search';
  var contactUrl = form.getAttribute('data-contact-search-url') || '/system/offers/contact-search';
  var addressUrl = form.getAttribute('data-address-search-url') || '/system/offers/address-search';

  if (!customerSelect || !contactSelect || !contactIdsSelect || !customerInput || !contactInput) return;

  var customerAbort = null;
  var contactAbort = null;
  var addressAbort = null;
  var addressRequest = 0;
  var customerTimer = null;
  var contactTimer = null;
  var customerActiveIndex = -1;
  var contactActiveIndex = -1;

  function text(value) {
    return String(value == null ? '' : value).trim();
  }

  function selectedOption(select) {
    if (!select || !select.value) return null;
    return Array.prototype.find.call(select.options, function (option) {
      return String(option.value) === String(select.value);
    }) || null;
  }

  function dispatchSelection(select) {
    select.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function applyCustomerDefaultSales(option) {
    if (Number(form.dataset.offerId || 0) > 0 || !option) return;
    var salesId = Number(option.dataset.defaultSalesContactId || 0);
    if (salesId <= 0) return;
    var salesInputs = Array.prototype.slice.call(form.querySelectorAll('[data-offer-contact-role="sales"]'));
    if (!salesInputs.some(function (input) { return Number(input.value || 0) === salesId; })) return;
    salesInputs.forEach(function (input) { input.checked = Number(input.value || 0) === salesId; });
  }

  function closeResults(box) {
    if (!box) return;
    box.classList.remove('is-open');
    box.innerHTML = '';
  }

  function state(box, message, kind, loading) {
    if (!box) return;
    box.innerHTML = '';
    var row = document.createElement('div');
    row.className = 'w-offer-live-state' + (kind === 'error' ? ' w-offer-live-state--error' : '');
    if (loading) {
      var spinner = document.createElement('span');
      spinner.className = 'w-offer-live-spinner';
      row.appendChild(spinner);
    }
    var label = document.createElement('span');
    label.textContent = message;
    row.appendChild(label);
    box.appendChild(row);
    box.classList.add('is-open');
  }

  function ensureCustomerOption(item) {
    var option = Array.prototype.find.call(customerSelect.options, function (entry) {
      return String(entry.value) === String(item.id);
    });
    if (!option) {
      option = document.createElement('option');
      option.value = String(item.id);
      customerSelect.appendChild(option);
    }
    option.textContent = text(item.name || item.display);
    option.dataset.customerName = text(item.name || item.display);
    option.dataset.customerNumber = text(item.number);
    option.dataset.customerCity = text(item.city);
    option.dataset.customerLocation = text(item.place || item.city);
    option.dataset.internalNote = text(item.internal_note);
    option.dataset.defaultProcessorContactId = String(Number(item.default_processor_contact_id || 0));
    option.dataset.defaultSalesContactId = String(Number(item.default_sales_contact_id || 0));
    option.dataset.addressQualityStatus = text(item.address_quality_status);
    option.dataset.addressQualityReason = text(item.address_quality_reason);
    option.dataset.addressQualityWarning = text(item.address_quality_warning);
    return option;
  }

  function ensureContactOption(item) {
    var option = Array.prototype.find.call(contactSelect.options, function (entry) {
      return String(entry.value) === String(item.id);
    });
    if (!option) {
      option = document.createElement('option');
      option.value = String(item.id);
      contactSelect.appendChild(option);
    }
    option.textContent = [text(item.name), text(item.role), text(item.email)].filter(Boolean).join(' · ');
    option.dataset.customerId = String(Number(item.customer_id || 0));
    option.dataset.customerAddressId = String(Number(item.customer_address_id || 0));
    option.dataset.branchLabel = text(item.branch_label);
    option.dataset.contactName = text(item.name);
    option.dataset.contactMeta = [text(item.role), text(item.branch_label) ? 'Niederlassung: ' + text(item.branch_label) : ''].filter(Boolean).join(' · ');
    option.dataset.contactEmail = text(item.email);
    option.dataset.contactPhone = text(item.phone);
    return option;
  }

  function ensureSelectedContactOption(item) {
    var option = Array.prototype.find.call(contactIdsSelect.options, function (entry) {
      return String(entry.value) === String(item.id);
    });
    if (!option) {
      option = document.createElement('option');
      option.value = String(item.id);
      contactIdsSelect.appendChild(option);
    }
    option.textContent = text(item.name || item.display);
    option.dataset.customerId = String(Number(item.customer_id || 0));
    option.dataset.customerAddressId = String(Number(item.customer_address_id || 0));
    option.dataset.contactName = text(item.name);
    option.dataset.contactMeta = text(item.role);
    option.dataset.contactEmail = text(item.email);
    option.dataset.contactPhone = text(item.phone);
    option.dataset.receiveEmail = String(item.receive_email == null ? 1 : Number(item.receive_email));
    option.selected = true;
    return option;
  }

  function selectedContactOptions() {
    return Array.prototype.filter.call(contactIdsSelect.options, function (option) { return option.selected; });
  }

  function contactItemFromOption(option) {
    return {
      id: Number(option.value || 0),
      customer_id: Number(option.dataset.customerId || customerSelect.value || 0),
      customer_address_id: Number(option.dataset.customerAddressId || 0),
      name: text(option.dataset.contactName || option.textContent),
      role: text(option.dataset.contactMeta),
      email: text(option.dataset.contactEmail),
      phone: text(option.dataset.contactPhone),
      receive_email: Number(option.dataset.receiveEmail == null ? 1 : option.dataset.receiveEmail)
    };
  }

  function icon(name) {
    var span = document.createElement('span');
    span.setAttribute('uk-icon', name);
    return span;
  }

  function selectedCard(type, title, meta, onRemove, href) {
    var card = document.createElement('div');
    card.className = 'w-offer-selected-card';

    var cardIcon = document.createElement('span');
    cardIcon.className = 'w-offer-selected-card__icon';
    if (type === 'customer') cardIcon.textContent = WenzelCompanyPicker.initials(title); else cardIcon.appendChild(icon('user'));
    card.appendChild(cardIcon);

    var content = document.createElement('div');
    content.className = 'w-offer-selected-card__content';
    var headline = document.createElement('div');
    headline.className = 'w-offer-selected-card__title';
    headline.textContent = title || (type === 'customer' ? 'Unternehmen' : 'Ansprechpartner');
    content.appendChild(headline);
    var subline = document.createElement('div');
    subline.className = 'w-offer-selected-card__meta';
    subline.textContent = meta || (type === 'customer' ? 'Unternehmen ausgewählt' : 'Ansprechpartner ausgewählt');
    content.appendChild(subline);
    card.appendChild(content);

    var actions = document.createElement('div');
    actions.className = 'w-offer-selected-card__actions';
    if (href) {
      var open = document.createElement('a');
      open.className = 'w-offer-selected-card__action';
      open.href = href;
      open.target = '_blank';
      open.rel = 'noopener';
      open.setAttribute('aria-label', 'Datensatz öffnen');
      open.appendChild(icon('arrow-right'));
      actions.appendChild(open);
    }
    var remove = document.createElement('button');
    remove.type = 'button';
    remove.className = 'w-offer-selected-card__action';
    remove.setAttribute('aria-label', 'Auswahl entfernen');
    remove.appendChild(icon('close'));
    remove.addEventListener('click', onRemove);
    actions.appendChild(remove);
    card.appendChild(actions);
    return card;
  }

  function contactNone() {
    return !!(contactNoneBox && contactNoneBox.checked);
  }

  function renderSelected() {
    customerSelected.innerHTML = '';
    contactSelected.innerHTML = '';

    if (contactNone()) {
      // "Kein Ansprechpartner": keine Kontaktauswahl mitsenden, auch nicht nach automatischer Vorbelegung.
      contactSelect.value = '';
      Array.prototype.forEach.call(contactIdsSelect.options, function (option) { option.selected = false; });
    }
    var customerOption = selectedOption(customerSelect);
    var contactOption = selectedOption(contactSelect);
    contactInput.setCustomValidity(contactOption || contactNone() ? '' : 'Bitte mindestens einen Ansprechpartner aus der Livesuche auswählen.');
    if (contactOption || contactNone()) contactInput.setAttribute('aria-invalid', 'false');

    if (customerOption) {
      var customerName = text(customerOption.dataset.customerName || customerOption.textContent);
      var customerMeta = [text(customerOption.dataset.customerNumber), text(customerOption.dataset.customerLocation || customerOption.dataset.customerCity)].filter(Boolean).join(' · ');
      var customerWarning = text(customerOption.dataset.addressQualityWarning);
      if (customerWarning) customerMeta = customerWarning + (customerMeta ? ' · ' + customerMeta : '');
      customerSelected.appendChild(selectedCard('customer', customerName, customerMeta, clearCustomer, '/system/customers/show?id=' + encodeURIComponent(customerSelect.value)));
      customerClear.classList.add('is-visible');
      customerInput.setAttribute('aria-invalid', 'false');
      customerInput.setCustomValidity('');
      if (openCustomerButton) openCustomerButton.href = '/system/customers/show?id=' + encodeURIComponent(customerSelect.value);
      if (newContactButton) {
        newContactButton.href = '/system/offers/customer-contact/create?customer_id=' + encodeURIComponent(customerSelect.value) + '&customer_address_id=' + encodeURIComponent(addressSelect ? addressSelect.value || '0' : '0');
        newContactButton.classList.remove('is-disabled');
        newContactButton.setAttribute('aria-disabled', 'false');
      }
      if (contactHelp) {
        contactHelp.classList.add('is-ready');
        contactHelp.lastElementChild.textContent = 'Es werden nur Ansprechpartner dieses Unternehmens angezeigt. Für eine globale Kontaktsuche die Unternehmensauswahl entfernen.';
      }
    } else {
      customerClear.classList.remove('is-visible');
      if (openCustomerButton) openCustomerButton.href = '/system/customers';
      if (newContactButton) {
        newContactButton.classList.add('is-disabled');
        newContactButton.setAttribute('aria-disabled', 'true');
      }
      if (contactHelp) {
        contactHelp.classList.remove('is-ready');
        contactHelp.lastElementChild.textContent = 'Kontakt direkt suchen oder zuerst ein Unternehmen auswählen. Bei direkter Kontaktauswahl wird das Unternehmen automatisch übernommen.';
      }
    }

    var selectedContacts = selectedContactOptions();
    if (selectedContacts.length) {
      selectedContacts.forEach(function (selectedContact) {
        var isPrimary = contactOption && String(contactOption.value) === String(selectedContact.value);
        var contactName = text(selectedContact.dataset.contactName || selectedContact.textContent);
        var contactMetaParts = [text(selectedContact.dataset.contactMeta), text(selectedContact.dataset.contactEmail), text(selectedContact.dataset.contactPhone)].filter(Boolean);
        if (isPrimary) contactMetaParts.unshift('Hauptansprechpartner');
        var card = selectedCard(
          'contact',
          contactName,
          contactMetaParts.join(' · '),
          function () { removeContact(selectedContact.value); },
          '/system/customer-contact/edit?customer_id=' + encodeURIComponent(selectedContact.dataset.customerId || customerSelect.value) + '&id=' + encodeURIComponent(selectedContact.value)
        );
        if (!isPrimary) {
          var actions = card.querySelector('.w-offer-selected-card__actions');
          var emailLabel = document.createElement('label');
          emailLabel.className = 'w-offer-selected-card__email';
          emailLabel.setAttribute('title', 'Beim Versand als CC vorschlagen');
          var emailCheckbox = document.createElement('input');
          emailCheckbox.type = 'checkbox';
          emailCheckbox.name = 'customer_contact_email_ids[]';
          emailCheckbox.value = String(selectedContact.value);
          emailCheckbox.checked = Number(selectedContact.dataset.receiveEmail == null ? 1 : selectedContact.dataset.receiveEmail) === 1;
          emailCheckbox.addEventListener('change', function () { selectedContact.dataset.receiveEmail = emailCheckbox.checked ? '1' : '0'; });
          emailLabel.appendChild(emailCheckbox);
          var emailText = document.createElement('span');
          emailText.textContent = 'CC';
          emailLabel.appendChild(emailText);
          actions.insertBefore(emailLabel, actions.lastElementChild);
          var primary = document.createElement('button');
          primary.type = 'button';
          primary.className = 'w-offer-selected-card__action';
          primary.setAttribute('aria-label', 'Als Hauptansprechpartner festlegen');
          primary.setAttribute('title', 'Als Hauptansprechpartner festlegen');
          primary.appendChild(icon('star'));
          primary.addEventListener('click', function () { makePrimaryContact(selectedContact.value); });
          actions.insertBefore(primary, actions.lastElementChild);
        }
        contactSelected.appendChild(card);
      });
      contactClear.classList.add('is-visible');
    } else {
      contactClear.classList.remove('is-visible');
    }
  }

  function clearContact(keepText) {
    contactSelect.value = '';
    Array.prototype.forEach.call(contactIdsSelect.options, function (option) { option.selected = false; });
    if (!keepText) contactInput.value = '';
    dispatchSelection(contactSelect);
    closeResults(contactResults);
    renderSelected();
  }

  function makePrimaryContact(contactId) {
    var selectedContact = Array.prototype.find.call(contactIdsSelect.options, function (option) {
      return option.selected && String(option.value) === String(contactId);
    });
    if (!selectedContact) return;
    var option = ensureContactOption(contactItemFromOption(selectedContact));
    contactSelect.value = String(option.value);
    dispatchSelection(contactSelect);
    loadAddresses(Number(customerSelect.value || 0), Number(selectedContact.dataset.customerAddressId || 0));
    renderSelected();
  }

  function removeContact(contactId) {
    var selectedContact = Array.prototype.find.call(contactIdsSelect.options, function (option) {
      return String(option.value) === String(contactId);
    });
    if (selectedContact) selectedContact.selected = false;
    if (String(contactSelect.value || '') === String(contactId)) {
      var replacement = selectedContactOptions()[0] || null;
      if (replacement) {
        var option = ensureContactOption(contactItemFromOption(replacement));
        contactSelect.value = String(option.value);
        loadAddresses(Number(customerSelect.value || 0), Number(replacement.dataset.customerAddressId || 0));
      } else {
        contactSelect.value = '';
      }
      dispatchSelection(contactSelect);
    }
    renderSelected();
  }

  function clearCustomer(keepText) {
    customerSelect.value = '';
    if (!keepText) customerInput.value = '';
    clearContact(false);
    dispatchSelection(customerSelect);
    closeResults(customerResults);
    renderAddressOptions([], 0);
    renderSelected();
  }

  function renderAddressSchedule() {
    var hint = document.getElementById('offer-address-schedule-hint');
    if (!hint) return;
    var option = selectedOption(addressSelect);
    var hasAddress = Boolean(customerSelect.value && option && option.hasAttribute('data-loading-schedule'));
    var schedule = hasAddress ? text(option.dataset.loadingSchedule) : '';
    hint.querySelector('[data-loading-schedule-text]').textContent = hasAddress
      ? (schedule || 'Für die gewählte Adresse sind keine Lade- & Entladezeiten hinterlegt.')
      : '';
    hint.hidden = !hasAddress;
  }

  function renderAddressOptions(items, preferredAddressId, scheduleHints) {
    var schedulesLoaded = scheduleHints != null;
    scheduleHints = scheduleHints || {};
    [addressSelect].forEach(function (select) {
      if (!select) return;
      var current = String(preferredAddressId || 0);
      select.innerHTML = '';
      var main = document.createElement('option');
      main.value = '0';
      if (schedulesLoaded) main.dataset.loadingSchedule = text(scheduleHints[0]);
      main.textContent = select === addressSelect ? 'Hauptadresse des Unternehmens' : 'Hauptadresse / keine feste Niederlassung';
      select.appendChild(main);
      (items || []).forEach(function (item) {
        var option = document.createElement('option');
        option.value = String(item.id);
        if (schedulesLoaded) option.dataset.loadingSchedule = text(scheduleHints[item.id]);
        option.textContent = text(item.display || item.label);
        select.appendChild(option);
      });
      select.value = Array.prototype.some.call(select.options, function (option) { return option.value === current; }) ? current : '0';
      dispatchSelection(select);
    });
  }

  function loadAddresses(customerId, preferredAddressId) {
    if (!addressSelect) return Promise.resolve();
    var request = ++addressRequest;
    if (addressAbort) addressAbort.abort();
    renderAddressOptions([], 0);
    if (!customerId) { renderAddressOptions([], 0); return Promise.resolve(); }
    addressAbort = new AbortController();
    return fetchJson(addressUrl + '?customer_id=' + encodeURIComponent(String(customerId)), addressAbort)
      .then(function (data) {
        if (!data || data.ok !== true) throw new Error('Ungültige Antwort');
        if (request !== addressRequest || String(customerSelect.value || '') !== String(customerId)) return;
        renderAddressOptions(Array.isArray(data.items) ? data.items : [], preferredAddressId || 0, data.schedule_hints);
      })
      .catch(function (error) {
        if (request !== addressRequest || (error && error.name === 'AbortError')) return;
        renderAddressOptions([], 0);
      });
  }

  function chooseCustomer(item, preserveContact, preferredAddressId) {
    if (!item || !item.id) {
      clearCustomer(false);
      return;
    }
    var previousCustomerId = String(customerSelect.value || '');
    var option = ensureCustomerOption(item);
    customerSelect.value = String(option.value);
    customerInput.value = text(option.dataset.customerName || option.textContent);
    if (!preserveContact && previousCustomerId !== String(option.value)) clearContact(false);
    applyCustomerDefaultSales(option);
    dispatchSelection(customerSelect);
    loadAddresses(Number(option.value), Number(preferredAddressId || 0));
    closeResults(customerResults);
    renderSelected();
  }

  function chooseContact(item) {
    if (!item || !item.id) {
      clearContact(false);
      return;
    }
    var itemCustomerId = Number(item.customer_id || 0);
    if (itemCustomerId > 0 && String(customerSelect.value || '') !== String(itemCustomerId)) {
      chooseCustomer({
        id: itemCustomerId,
        name: item.customer_name || 'Unternehmen #' + itemCustomerId,
        number: item.customer_number || '',
        city: item.customer_city || '',
        place: item.customer_place || item.customer_city || '',
        internal_note: item.customer_internal_note || '',
        default_processor_contact_id: item.default_processor_contact_id || 0,
        default_sales_contact_id: item.default_sales_contact_id || 0
      }, false, Number(item.customer_address_id || 0));
    }
    var option = ensureContactOption(item);
    ensureSelectedContactOption(item);
    if (!contactSelect.value) {
      contactSelect.value = String(option.value);
      dispatchSelection(contactSelect);
      loadAddresses(Number(customerSelect.value || 0), Number(option.dataset.customerAddressId || 0));
    }
    contactInput.value = '';
    closeResults(contactResults);
    renderSelected();
  }

  function resultButton(item, type, index, choose) {
    var button = document.createElement('button');
    button.type = 'button';
    button.className = 'w-offer-live-result';
    button.setAttribute('role', 'option');
    button.id = 'offer-' + type + '-result-' + index;
    button.dataset.index = String(index);

    var itemIcon = document.createElement('span');
    itemIcon.className = 'w-offer-live-result__icon';
    if (type === 'customer') itemIcon.textContent = WenzelCompanyPicker.initials(item.name || item.display); else itemIcon.appendChild(icon('user'));
    button.appendChild(itemIcon);

    var main = document.createElement('span');
    main.className = 'w-offer-live-result__main';
    var title = document.createElement('span');
    title.className = 'w-offer-live-result__title';
    title.textContent = text(item.name || item.display);
    main.appendChild(title);
    var meta = document.createElement('span');
    meta.className = 'w-offer-live-result__meta';
    meta.textContent = text(item.subline) || (type === 'customer' ? 'Unternehmen' : text(item.customer_name));
    main.appendChild(meta);
    button.appendChild(main);

    var badges = document.createElement('span');
    badges.className = 'w-offer-live-result__badges';
    if (type === 'contact' && Number(item.is_offer_contact || 0) === 1) {
      var offerBadge = document.createElement('span');
      offerBadge.className = 'w-offer-live-result__badge w-offer-live-result__badge--green';
      offerBadge.textContent = 'Angebot';
      badges.appendChild(offerBadge);
    }
    if (type === 'contact' && Number(item.is_primary || 0) === 1) {
      var primaryBadge = document.createElement('span');
      primaryBadge.className = 'w-offer-live-result__badge';
      primaryBadge.textContent = 'Hauptkontakt';
      badges.appendChild(primaryBadge);
    }
    if (type === 'customer' && text(item.address_quality_status)) {
      var addressBadge = document.createElement('span');
      addressBadge.className = 'w-offer-live-result__badge w-offer-live-result__badge--warning';
      addressBadge.textContent = 'Adresse pruefen';
      badges.appendChild(addressBadge);
      meta.textContent = text(item.address_quality_warning || item.subline) || 'Adresse pruefen';
    }
    button.appendChild(badges);

    button.addEventListener('mousedown', function (event) { event.preventDefault(); });
    button.addEventListener('click', function () { choose(item); });
    return button;
  }

  function renderResults(box, items, type, choose) {
    box.innerHTML = '';
    if (!items.length) {
      state(box, type === 'customer' ? 'Kein passendes Unternehmen gefunden.' : 'Kein passender Ansprechpartner gefunden.', '', false);
      return;
    }
    items.forEach(function (item, index) {
      box.appendChild(resultButton(item, type, index, choose));
    });
    box.classList.add('is-open');
    if (type === 'customer') customerActiveIndex = -1;
    else contactActiveIndex = -1;
  }

  function fetchJson(url, controller) {
    return fetch(url, {
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json' },
      signal: controller.signal
    }).then(function (response) {
      if (!response.ok) throw new Error('HTTP ' + response.status);
      return response.json();
    });
  }

  function searchCustomers() {
    if (customerAbort) customerAbort.abort();
    customerAbort = new AbortController();
    state(customerResults, 'Unternehmen werden gesucht …', '', true);
    var url = customerUrl + '?q=' + encodeURIComponent(text(customerInput.value));
    fetchJson(url, customerAbort).then(function (data) {
      if (!data || data.ok !== true) throw new Error('Ungültige Antwort');
      renderResults(customerResults, Array.isArray(data.items) ? data.items : [], 'customer', function (item) { chooseCustomer(item, false, 0); });
    }).catch(function (error) {
      if (error && error.name === 'AbortError') return;
      state(customerResults, 'Die Unternehmenssuche konnte nicht geladen werden.', 'error', false);
    });
  }

  function searchContacts() {
    var query = text(contactInput.value);
    var customerId = Number(customerSelect.value || 0);
    if (customerId <= 0 && query.length < 2) {
      state(contactResults, 'Mindestens zwei Zeichen eingeben oder zuerst ein Unternehmen auswählen.', '', false);
      return;
    }
    if (contactAbort) contactAbort.abort();
    contactAbort = new AbortController();
    state(contactResults, 'Ansprechpartner werden gesucht …', '', true);
    var url = contactUrl + '?customer_id=' + encodeURIComponent(String(customerId)) + '&q=' + encodeURIComponent(query);
    fetchJson(url, contactAbort).then(function (data) {
      if (!data || data.ok !== true) throw new Error('Ungültige Antwort');
      renderResults(contactResults, Array.isArray(data.items) ? data.items : [], 'contact', chooseContact);
    }).catch(function (error) {
      if (error && error.name === 'AbortError') return;
      state(contactResults, 'Die Ansprechpartner-Suche konnte nicht geladen werden.', 'error', false);
    });
  }

  function scheduleCustomerSearch() {
    window.clearTimeout(customerTimer);
    customerTimer = window.setTimeout(searchCustomers, (Number(document.documentElement.dataset.liveSearchDelay)||300));
  }

  function scheduleContactSearch() {
    window.clearTimeout(contactTimer);
    contactTimer = window.setTimeout(searchContacts, (Number(document.documentElement.dataset.liveSearchDelay)||300));
  }

  function activeButtons(box) {
    return Array.prototype.slice.call(box.querySelectorAll('.w-offer-live-result'));
  }

  function keyboard(event, box, type) {
    var buttons = activeButtons(box);
    if (!buttons.length) {
      if (event.key === 'Escape') closeResults(box);
      return;
    }
    var index = type === 'customer' ? customerActiveIndex : contactActiveIndex;
    if (event.key === 'ArrowDown') {
      event.preventDefault();
      index = (index + 1) % buttons.length;
    } else if (event.key === 'ArrowUp') {
      event.preventDefault();
      index = index <= 0 ? buttons.length - 1 : index - 1;
    } else if (event.key === 'Enter' && index >= 0) {
      event.preventDefault();
      buttons[index].click();
      return;
    } else if (event.key === 'Escape') {
      event.preventDefault();
      closeResults(box);
      return;
    } else {
      return;
    }
    buttons.forEach(function (button, buttonIndex) {
      button.classList.toggle('is-active', buttonIndex === index);
      button.setAttribute('aria-selected', buttonIndex === index ? 'true' : 'false');
    });
    buttons[index].scrollIntoView({ block: 'nearest' });
    if (type === 'customer') customerActiveIndex = index;
    else contactActiveIndex = index;
  }

  customerInput.addEventListener('input', function () {
    var option = selectedOption(customerSelect);
    var selectedName = option ? text(option.dataset.customerName || option.textContent) : '';
    if (option && text(customerInput.value) !== selectedName) clearCustomer(true);
    scheduleCustomerSearch();
  });
  customerInput.addEventListener('focus', scheduleCustomerSearch);
  customerInput.addEventListener('keydown', function (event) { keyboard(event, customerResults, 'customer'); });

  contactInput.addEventListener('input', function () {
    scheduleContactSearch();
  });
  contactInput.addEventListener('focus', scheduleContactSearch);
  contactInput.addEventListener('keydown', function (event) { keyboard(event, contactResults, 'contact'); });

  customerClear.addEventListener('click', function () {
    clearCustomer(false);
    customerInput.focus();
  });
  contactClear.addEventListener('click', function () {
    clearContact(false);
    contactInput.focus();
  });

  customerSelect.addEventListener('change', function () {
    var currentAddressId = addressSelect ? Number(addressSelect.value || 0) : 0;
    loadAddresses(Number(customerSelect.value || 0), currentAddressId);
  });

  if (newContactButton) {
    newContactButton.addEventListener('click', function (event) {
      if (!customerSelect.value) {
        event.preventDefault();
        event.stopImmediatePropagation();
        customerInput.focus();
        customerInput.setAttribute('aria-invalid', 'true');
        if (window.UIkit && UIkit.notification) {
          UIkit.notification({ message: 'Bitte zuerst ein Unternehmen auswählen.', status: 'warning', pos: 'bottom-right' });
        }
      } else {
        newContactButton.href = '/system/offers/customer-contact/create?customer_id=' + encodeURIComponent(customerSelect.value) + '&customer_address_id=' + encodeURIComponent(addressSelect ? addressSelect.value || '0' : '0');
      }
    }, true);
  }

  document.addEventListener('click', function (event) {
    if (customerPicker && !customerPicker.contains(event.target)) closeResults(customerResults);
    if (contactPicker && !contactPicker.contains(event.target)) closeResults(contactResults);
  });

  form.addEventListener('submit', function (event) {
    if (!customerSelect.value) {
      event.preventDefault();
      customerInput.setAttribute('aria-invalid', 'true');
      customerInput.setCustomValidity('Bitte ein Unternehmen aus der Livesuche auswählen.');
      customerInput.reportValidity();
      customerInput.focus();
      return;
    }
    customerInput.setCustomValidity('');
    customerInput.setAttribute('aria-invalid', 'false');
    if (!contactSelect.value && !contactNone()) {
      event.preventDefault();
      contactInput.setCustomValidity('Bitte mindestens einen Ansprechpartner aus der Livesuche auswählen.');
      contactInput.reportValidity();
      contactInput.focus();
    }
  });
  contactInput.addEventListener('invalid', function () { contactInput.setAttribute('aria-invalid', 'true'); });

  if (addressSelect) addressSelect.addEventListener('change', renderAddressSchedule);
  renderAddressSchedule();

  function applyContactNone() {
    var none = contactNone();
    if (none) {
      contactInput.value = '';
      closeResults(contactResults);
    }
    contactInput.disabled = none;
    contactInput.setAttribute('aria-required', none ? 'false' : 'true');
    if (contactRequiredMark) contactRequiredMark.hidden = none;
    if (contactClear) contactClear.hidden = none;
  }
  if (contactNoneBox) {
    contactNoneBox.addEventListener('change', function () {
      applyContactNone();
      if (contactNone()) {
        clearContact(false);
      } else {
        renderSelected();
        contactInput.focus();
      }
    });
    applyContactNone();
  }

  var initialCustomer = selectedOption(customerSelect);
  var initialContact = selectedOption(contactSelect);
  if (initialCustomer) customerInput.value = text(initialCustomer.dataset.customerName || initialCustomer.textContent);
  if (initialContact && !selectedContactOptions().length) {
    ensureSelectedContactOption(contactItemFromOption(initialContact));
  }
  renderSelected();
  // Serverseitige Sperre „Prüfung erforderlich“ (Adresspool Paket 4a): Feld rot markieren, hinspringen und fokussieren;
  // nach Auswahl eines anderen Unternehmens wird die Meldung entfernt.
  var customerServerError = document.getElementById('offerCustomerError');
  if (customerServerError) {
    var blockedCustomer = customerSelect.value;
    customerInput.setAttribute('aria-invalid', 'true');
    customerInput.setAttribute('aria-describedby', 'offerCustomerError');
    if (customerPicker) customerPicker.scrollIntoView({ block: 'center' });
    customerInput.focus({ preventScroll: true });
    customerSelect.addEventListener('change', function () {
      if (customerSelect.value === blockedCustomer || !customerServerError.parentNode) return;
      customerServerError.parentNode.removeChild(customerServerError);
      customerInput.removeAttribute('aria-describedby');
      customerInput.setAttribute('aria-invalid', 'false');
    });
  }
}());
