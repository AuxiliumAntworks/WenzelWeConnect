(function () {
  function renumber(relation) {
    relation.querySelectorAll('.js-ftl-position').forEach(function (position, index) {
      position.querySelectorAll('[name]').forEach(function (field) {
        field.name = field.name.replace(/spot_ftl_relations\[[^\]]+\]/, 'spot_ftl_relations[' + relation.dataset.relIndex + ']')
          .replace(/\[positions\]\[[^\]]+\]/, '[positions][' + index + ']');
      });
      position.querySelector('.js-remove-ftl-position').hidden = relation.querySelectorAll('.js-ftl-position').length <= 1;
    });
  }
  function updateLoading(position) {
    position.querySelector('.js-ftl-loading-other').hidden = position.querySelector('.js-ftl-loading-type').value !== 'other';
  }
  window.WenzelFtlPositions = {
    renumber: renumber,
    bind: function (relation) {
      renumber(relation);
      relation.querySelectorAll('.js-ftl-position').forEach(updateLoading);
      relation.addEventListener('change', function (event) {
        if (event.target.matches('.js-ftl-loading-type')) updateLoading(event.target.closest('.js-ftl-position'));
      });
      relation.addEventListener('click', function (event) {
        if (event.target.closest('.js-add-ftl-position')) {
          var template = document.getElementById('spotFtlPositionTemplate');
          relation.querySelector('.js-ftl-positions').appendChild(template.content.cloneNode(true));
          renumber(relation);
        }
        if (event.target.closest('.js-remove-ftl-position') && relation.querySelectorAll('.js-ftl-position').length > 1) {
          event.target.closest('.js-ftl-position').remove();
          renumber(relation);
        }
      });
    }
  };
})();
