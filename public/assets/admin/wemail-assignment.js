(function () {
  'use strict';
  var root = document.getElementById('weMailAssignmentPicker');
  if (!root) { return; }
  var company = document.getElementById('assignCompanySearch');
  var companyId = document.getElementById('assignCompanyId');
  var results = document.getElementById('assignCompanyResults');
  var status = document.getElementById('assignCompanyStatus');
  var lead = document.getElementById('assignLeadId');
  var leadSearch = document.getElementById('assignLeadSearch');
  var leadStatus = document.getElementById('assignLeadStatus');
  var more = document.getElementById('assignLeadMore');
  var target = document.getElementById('assignCustomerTarget');
  var contact = document.getElementById('assignContactId');
  var contactStatus = document.getElementById('assignContactStatus');
  var contactAddresses = JSON.parse(root.getAttribute('data-contact-addresses') || '[]');
  var contactSequence = 0;
  var companySequence = 0, leadSequence = 0, companyTimer, leadTimer, page = 1;
  var initialLead = lead && lead.value ? {id: lead.value, name: lead.options[lead.selectedIndex].textContent} : null;

  function closeResults() {
    results.replaceChildren(); results.hidden = true; company.setAttribute('aria-expanded', 'false');
  }
  function resetLeads() {
    leadSequence++; window.clearTimeout(leadTimer);
    if (!lead) { return; }
    lead.replaceChildren(new Option('Bitte einen Lead auswählen', ''));
    more.hidden = true; leadStatus.textContent = ''; page = 1;
  }
  function invalidateCompany() {
    companySequence++; companyId.value = ''; initialLead = null;
    if (target) { target.value = ''; }
    if (leadSearch) { leadSearch.value = ''; }
    resetLeads(); resetContacts(); closeResults();
    company.setCustomValidity('Bitte ein Unternehmen aus den Suchtreffern auswählen.');
  }
  function request(kind, query, customer, requestedPage) {
    var url = '/mail/assign/search?' + new URLSearchParams({kind: kind, q: query, customer_id: customer || '', page: requestedPage || 1});
    return fetch(url, {credentials: 'same-origin', headers: {Accept: 'application/json'}})
      .then(function (response) { if (!response.ok) { throw new Error('Suche fehlgeschlagen'); } return response.json(); })
      .then(function (data) { if (!data.ok || !Array.isArray(data.items)) { throw new Error('Ungültige Suchantwort'); } return data; });
  }
  function resetContacts() {
    contactSequence++;
    if (!contact) { return; }
    contact.replaceChildren(new Option('Bisherigen Ansprechpartner beibehalten', ''));
    contact.disabled = true; contactStatus.textContent = '';
  }
  function loadContacts() {
    if (!contact || !companyId.value) { return; }
    var sequence = ++contactSequence;
    contactStatus.textContent = 'Ansprechpartner werden geladen …';
    request('contact', '', companyId.value).then(function (data) {
      if (sequence !== contactSequence) { return; }
      data.items.forEach(function (item) { contact.add(new Option(item.name, String(item.id))); });
      var matches = data.items.filter(function (item) { return item.email && contactAddresses.indexOf(item.email) !== -1; });
      contact.value = matches.length === 1 ? String(matches[0].id) : '';
      contact.disabled = false;
      contactStatus.textContent = matches.length === 1 ? 'Ansprechpartner anhand der Mail vorgeschlagen. Bitte prüfen.' : (data.items.length ? 'Ansprechpartner auswählen oder bisherige Zuordnung beibehalten.' : 'Keine aktiven Ansprechpartner für diese Firma vorhanden.');
    }).catch(function () {
      if (sequence === contactSequence) { contactStatus.textContent = 'Ansprechpartner konnten nicht geladen werden. Bitte die Firma erneut auswählen.'; }
    });
  }
  function loadLeads(append) {
    if (!lead || !companyId.value) { return; }
    var sequence = ++leadSequence;
    var nextPage = append ? page + 1 : 1;
    if (!append) { lead.replaceChildren(new Option('Bitte einen Lead auswählen', '')); }
    more.hidden = true; leadStatus.textContent = 'Leads werden geladen …';
    request('lead', leadSearch.value.trim(), companyId.value, nextPage).then(function (data) {
      if (sequence !== leadSequence) { return; }
      data.items.forEach(function (item) {
        if (!Array.from(lead.options).some(function (option) { return option.value === String(item.id); })) {
          lead.add(new Option(item.name, String(item.id)));
        }
      });
      if (initialLead) {
        if (!Array.from(lead.options).some(function (option) { return option.value === String(initialLead.id); })) { lead.add(new Option(initialLead.name, String(initialLead.id))); }
        lead.value = String(initialLead.id); initialLead = null;
      }
      page = nextPage; more.hidden = !data.more;
      leadStatus.textContent = lead.options.length > 1 ? (lead.options.length - 1) + ' Leads zur Auswahl' : 'Keine passenden Leads für diese Firma gefunden.';
    }).catch(function () {
      if (sequence === leadSequence) { leadStatus.textContent = 'Leads konnten nicht geladen werden. Bitte erneut suchen.'; }
    });
  }
  function choose(item) {
    companySequence++; window.clearTimeout(companyTimer); resetLeads(); resetContacts();
    companyId.value = String(item.id); company.value = item.name;
    company.setCustomValidity(''); status.textContent = item.subline || 'Unternehmen ausgewählt';
    closeResults(); if (target) { target.value = String(item.id); }
    loadLeads(false); loadContacts(); company.focus();
  }
  function searchCompanies(sequence) {
    var query = company.value.trim();
    if (query.length < 2) { status.textContent = 'Mindestens zwei Zeichen eingeben.'; return; }
    status.textContent = 'Unternehmen werden gesucht …';
    request('customer', query).then(function (data) {
      if (sequence !== companySequence) { return; }
      closeResults();
      data.items.forEach(function (item) {
        var button = document.createElement('button');
        button.type = 'button'; button.className = 'uk-button uk-button-default uk-width-1-1 uk-text-left';
        button.setAttribute('role', 'option');
        button.textContent = item.name + (item.subline ? ' · ' + item.subline : '');
        button.addEventListener('click', function () { choose(item); });
        results.appendChild(button);
      });
      results.hidden = data.items.length === 0; company.setAttribute('aria-expanded', String(!results.hidden));
      status.textContent = data.items.length ? (data.more ? 'Weitere Firmen vorhanden. Bitte Suche eingrenzen.' : 'Firma aus den Treffern auswählen.') : 'Keine passende Firma gefunden.';
    }).catch(function () { if (sequence === companySequence) { closeResults(); status.textContent = 'Firmensuche derzeit nicht verfügbar. Bitte erneut suchen.'; } });
  }
  company.addEventListener('input', function () {
    invalidateCompany(); window.clearTimeout(companyTimer);
    var sequence = companySequence;
    companyTimer = window.setTimeout(function () { searchCompanies(sequence); }, 200);
  });
  document.getElementById('assignCompanyClear').addEventListener('click', function () {
    invalidateCompany(); window.clearTimeout(companyTimer); company.value = ''; status.textContent = 'Bitte Unternehmen suchen.'; company.focus();
  });
  company.addEventListener('keydown', function (event) {
    if (event.key === 'ArrowDown' && results.firstElementChild) { event.preventDefault(); results.firstElementChild.focus(); }
    if (event.key === 'Escape') { companySequence++; closeResults(); }
    if (event.key === 'Enter' && !companyId.value) { event.preventDefault(); }
  });
  results.addEventListener('keydown', function (event) {
    var buttons = Array.from(results.children), index = buttons.indexOf(document.activeElement);
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault(); var next = index + (event.key === 'ArrowDown' ? 1 : -1);
      if (buttons[next]) { buttons[next].focus(); } else { company.focus(); }
    }
    if (event.key === 'Escape') { closeResults(); company.focus(); }
  });
  document.addEventListener('click', function (event) { if (!root.contains(event.target)) { companySequence++; closeResults(); } });
  if (leadSearch) {
    leadSearch.addEventListener('input', function () {
      initialLead = null; resetLeads();
      leadTimer = window.setTimeout(function () { loadLeads(false); }, 200);
    });
    more.addEventListener('click', function () { loadLeads(true); });
  }
  root.closest('form').addEventListener('submit', function (event) {
    if (!companyId.value) { event.preventDefault(); company.setCustomValidity('Bitte ein Unternehmen auswählen.'); company.reportValidity(); }
  });
  loadLeads(false);
}());
