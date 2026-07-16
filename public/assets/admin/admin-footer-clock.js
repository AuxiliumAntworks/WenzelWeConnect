(function () {
  'use strict';

  var dates = Array.prototype.slice.call(document.querySelectorAll('[data-admin-footer-date]'));
  var clocks = Array.prototype.slice.call(document.querySelectorAll('[data-admin-footer-clock]'));
  if (!dates.length && !clocks.length) return;

  function formatter(timezone, type) {
    var options = type === 'date'
      ? { timeZone: timezone, day: '2-digit', month: '2-digit', year: 'numeric' }
      : { timeZone: timezone, hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false };
    try { return new Intl.DateTimeFormat('de-AT', options); }
    catch (error) {
      delete options.timeZone;
      return new Intl.DateTimeFormat('de-AT', options);
    }
  }

  function update() {
    var now = new Date();
    dates.forEach(function (element) {
      var timezone = element.getAttribute('data-timezone') || 'Europe/Vienna';
      element.textContent = formatter(timezone, 'date').format(now);
      element.setAttribute('datetime', now.toISOString());
    });
    clocks.forEach(function (element) {
      var timezone = element.getAttribute('data-timezone') || 'Europe/Vienna';
      element.textContent = formatter(timezone, 'time').format(now);
      element.setAttribute('datetime', now.toISOString());
    });
  }

  update();
  window.setTimeout(function tick() {
    update();
    window.setTimeout(tick, 1000 - (Date.now() % 1000));
  }, 1000 - (Date.now() % 1000));
}());
