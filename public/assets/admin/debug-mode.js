(function () {
  'use strict';

  const panel = document.querySelector('[data-debug-panel]');
  if (!panel) return;

  const clientFields = {};
  panel.querySelectorAll('[data-debug-client]').forEach(function (element) {
    clientFields[element.getAttribute('data-debug-client')] = element;
  });
  const errorOutput = panel.querySelector('[data-debug-errors]');
  const errorCount = panel.querySelector('[data-debug-error-count]');
  const copySource = panel.querySelector('[data-debug-copy-source]');

  function safeLocation(value) {
    if (!value) return '—';
    try {
      const url = new URL(value, window.location.href);
      const keys = Array.from(url.searchParams.keys());
      return url.origin + url.pathname + (keys.length ? ' ? Felder: ' + Array.from(new Set(keys)).join(', ') : '');
    } catch (error) {
      return 'nicht auswertbar';
    }
  }

  function setField(name, value) {
    if (clientFields[name]) clientFields[name].textContent = value || '—';
  }

  function refreshClientData() {
    const navigation = performance.getEntriesByType ? performance.getEntriesByType('navigation')[0] : null;
    const connection = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
    setField('page', safeLocation(window.location.href));
    setField('referrer', safeLocation(document.referrer));
    setField('viewport', window.innerWidth + ' × ' + window.innerHeight + ' px / ' + (window.screen ? window.screen.width + ' × ' + window.screen.height + ' px' : 'unbekannt') + ' / DPR ' + (window.devicePixelRatio || 1));
    setField('user_agent', navigator.userAgent || '—');
    setField('locale', (navigator.language || '—') + ' / ' + (Intl.DateTimeFormat().resolvedOptions().timeZone || '—'));
    setField('network', (navigator.onLine ? 'online' : 'offline') + (connection ? ' / ' + (connection.effectiveType || 'Typ unbekannt') + (connection.downlink ? ' / ' + connection.downlink + ' Mbit/s' : '') : ''));
    setField('navigation', navigation ? (navigation.type || 'navigate') + ' / DOM ' + Math.round(navigation.domContentLoadedEventEnd || 0) + ' ms / Load ' + Math.round(navigation.loadEventEnd || 0) + ' ms' : 'Performance-Daten nicht verfügbar');
    setField('dom', String(document.querySelectorAll('*').length));
    renderErrors();
  }

  function renderErrors() {
    const events = Array.isArray(window.__wDebugEvents) ? window.__wDebugEvents : [];
    if (errorCount) errorCount.textContent = String(events.length);
    if (!errorOutput) return;
    if (!events.length) {
      errorOutput.textContent = 'Keine JavaScript-, Promise- oder Ressourcenfehler seit Beginn dieser Seitenanfrage erfasst.';
      return;
    }
    errorOutput.textContent = events.map(function (event, index) {
      const location = event.source ? '\n  Quelle: ' + event.source + (event.line ? ':' + event.line + ':' + event.column : '') : '';
      const stack = event.stack ? '\n  Stack: ' + event.stack : '';
      return (index + 1) + '. [' + event.time + '] ' + String(event.type || 'Fehler').toUpperCase() + ': ' + (event.message || 'Unbekannter Fehler') + location + stack;
    }).join('\n\n');
  }

  function diagnosisText() {
    const lines = ['Wenzel WeConnect – Sysadmin-Diagnose', 'Erstellt: ' + new Date().toISOString(), ''];
    panel.querySelectorAll('.w-debug-card').forEach(function (card) {
      const heading = card.querySelector('h3');
      if (heading) lines.push('## ' + heading.textContent.trim());
      card.querySelectorAll('.w-debug-list > div').forEach(function (row) {
        const label = row.querySelector('dt');
        const value = row.querySelector('dd');
        if (label && value) lines.push(label.textContent.trim() + ': ' + value.textContent.trim());
      });
      const pre = card.querySelector('pre');
      if (pre) lines.push(pre.textContent.trim());
      lines.push('');
    });
    return lines.join('\n');
  }

  async function copyDiagnosis(button) {
    refreshClientData();
    const text = diagnosisText();
    if (copySource) copySource.value = text;
    try {
      await navigator.clipboard.writeText(text);
    } catch (error) {
      if (!copySource) return;
      copySource.hidden = false;
      copySource.select();
      document.execCommand('copy');
      copySource.hidden = true;
    }
    const original = button.innerHTML;
    button.innerHTML = '<span uk-icon="check"></span> Kopiert';
    window.setTimeout(function () { button.innerHTML = original; }, 1800);
  }

  const refreshButton = panel.querySelector('[data-debug-refresh]');
  if (refreshButton) refreshButton.addEventListener('click', refreshClientData);
  const copyButton = panel.querySelector('[data-debug-copy]');
  if (copyButton) copyButton.addEventListener('click', function () { copyDiagnosis(copyButton); });
  window.addEventListener('online', refreshClientData);
  window.addEventListener('offline', refreshClientData);
  refreshClientData();
  window.setInterval(renderErrors, 1500);
})();
