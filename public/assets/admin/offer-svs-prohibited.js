(function () {
  'use strict';
  const form = document.getElementById('offerBlockEditForm');
  const toggle = form && form.querySelector('[name="svs_prohibited_customer"]');
  if (!toggle) return;
  function update() {
    form.querySelectorAll('[data-svs-standard]').forEach(function (element) {
      element.hidden = toggle.checked;
    });
    const declaration = form.querySelector('[data-svs-declaration]');
    if (declaration) declaration.hidden = !toggle.checked;
  }
  toggle.addEventListener('change', update);
  update();
})();
