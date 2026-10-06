(() => {
  'use strict';
  const start = () => {
    const switcher = document.querySelector('.wc-tenant-switcher');
    if (!switcher || switcher.closest('.wc-tenant-toolbar')) return;
    const navbar = document.querySelector('body > .w-top');
    let toolbar = switcher.parentElement;
    if (!toolbar.classList.contains('w-tabs-shell')) {
      toolbar = document.createElement('div');
      switcher.before(toolbar);
      toolbar.append(switcher);
      if (switcher.classList.contains('uk-margin-bottom')) {
        toolbar.classList.add('uk-margin-bottom');
        switcher.classList.remove('uk-margin-bottom');
      }
    }
    toolbar.classList.add('wc-tenant-toolbar');
    // Join the preceding in-flow surface, skipping assets and the fixed workspace shell.
    // Some settings nest their tabs as the first item of a neutral vertical stack.
    const main = toolbar.closest('main');
    let joinedPrevious = null;
    let joinedPath = [];
    const joinSurface = () => {
      const path = [];
      let previous = null;
      for (let current = toolbar; main && current && current !== main; current = current.parentElement) {
        path.push(current);
        previous = current.previousElementSibling;
        while (previous) {
          const style = getComputedStyle(previous);
          if (previous.getBoundingClientRect().height > 0 && style.display !== 'none'
              && style.position !== 'fixed' && style.position !== 'absolute') break;
          previous = previous.previousElementSibling;
        }
        if (previous) break;
      }
      if (previous === joinedPrevious) return;
      joinedPrevious?.classList.remove('wc-tenant-toolbar-previous');
      joinedPath.forEach(element => element.classList.remove('wc-tenant-toolbar-join'));
      joinedPrevious = previous;
      joinedPath = previous ? path : [];
      previous?.classList.add('wc-tenant-toolbar-previous');
      joinedPath.forEach(element => element.classList.add('wc-tenant-toolbar-join'));
    };
    joinSurface();
    const save = document.createElement('button');
    save.type = 'button';
    save.className = 'wc-button wc-button--primary wc-button--icon wc-tenant-toolbar__save';
    save.setAttribute('aria-label', 'Speichern');
    save.title = 'Speichern';
    // Lucide Save, ISC license: https://github.com/lucide-icons/lucide/blob/main/LICENSE
    save.innerHTML = '<svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15.2 3a2 2 0 0 1 1.4.6l3.8 3.8a2 2 0 0 1 .6 1.4V19a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z"/><path d="M17 21v-7a1 1 0 0 0-1-1H8a1 1 0 0 0-1 1v7"/><path d="M7 3v4a1 1 0 0 0 1 1h7"/></svg>';
    if (document.querySelector('[data-tenant-save]')) toolbar.append(save);
    const visible = element => element.getClientRects().length > 0 && getComputedStyle(element).visibility !== 'hidden';
    const target = () => {
      const candidates = Array.from(document.querySelectorAll('[data-tenant-save]')).filter(button => button.form && visible(button));
      const forms = new Set(candidates.map(button => button.form));
      // No arbitrary first-form submission on pages with independent save scopes.
      return forms.size === 1 ? candidates[0] : null;
    };
    const update = () => {
      joinSurface(); // Also reconnect after a dismissible notice is removed.
      const button = target();
      const disabled = !button || button.matches(':disabled') || button.getAttribute('aria-disabled') === 'true';
      if (save.disabled !== disabled) save.disabled = disabled;
    };
    save.addEventListener('click', () => {
      update();
      if (save.disabled) return;
      // Keep native validation, submitter values, onclick, Editor.js and existing submit listeners.
      target().click();
      update();
    });
    const size = () => {
      const top = navbar ? navbar.getBoundingClientRect().height : 0;
      toolbar.style.setProperty('--wc-tenant-toolbar-top', top + 'px');
      document.documentElement.style.setProperty('--wc-tenant-toolbar-offset', (top + toolbar.getBoundingClientRect().height) + 'px');
    };
    document.documentElement.classList.add('wc-has-tenant-toolbar');
    const observer = new ResizeObserver(size);
    if (navbar) observer.observe(navbar);
    observer.observe(toolbar);
    // Reflect fieldset permissions, tab visibility and temporary submit locks.
    new MutationObserver(update).observe(document.querySelector('main') || document.body, {
      subtree: true, childList: true, attributes: true,
      attributeFilter: ['disabled', 'aria-disabled', 'hidden', 'class', 'style']
    });
    window.addEventListener('pageshow', update);
    size();
    update();
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
