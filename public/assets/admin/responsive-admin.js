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

  function initializeBackToTop(){
    var button = document.querySelector('[data-wc-back-to-top]');
    if (!button) return;

    var ticking = false;
    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function updateVisibility(){
      var documentHeight = Math.max(document.body.scrollHeight, document.documentElement.scrollHeight);
      var threshold = Math.min(640, Math.round(window.innerHeight * 0.75));
      var isVisible = documentHeight > window.innerHeight + threshold && window.scrollY > threshold;
      button.classList.toggle('is-visible', isVisible);
      button.setAttribute('aria-hidden', isVisible ? 'false' : 'true');
      button.tabIndex = isVisible ? 0 : -1;
      ticking = false;
    }

    function requestUpdate(){
      if (ticking) return;
      ticking = true;
      window.requestAnimationFrame(updateVisibility);
    }

    button.addEventListener('click', function(){
      window.scrollTo({top: 0, left: 0, behavior: reduceMotion ? 'auto' : 'smooth'});
    });
    window.addEventListener('scroll', requestUpdate, {passive: true});
    window.addEventListener('resize', requestUpdate, {passive: true});
    updateVisibility();
  }

  function initializeHeaderTitleTooltip(){
    if (!window.UIkit || !window.UIkit.tooltip) return;
    document.querySelectorAll('body > main.w-container > header.wc-page-header :is(.wc-page-header__title, .wc-page-header__kicker, .wc-page-header__subtitle:not(:has(.wc-badge)))').forEach(function(title){
    var tooltip = null;
    function update(){
      var clipped = window.matchMedia('(max-width:960px)').matches && title.scrollHeight > title.clientHeight + 1;
      if (clipped && !tooltip) {
        var safeTitle = document.createElement('span');
        safeTitle.textContent = title.textContent;
        title.setAttribute('data-header-title-tooltip', '');
        tooltip = window.UIkit.tooltip(title, {title: safeTitle.outerHTML, pos: 'bottom', delay: 0});
      } else if (!clipped && tooltip) {
        tooltip.$destroy();
        tooltip = null;
        title.removeAttribute('tabindex');
        title.removeAttribute('data-header-title-tooltip');
      }
    }
    new ResizeObserver(update).observe(title);
    window.addEventListener('resize', update, {passive:true});
    document.fonts.ready.then(update);
    update();
    });
  }

  document.addEventListener('DOMContentLoaded', function(){
    enhanceResponsiveTables();
    markWideScrollAreas();
    normalizeActionBars();
    initializeBackToTop();
    initializeHeaderTitleTooltip();
  });
})();
