(function () {
  'use strict';

  var form = document.getElementById('mailLeadCreateForm');
  var picker = document.getElementById('mailLeadCustomerPicker');
  var input = document.getElementById('mailLeadCustomerFilter');
  var select = document.getElementById('mailLeadCustomer');
  var results = document.getElementById('mailLeadCustomerResults');
  var selected = document.getElementById('mailLeadCustomerSelected');
  var clear = document.getElementById('mailLeadCustomerClear');
  var contact = document.getElementById('mailLeadContact');
  var searchTimer = null;
  var requestSequence = 0;
  if (!form || !picker || !input || !select || !results || !selected || !clear) { return; }

  function escapeHtml(value) {
    return String(value || '').replace(/[&<>"']/g, function (character) {
      return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[character];
    });
  }

  function initials(value) {
    var parts = String(value || '').trim().split(/\s+/).filter(Boolean);
    return ((parts[0] || 'U').charAt(0) + (parts.length > 1 ? parts[parts.length - 1].charAt(0) : '')).toUpperCase();
  }

  function closeResults() {
    results.classList.remove('is-open');
    results.innerHTML = '';
  }

  function showState(text) {
    results.innerHTML = '<div class="w-lead-live-empty">' + escapeHtml(text) + '</div>';
    results.classList.add('is-open');
  }

  function selectedOption() {
    return select.selectedOptions && select.selectedOptions[0] && select.selectedOptions[0].value ? select.selectedOptions[0] : null;
  }

  function renderSelected() {
    var option = selectedOption();
    if (!option) {
      selected.innerHTML = '';
      selected.classList.remove('is-active');
      clear.classList.remove('is-visible');
      return;
    }
    var name = option.dataset.name || option.textContent || '';
    var meta = [option.dataset.number, option.dataset.place].filter(Boolean).join(' · ');
    selected.innerHTML = '<span class="w-lead-selected-value__mark">' + escapeHtml(initials(name)) + '</span><span class="w-lead-selected-value__copy"><strong>' + escapeHtml(name) + '</strong><span>' + escapeHtml(meta || 'Unternehmen ausgewählt') + '</span></span><span uk-icon="check"></span>';
    selected.classList.add('is-active');
    clear.classList.add('is-visible');
  }

  function filterContacts() {
    if (!contact) { return; }
    var customerId = select.value;
    Array.from(contact.options).forEach(function (option, index) {
      if (index === 0) { return; }
      var visible = !customerId || option.dataset.customer === customerId;
      option.hidden = !visible;
      option.disabled = !visible;
    });
    if (contact.selectedOptions[0] && contact.selectedOptions[0].disabled) { contact.value = ''; }
  }

  function chooseCustomer(item) {
    select.innerHTML = '<option value="">Bitte wählen</option>';
    if (item && item.id) {
      var option = document.createElement('option');
      option.value = String(item.id);
      option.textContent = String(item.name || ('Unternehmen #' + item.id));
      option.dataset.name = option.textContent;
      option.dataset.number = String(item.number || '');
      option.dataset.place = String(item.place || item.subline || item.city || '');
      option.selected = true;
      select.appendChild(option);
      input.value = option.dataset.name;
    } else {
      input.value = '';
    }
    input.setCustomValidity('');
    closeResults();
    renderSelected();
    filterContacts();
    select.dispatchEvent(new Event('change', {bubbles: true}));
  }

  function resultButton(item) {
    var button = document.createElement('button');
    var name = String(item.name || ('Unternehmen #' + item.id));
    button.type = 'button';
    button.className = 'w-lead-live-result';
    button.setAttribute('role', 'option');
    button.innerHTML = '<span class="w-lead-live-result__avatar">' + escapeHtml(initials(name)) + '</span><span class="w-lead-live-result__copy"><strong>' + escapeHtml(name) + '</strong><span>' + escapeHtml(item.subline || item.place || 'Unternehmen') + '</span></span>';
    button.addEventListener('click', function () { chooseCustomer(item); });
    return button;
  }

  function search() {
    var query = input.value.trim();
    var sequence = ++requestSequence;
    if (query.length < 2) {
      showState('Mindestens zwei Zeichen eingeben.');
      return;
    }
    showState('Unternehmen werden gesucht …');
    fetch('/system/leads/customer-search?q=' + encodeURIComponent(query) + (document.querySelector('#mailLeadCreateForm [name="_lead_tenant"]') ? '&tenant=' + encodeURIComponent(document.querySelector('#mailLeadCreateForm [name="_lead_tenant"]').value) : ''), {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
      .then(function (response) { if (!response.ok) { throw new Error('HTTP ' + response.status); } return response.json(); })
      .then(function (data) {
        if (sequence !== requestSequence) { return; }
        var items = data && Array.isArray(data.items) ? data.items : [];
        results.innerHTML = '';
        if (!items.length) { showState('Keine passenden Unternehmen gefunden.'); return; }
        items.forEach(function (item) { results.appendChild(resultButton(item)); });
        results.classList.add('is-open');
      })
      .catch(function () { if (sequence === requestSequence) { showState('Unternehmenssuche derzeit nicht verfügbar.'); } });
  }

  function scheduleSearch() {
    window.clearTimeout(searchTimer);
    searchTimer = window.setTimeout(search, (Number(document.documentElement.dataset.liveSearchDelay)||300));
  }

  input.addEventListener('input', function () {
    var option = selectedOption();
    if (option && input.value.trim() !== String(option.dataset.name || option.textContent).trim()) {
      select.value = '';
      renderSelected();
      filterContacts();
    }
    input.setCustomValidity('');
    scheduleSearch();
  });
  input.addEventListener('focus', scheduleSearch);
  clear.addEventListener('click', function () { chooseCustomer(null); input.focus(); });
  input.addEventListener('keydown', function (event) {
    var buttons = Array.from(results.querySelectorAll('button.w-lead-live-result'));
    var active = results.querySelector('.is-keyboard-active');
    var index = buttons.indexOf(active);
    if (event.key === 'Escape') { closeResults(); return; }
    if (!buttons.length) { return; }
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault();
      index = event.key === 'ArrowDown' ? Math.min(buttons.length - 1, index + 1) : Math.max(0, index <= 0 ? 0 : index - 1);
      buttons.forEach(function (button) { button.classList.remove('is-keyboard-active'); });
      buttons[index].classList.add('is-keyboard-active');
      buttons[index].scrollIntoView({block: 'nearest'});
    } else if (event.key === 'Enter' && active) {
      event.preventDefault();
      active.click();
    }
  });
  document.addEventListener('click', function (event) { if (!picker.contains(event.target)) { closeResults(); } });
  form.addEventListener('submit', function (event) {
    if (!select.value) {
      event.preventDefault();
      input.setCustomValidity('Bitte ein Unternehmen aus der Trefferliste auswählen.');
      input.reportValidity();
      input.focus();
    }
  });

  var initial = selectedOption();
  if (initial) { input.value = initial.dataset.name || initial.textContent || ''; }
  renderSelected();
  filterContacts();
})();
