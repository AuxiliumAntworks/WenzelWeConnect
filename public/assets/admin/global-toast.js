(function () {
  'use strict';

  var root = document.documentElement;
  var cssDuration = getComputedStyle(root).getPropertyValue('--w-toast-duration').trim();
  var defaultDuration = parseInt(cssDuration, 10) || 5000;
  defaultDuration = Math.max(1500, Math.min(30000, defaultDuration));
  var recentToasts = new Map();

  function plainText(value) {
    var box = document.createElement('div');
    box.innerHTML = String(value || '');
    return (box.textContent || box.innerText || '').replace(/\s+/g, ' ').trim();
  }

  function toastKey(options, status) {
    return [status, plainText(options.title || title(status)), plainText(options.message || '')].join('|').toLowerCase();
  }

  function isDuplicate(options, status) {
    var now = Date.now();
    var key = toastKey(options, status);
    recentToasts.forEach(function (timestamp, storedKey) {
      if (now - timestamp > 2000) recentToasts.delete(storedKey);
    });
    if (recentToasts.has(key) && now - recentToasts.get(key) < 2000) return true;
    recentToasts.set(key, now);
    return false;
  }

  function stack() {
    var el = document.getElementById('w-toast-stack');
    if (!el) {
      el = document.createElement('div');
      el.id = 'w-toast-stack';
      el.className = 'w-toast-stack wc-toast-stack';
      el.setAttribute('role', 'region');
      el.setAttribute('aria-label', 'Systemmeldungen');
      document.body.appendChild(el);
    }
    return el;
  }

  function icon(status) {
    return status === 'success' ? 'check' : status === 'danger' ? 'warning' : status === 'warning' ? 'warning' : 'info';
  }

  function title(status) {
    return status === 'success' ? 'Gespeichert' : status === 'danger' ? 'Fehler' : status === 'warning' ? 'Hinweis' : 'Information';
  }

  function dismiss(toast) {
    if (!toast || toast.classList.contains('is-leaving')) return;
    toast.classList.add('is-leaving');
    window.setTimeout(function () { toast.remove(); }, 230);
  }

  function show(options) {
    if (typeof options === 'string') options = { message: options };
    options = options || {};
    var status = ['success', 'danger', 'warning', 'info', 'primary'].indexOf(options.status) >= 0 ? options.status : 'info';
    if (isDuplicate(options, status)) return null;
    var duration = parseInt(options.timeout || options.duration, 10);
    if (!Number.isFinite(duration) || duration <= 0) duration = defaultDuration;
    duration = Math.max(1500, Math.min(30000, duration));

    var toast = document.createElement('article');
    toast.className = 'w-toast wc-toast w-toast--' + status + ' wc-toast--' + status;
    toast.style.setProperty('--w-toast-time', duration + 'ms');
    toast.setAttribute('role', status === 'danger' ? 'alert' : 'status');
    toast.innerHTML = '<div class="w-toast__icon wc-toast__icon"><span uk-icon="icon:' + icon(status) + ';ratio:.82"></span></div>' +
      '<div class="w-toast__content wc-toast__content"><strong class="w-toast__title wc-toast__title"></strong><div class="w-toast__message wc-toast__message"></div></div>' +
      '<button type="button" class="w-toast__close wc-toast__close" aria-label="Meldung schließen">×</button>' +
      '<div class="w-toast__progress wc-toast__progress" aria-hidden="true"></div>';
    toast.querySelector('.w-toast__title').textContent = options.title || title(status);
    toast.querySelector('.w-toast__message').innerHTML = options.message || '';
    toast.querySelector('.w-toast__close').addEventListener('click', function () { dismiss(toast); });

    var timer = window.setTimeout(function () { dismiss(toast); }, duration);
    toast.addEventListener('mouseenter', function () { window.clearTimeout(timer); });
    toast.addEventListener('mouseleave', function () {
      timer = window.setTimeout(function () { dismiss(toast); }, Math.max(1200, Math.round(duration * .35)));
    });
    var toastStack = stack();
    toastStack.appendChild(toast);
    while (toastStack.children.length > 4) {
      toastStack.firstElementChild.remove();
    }
    toast.addEventListener('focusin', function () { window.clearTimeout(timer); });
    toast.addEventListener('focusout', function () {
      timer = window.setTimeout(function () { dismiss(toast); }, Math.max(1200, Math.round(duration * .35)));
    });
    if (window.UIkit && UIkit.icon) UIkit.icon(toast.querySelector('[uk-icon]'));
    return toast;
  }


  function consumeQueue() {
    var queue = window.WenzelToastQueue;
    if (!Array.isArray(queue) || queue.length === 0) return;
    var pending = queue.splice(0, queue.length);
    pending.forEach(function (item) {
      show(item || {});
    });
  }

  function consumeSources(scope) {
    (scope || document).querySelectorAll('.w-toast-source:not([data-w-toast-consumed])').forEach(function (source) {
      source.setAttribute('data-w-toast-consumed', '1');
      show({message: source.innerHTML, status: source.dataset.wToastStatus || 'primary', title: source.dataset.wToastTitle || ''});
      source.remove();
    });
  }

  function convertTopLevelAlerts() {
    document.querySelectorAll('main.w-container > .uk-alert-success[uk-alert], main.w-container > .uk-alert-danger[uk-alert], main.w-container > .uk-alert-warning[uk-alert], main.w-container > .uk-alert-primary[uk-alert]').forEach(function (alert) {
      if (alert.dataset.wToastConsumed || alert.dataset.wToastIgnore === '1') return;
      alert.dataset.wToastConsumed = '1';
      var status = alert.classList.contains('uk-alert-danger') ? 'danger' : alert.classList.contains('uk-alert-warning') ? 'warning' : alert.classList.contains('uk-alert-success') ? 'success' : 'primary';
      show({message: alert.innerHTML, status: status});
      alert.remove();
    });
  }

  window.WenzelToast = {show: show, dismiss: dismiss, duration: defaultDuration};
  window.WenzelToastFlush = consumeQueue;

  function bindDemoButtons() {
    document.addEventListener('click', function (event) {
      var button = event.target.closest && event.target.closest('[data-wc-toast-demo]');
      if (!button) return;
      var status = button.getAttribute('data-wc-toast-demo') || 'info';
      var messages = {
        success: ['Gespeichert', 'Die Änderungen wurden erfolgreich gespeichert.'],
        warning: ['Prüfung notwendig', 'Bitte kontrollieren Sie die markierten Angaben.'],
        danger: ['Fehler', 'Die Aktion konnte nicht abgeschlossen werden.'],
        info: ['Information', 'Diese Einstellung wirkt systemweit.']
      };
      var content = messages[status] || messages.info;
      show({status: status, title: content[0], message: content[1]});
    });
  }

  function init() {
    consumeQueue();
    consumeSources(document);
    bindDemoButtons();
    convertTopLevelAlerts();
    if (window.UIkit) {
      UIkit.notification = function (options) { return show(options); };
    }
    new MutationObserver(function (mutations) {
      mutations.forEach(function (m) {
        m.addedNodes.forEach(function (node) {
          if (node.nodeType !== 1) return;
          consumeSources(node.matches && node.matches('.w-toast-source') ? node.parentNode : node);
        });
      });
      convertTopLevelAlerts();
    }).observe(document.body, {childList:true, subtree:true});
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
