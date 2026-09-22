(function () {
  'use strict';
  document.querySelectorAll('.sn-comparison').forEach(function (comparison) {
    var buttons=Array.from(comparison.querySelectorAll('.sn-adopt-field'));
    if (!buttons.length) return;
    var rows=Array.from(comparison.querySelectorAll('tr[data-field]'));
    var target={customer_id:Number(comparison.dataset.customerId),address_id:Number(comparison.dataset.addressId),customer_name:comparison.dataset.customerName,label:comparison.dataset.addressLabel,fields:{}};
    rows.forEach(function(row) {target.fields[row.dataset.field]=row.dataset.current;});
    if (!target.customer_id) target=null;
    var feedback=comparison.querySelector('.sn-adopt-feedback');
    var normalize=function(value) {return String(value || '').trim().replace(/\s+/g,' ').toLowerCase();};
    function update(next) {
      target=next;
      rows.forEach(function(row) {
        var button=row.querySelector('.sn-adopt-field');
        if (!button) return;
        button.hidden=!target || !row.dataset.source || ShippingnetFormat.key(row.dataset.source,row.dataset.field)===ShippingnetFormat.key((target.display_fields || target.fields)[row.dataset.field],row.dataset.field);
      });
    }
    comparison.addEventListener('sn:comparison-changed',function(event) {update(event.detail.target);});
    buttons.forEach(function(button) {
      button.addEventListener('click',async function () {
        if (!target) return;
        var chosen=target;var field=button.dataset.adoptField;var row=button.closest('tr');
        if (!window.confirm(button.dataset.label+' „'+row.dataset.source+'“ für '+chosen.customer_name+' · '+chosen.label+' übernehmen? Der Wert wird sofort gespeichert.')) return;
        var controls=Array.from(comparison.closest('article').querySelectorAll('button,input,select')).map(function(element) {return [element,element.disabled];});
        controls.forEach(function(pair) {pair[0].disabled=true;});feedback.textContent='Wert wird gespeichert …';
        var body=new URLSearchParams({_csrf:comparison.querySelector('.sn-adopt-token input').value,job_id:comparison.dataset.sourceJob,run_id:comparison.dataset.sourceRun,line:comparison.dataset.sourceLine,customer_id:chosen.customer_id,address_id:chosen.address_id,field:field,expected:chosen.fields[field] || ''});
        try {
          var response=await fetch('/system/settings/shippingnet-companies/adopt-field',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'},body:body.toString()});
          var result=await response.json();
          if (!response.ok || !result.ok) throw new Error(result.message || 'Übernahme fehlgeschlagen.');
          if (target && target.customer_id===chosen.customer_id && target.address_id===chosen.address_id) {
            var next=chosen.address_id ? result.comparison.addresses.find(function(item) {return item.address_id===chosen.address_id;}) : result.comparison.customer;
            update(next || null);
            var uidWarning=comparison.querySelector('.sn-vat-uid-warning');
            var normUid=function(value) {return String(value || '').replace(/[^a-z0-9]/gi,'').toUpperCase();};
            if (uidWarning) uidWarning.hidden=!(next && next.vat_check && [comparison.querySelector('tr[data-field="uid_number"]').dataset.source,next.fields.uid_number].some(function(uid) {return !!uid && normUid(uid)!==normUid(next.vat_check.uid);}));
            rows.forEach(function(item) {
              var value=next ? next.fields[item.dataset.field] || '' : '';
              var different=item.dataset.field!=='legal_name' && !!next && ShippingnetFormat.key(item.dataset.source,item.dataset.field)!==ShippingnetFormat.key((next.display_fields || next.fields)[item.dataset.field],item.dataset.field);
              var display=next && next.display_fields ? next.display_fields[item.dataset.field] : value;
              item.querySelector('.sn-local-value').textContent=(item.dataset.field==='country_code' ? ShippingnetFormat.country(display) : display) || '—';item.classList.toggle('is-different',different);item.querySelector('.sn-difference').hidden=!different;
            });
            comparison.dispatchEvent(new CustomEvent('sn:field-adopted',{detail:{comparison:result.comparison,customerId:chosen.customer_id,addressId:chosen.address_id}}));
          }
          feedback.textContent='Wert gespeichert. Für eine aktualisierte Einstufung einen neuen Testlauf starten.';
        } catch (error) {feedback.textContent=error.message || 'Übernahme nicht bestätigt. Vergleich neu laden und prüfen.';}
        finally {controls.forEach(function(pair) {pair[0].disabled=pair[1];});}
      });
    });
  });
}());
