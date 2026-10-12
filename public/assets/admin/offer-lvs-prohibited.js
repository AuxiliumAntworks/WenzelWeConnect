(function () {
  'use strict';
  const form = document.getElementById('offerBlockEditForm');
  const toggle = form && form.querySelector('[name="lvs_prohibited_customer"]');
  if (!toggle) return;
  function update() {
    form.querySelectorAll('[data-lvs-standard]').forEach(function (element) {
      element.hidden = toggle.checked;
    });
    const declaration = form.querySelector('[data-lvs-declaration]');
    if (declaration) declaration.hidden = !toggle.checked;
  }
  toggle.addEventListener('change', update);
  update();
})();
