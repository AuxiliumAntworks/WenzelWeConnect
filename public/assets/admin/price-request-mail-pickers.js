(() => {
  'use strict';
  if (!window.WenzelCompanyPicker) return;
  const contact = document.getElementById('spotQuickContact');
  if (!contact) return;
  const normalize = value => String(value || '').toLocaleLowerCase('de');
  const input = document.createElement('input');
  input.type = 'search'; input.className = 'uk-input'; input.id = 'spotQuickContactSearch';
  const label = contact.labels?.[0] || (contact.previousElementSibling?.tagName === 'LABEL' ? contact.previousElementSibling : null);
  if (label) label.htmlFor = input.id;
  contact.before(input); contact.hidden = true;
  const contactItem = option => ({id: option.value, name: option.dataset.baseLabel || option.textContent, subline: option.dataset.meta || ''});
  window.WenzelCompanyPicker.mount({input, value: contact, kind: 'contact', label: 'Ansprechpartner', minLength: 0,
    search: async query => Array.from(contact.options).filter(o => o.value && normalize(o.textContent + ' ' + (o.dataset.meta || '')).includes(normalize(query))).map(contactItem),
    initial: contact.value ? contactItem(contact.selectedOptions[0]) : null});
  const sync = () => { input.disabled = contact.disabled; contact.dispatchEvent(new Event('change', {bubbles: true})); };
  document.getElementById('spotQuickCustomer')?.addEventListener('change', sync);
  sync();
  const boxes = Array.from(document.querySelectorAll('input[name="spot_dispatcher_user_ids[]"]'));
  if (!boxes.length) return;
  const container = boxes[0].closest('label').parentElement;
  const search = document.createElement('input'); search.type = 'search'; search.className = 'uk-input';
  const value = document.createElement('input'); value.type = 'hidden';
  container.before(search, value);
  const options = boxes.map(box => {
    const label = box.closest('label');
    return {id: box.value, name: label.querySelector('strong')?.textContent || label.textContent, subline: label.querySelector('.w-small')?.textContent || '', box, label};
  });
  const redraw = () => options.forEach(item => { item.label.hidden = !item.box.checked; });
  window.WenzelCompanyPicker.mount({input: search, value, kind: 'contact', label: 'Disponenten hinzufügen', minLength: 0,
    search: async query => options.filter(o => !o.box.checked && normalize(o.name + ' ' + o.subline).includes(normalize(query))),
    onSelect: item => {
      item.box.checked = true; redraw();
      // Selected recipients stay visible as removable checkboxes; clear only the search slot.
      value.value = ''; value.dispatchEvent(new Event('change', {bubbles: true}));
    }});
  boxes.forEach(box => box.addEventListener('change', redraw));
  redraw();
})();
