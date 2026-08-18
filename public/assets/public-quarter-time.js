(function () {
  'use strict';

  var allowedMinutes = ['00', '15', '30', '45'];

  function initializeQuarterTime(root) {
    var hourInput = root.querySelector('.w-quarter-time__hour');
    var minuteInput = root.querySelector('[data-quarter-minute-input]');
    var valueInput = root.querySelector('[data-quarter-time-value]');
    var controls = root.querySelectorAll('[data-quarter-direction]');
    if (!hourInput || !minuteInput || !valueInput) return;

    function minuteIndex() {
      var index = allowedMinutes.indexOf(String(minuteInput.value || '00'));
      return index < 0 ? 0 : index;
    }

    function syncValue() {
      var rawHour = String(hourInput.value || '').trim();
      if (rawHour === '') {
        valueInput.value = '';
        return;
      }
      var hour = Math.max(0, Math.min(23, parseInt(rawHour, 10) || 0));
      hourInput.value = String(hour).padStart(2, '0');
      var minute = allowedMinutes[minuteIndex()];
      minuteInput.value = minute;
      minuteInput.setAttribute('aria-valuenow', String(parseInt(minute, 10)));
      valueInput.value = String(hour).padStart(2, '0') + ':' + minute;
      valueInput.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function changeMinutes(direction) {
      var current = minuteIndex();
      var rawNext = current + direction;
      var next = (rawNext + allowedMinutes.length) % allowedMinutes.length;
      if (String(hourInput.value || '').trim() !== '' && (rawNext < 0 || rawNext >= allowedMinutes.length)) {
        var hour = parseInt(hourInput.value, 10) || 0;
        hourInput.value = String((hour + (rawNext < 0 ? -1 : 1) + 24) % 24).padStart(2, '0');
      }
      minuteInput.value = allowedMinutes[next];
      syncValue();
    }

    function applyValue(value) {
      var match = /^((?:[01]\d|2[0-3])):(00|15|30|45)(?::00)?$/.exec(String(value || '').trim());
      hourInput.value = match ? match[1] : '';
      minuteInput.value = match ? match[2] : '00';
      syncValue();
    }

    controls.forEach(function (button) {
      button.addEventListener('click', function () {
        changeMinutes(parseInt(button.getAttribute('data-quarter-direction'), 10) || 1);
      });
    });
    minuteInput.addEventListener('keydown', function (event) {
      if (event.key === 'ArrowUp' || event.key === 'ArrowDown') {
        event.preventDefault();
        changeMinutes(event.key === 'ArrowUp' ? 1 : -1);
      }
    });
    hourInput.addEventListener('input', syncValue);
    hourInput.addEventListener('change', syncValue);
    valueInput.addEventListener('quarter-time:set', function (event) {
      applyValue(event.detail && event.detail.value !== undefined ? event.detail.value : valueInput.value);
    });
    syncValue();
  }

  document.querySelectorAll('[data-quarter-time]').forEach(initializeQuarterTime);
})();
