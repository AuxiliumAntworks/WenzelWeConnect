(function () {
  'use strict';

  var interactiveSelector = 'a,button,input,select,textarea,label,summary,[role="button"],[contenteditable="true"]';

  function normalizedText(element) {
    return String(element.textContent || element.getAttribute('aria-label') || element.getAttribute('title') || '')
      .replace(/\s+/g, ' ')
      .trim()
      .toLowerCase();
  }

  function linksIn(row, selector) {
    return Array.prototype.slice.call(row.querySelectorAll(selector))
      .filter(function (link) {
        return link instanceof HTMLAnchorElement && link.href && !link.hasAttribute('download');
      });
  }

  function preferredLink(row) {
    var explicit = row.getAttribute('data-row-link');
    if (explicit) {
      return { href: explicit, target: row.getAttribute('data-row-link-target') || '' };
    }

    var actionLinks = linksIn(row, '.w-table-actions a[href], .wc-actions a[href], [data-row-actions] a[href]');
    var detailLink = actionLinks.find(function (link) {
      var text = normalizedText(link);
      return text === 'details' || text === 'detail' || text.indexOf('details') !== -1;
    });
    if (detailLink) {
      return detailLink;
    }
    if (actionLinks.length === 1) {
      return actionLinks[0];
    }

    var rowLinks = linksIn(row, 'a[href]');
    return rowLinks.length === 1 ? rowLinks[0] : null;
  }

  function rowTarget(row) {
    if (!row || row.closest('[data-row-link-disabled]')) {
      return null;
    }
    return preferredLink(row);
  }

  function decorate(scope) {
    Array.prototype.slice.call((scope || document).querySelectorAll('tbody tr, article[data-row-link]')).forEach(function (row) {
      var target = rowTarget(row);
      if (!target) {
        row.classList.remove('w-row-link-enabled');
        row.removeAttribute('role');
        row.removeAttribute('tabindex');
        return;
      }
      row.classList.add('w-row-link-enabled');
      row.setAttribute('role', 'link');
      row.setAttribute('tabindex', '0');
    });
  }

  function openTarget(target, row) {
    if (!target) {
      return;
    }
    var href = typeof target === 'string' ? target : target.href;
    if (!href) {
      return;
    }
    var linkTarget = typeof target === 'string' ? '' : (target.target || '');
    if (linkTarget === '_blank') {
      window.open(href, '_blank', 'noopener');
      return;
    }
    var navigation = new CustomEvent('wc:row-navigate', {
      cancelable: true, detail: { href: href, target: linkTarget, opener: row }
    });
    if (!document.dispatchEvent(navigation)) return;
    window.location.href = href;
  }

  document.addEventListener('click', function (event) {
    var row = event.target && event.target.closest ? event.target.closest('.w-row-link-enabled') : null;
    if (!row || event.target.closest(interactiveSelector)) {
      return;
    }
    openTarget(rowTarget(row), row);
  });

  document.addEventListener('keydown', function (event) {
    if (event.key !== 'Enter' && event.key !== ' ') {
      return;
    }
    var row = event.target && event.target.closest ? event.target.closest('.w-row-link-enabled') : null;
    if (!row || event.target.closest(interactiveSelector)) {
      return;
    }
    event.preventDefault();
    openTarget(rowTarget(row), row);
  });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { decorate(document); });
  } else {
    decorate(document);
  }

  new MutationObserver(function (mutations) {
    mutations.forEach(function (mutation) {
      mutation.addedNodes.forEach(function (node) {
        if (node.nodeType === 1) {
          decorate(node);
        }
      });
    });
  }).observe(document.documentElement, { childList: true, subtree: true });
})();
