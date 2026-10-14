(function () {
  'use strict';
  var maxSize = 12 * 1024 * 1024;
  function validate(input) {
    var files = Array.from(input.files || []);
    if (files.length > 5) return 'Maximal 5 Fotos für Fahrerinstruktionen möglich.';
    for (var file of files) {
      if (!file.size || file.size > maxSize) return 'Ein Foto darf maximal 12 MB groß sein.';
      if (!/\.(jpe?g|png|webp)$/i.test(file.name)) return 'Bitte JPG-, PNG- oder WebP-Fotos auswählen.';
    }
    return '';
  }
  window.PublicRequestDriverPhotos = { validate: validate };
  var input = document.getElementById('req_driver_photos');
  var list = document.getElementById('req_driver_photos_selection');
  if (!input || !list) return;
  function render() {
    list.replaceChildren();
    var error = validate(input);
    input.setCustomValidity(error);
    input.setAttribute('aria-invalid', error ? 'true' : 'false');
    input.setAttribute('aria-describedby', 'req_driver_photos_hint' + (error ? ' req_driver_photos_selection' : ''));
    if (error) {
      var alert = document.createElement('p');
      alert.className = 'uk-text-danger';
      alert.setAttribute('role', 'alert');
      alert.textContent = error;
      list.appendChild(alert);
    }
    Array.from(input.files || []).forEach(function (file, index) {
      var row = document.createElement('div');
      row.className = 'uk-flex uk-flex-middle uk-flex-wrap uk-margin-small-top';
      var name = document.createElement('span');
      name.className = 'uk-text-break uk-margin-small-right';
      name.textContent = file.name;
      var remove = document.createElement('button');
      remove.type = 'button';
      remove.className = 'uk-button uk-button-default';
      remove.textContent = 'Entfernen';
      remove.setAttribute('aria-label', file.name + ' entfernen');
      remove.addEventListener('click', function () {
        var remaining = new DataTransfer();
        Array.from(input.files).forEach(function (item, i) { if (i !== index) remaining.items.add(item); });
        input.files = remaining.files;
        input.dispatchEvent(new Event('change', { bubbles: true }));
      });
      row.append(name, remove);
      list.appendChild(row);
    });
  }
  input.form.addEventListener('change', function (event) { if (event.target === input) render(); });
  render();
})();
