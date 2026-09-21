(function () {
  'use strict';
  var config=document.getElementById('snCountryConfig');
  var countries=config ? JSON.parse(config.textContent) : {names:{AT:'Österreich',DE:'Deutschland',CH:'Schweiz'},aliases:{}};
  function code(value) {var text=String(value || '').trim();return countries.aliases[text.toLowerCase()] || text.toUpperCase();}
  function country(value) {if (!value) return '';var id=code(value);return countries.names[id] || 'Land nicht erkannt ('+value+')';}
  function key(value,field) {
    if (field==='country_code') return code(value).toLowerCase();
    var text=String(value || '').trim().toLowerCase().replace(/ß/g,'ss').replace(/&/g,' und ');
    if (['name','legal_name','name_addition'].includes(field)) {
      text=text.replace(/\bgesellschaft\s+(?:m\s*\.?\s*b\s*\.?\s*h\.?|mit\s+beschr[aä]nkter\s+haftung)\b\.?/gu,'gmbh')
        .replace(/\bg\s*\.?\s*m\s*\.?\s*b\s*\.?\s*h\b\.?/gu,'gmbh').replace(/\b(?:ges\.?\s*m\.?\s*b\.?\s*h|gesmbh)\b\.?/gu,'gmbh')
        .replace(/\baktiengesellschaft\b/gu,'ag').replace(/\bkommanditgesellschaft\b/gu,'kg').replace(/\ba\s*\.\s*g\b\.?/gu,'ag').replace(/\bk\s*\.\s*g\b\.?/gu,'kg');
    }
    if (['street','city','name'].includes(field)) text=text.replace(/\bst\.(?=\s|$)/gu,'sankt');
    if (field==='street') text=text.replace(/str\.(?=\s|\d|$)/gu,'strasse').replace(/\bstr\b/gu,'strasse').replace(/g\.(?=\s|\d|$)/gu,'gasse');
    return text.replace(/\s+/g,' ').trim();
  }
  window.ShippingnetFormat={key:key,country:country};
}());
