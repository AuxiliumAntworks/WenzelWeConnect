(() => {
  'use strict';
  const field = document.querySelector('#offer-ai-assistant-note');
  const button = document.querySelector('[data-offer-ai-copy]');
  const source = document.querySelector('[data-offer-ai-copy-source]');
  if (!field || !button || !source) return;
  const sync = () => { button.disabled = field.value.trim() !== ''; };
  field.addEventListener('input', sync);
  button.addEventListener('click', () => {
    if (field.value.trim() !== '') return;
    field.value = source.content.textContent;
    field.dispatchEvent(new Event('input', {bubbles:true}));
    document.querySelector('[data-offer-ai-copy-status]').textContent = 'Kopiert – noch nicht gespeichert. Bitte beide Notizfelder prüfen.';
    field.focus();
  });
  sync();
})();
