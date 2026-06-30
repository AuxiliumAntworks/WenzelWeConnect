(function(){
  'use strict';

  function text(el){
    return (el && el.textContent ? el.textContent : '').replace(/\s+/g,' ').trim();
  }

  function enhanceResponsiveTables(){
    var tables = document.querySelectorAll('.w-table-card table.uk-table');
    tables.forEach(function(table){
      if (table.classList.contains('w-matrix-table') || table.classList.contains('w-block-table')) {
        return;
      }
      table.classList.add('w-responsive-table');
      var headers = Array.prototype.map.call(table.querySelectorAll('thead th'), text);
      table.querySelectorAll('tbody tr').forEach(function(row){
        Array.prototype.forEach.call(row.children, function(cell, index){
          if (!cell.hasAttribute('data-label')) {
            cell.setAttribute('data-label', headers[index] || '');
          }
        });
      });
    });
  }

  function markWideScrollAreas(){
    var areas = document.querySelectorAll('.w-table-card:not(.w-block-table-card), .w-matrix-scroll, .w-block-table-wrap, .w-country-checkbox-grid');
    areas.forEach(function(area){
      area.setAttribute('tabindex', '0');
      area.setAttribute('role', area.getAttribute('role') || 'region');
      area.setAttribute('aria-label', area.getAttribute('aria-label') || 'Horizontal scrollbarer Inhaltsbereich');
    });
  }

  function normalizeActionBars(){
    document.querySelectorAll('.w-actionbar .w-actions form').forEach(function(form){
      if (!form.style.display) {
        form.style.display = 'inline-flex';
      }
    });
  }

  document.addEventListener('DOMContentLoaded', function(){
    enhanceResponsiveTables();
    markWideScrollAreas();
    normalizeActionBars();
  });
})();
