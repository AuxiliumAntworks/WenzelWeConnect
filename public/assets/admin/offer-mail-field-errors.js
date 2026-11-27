/* Angebotsmailformular: serverseitig gemeldeten Feldfehler anspringen und nach Korrektur entfernen (globale Formularregel). */
(() => {
  'use strict';
  const init = () => {
    const field = document.querySelector('[data-offer-mail-field-error]');
    if (!field) return;
    field.scrollIntoView({block: 'center'});
    field.focus({preventScroll: true});
    field.addEventListener('input', () => {
      const error = document.getElementById(field.getAttribute('aria-describedby') || '');
      field.removeAttribute('aria-invalid');
      field.removeAttribute('aria-describedby');
      if (error) error.hidden = true;
    }, {once: true});
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
