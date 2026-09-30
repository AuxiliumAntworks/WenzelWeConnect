(() => {
  'use strict';
  const form = document.querySelector('[data-mail-offer-form]');
  if (!form) return;
  const filter = form.querySelector('[data-mail-offer-filter]');
  filter?.addEventListener('input', () => {
    const query = filter.value.trim().toLocaleLowerCase('de');
    form.querySelectorAll('.mail-offer-block').forEach(row => { row.hidden = !row.textContent.toLocaleLowerCase('de').includes(query); });
  });
  const clarification = form.querySelector('[name="clarification"]');
  const confirmation = form.querySelector('[data-mail-offer-clarification-confirmation]');
  if (clarification && confirmation) {
    const resolved = confirmation.querySelector('[name="resolved"]');
    const normalize = value => value.replace(/\r\n?/g, '\n').trim();
    const original = normalize(clarification.dataset.mailOfferOriginal || '');
    function syncConfirmation(reset = false) {
      const template = form.querySelector('[name="block_template_id"]:checked');
      const needed = confirmation.dataset.mailOfferQuestions === '1'
        || normalize(clarification.value) !== original
        || template?.dataset.mailOfferMismatch === '1';
      confirmation.hidden = !needed;
      resolved.disabled = !needed;
      if (reset || !needed) resolved.checked = false;
    }
    clarification.addEventListener('input', () => syncConfirmation(true));
    form.querySelectorAll('[name="block_template_id"]').forEach(input => {
      input.addEventListener('change', () => syncConfirmation(true));
    });
    syncConfirmation();
  }
  let submitting = false;
  form.addEventListener('submit', event => {
    if (submitting) { event.preventDefault(); return; }
    submitting = true;
    const analysing = event.submitter?.value === 'analyse';
    form.querySelector('[data-mail-offer-status]').textContent = analysing ? 'Mail wird analysiert …' : 'Angaben werden geprüft …';
    // Keep the clicked submitter enabled so its action value is included in the POST.
    form.setAttribute('aria-busy', 'true');
  });
})();
