(function () {
  'use strict';
  document.querySelectorAll('.sn-decision').forEach(function (box) {
    var comparison=box.closest('article').querySelector('.sn-comparison');
    var action=box.querySelector('.sn-decision-action'), customer=box.querySelector('.sn-customer-choice'), address=box.querySelector('.sn-address-choice-select');
    var preview=box.querySelector('.sn-decision-preview'), apply=box.querySelector('.sn-decision-apply'), result=box.querySelector('.sn-decision-result'), feedback=box.querySelector('.sn-decision-feedback');
    var token='', version=0;
    function invalidate() {version++;token='';apply.hidden=true;result.hidden=true;result.replaceChildren();}
    action.addEventListener('change',function () {box.querySelector('.sn-decision-description').textContent=action.selectedOptions[0].textContent;});
    [action,customer,address].forEach(function (element) {element.addEventListener('change',invalidate);});
    comparison.addEventListener('sn:field-adopted',invalidate);
    function text(tag,value,parent) {var node=document.createElement(tag);node.textContent=value;parent.appendChild(node);return node;}
    async function request(body) {
      comparison.querySelectorAll('.sn-adopt-token input').forEach(function (input) {body.set(input.name,input.value);});
      var response=await fetch('/system/settings/shippingnet-companies/decision',{method:'POST',credentials:'same-origin',body:body});
      var data=await response.json();if (!response.ok || !data.ok) throw new Error(data.message || 'Entscheidung konnte nicht verarbeitet werden.');return data;
    }
    preview.addEventListener('click',async function () {
      invalidate();feedback.textContent='';if (!action.value) {feedback.textContent='Offen gelassen. Es werden keine Daten geändert.';return;}
      var current=version;preview.disabled=true;feedback.textContent='Änderungen werden geprüft …';
      try {
        var data=await request(new URLSearchParams({mode:'preview',decision:action.value,customer_id:customer.value,address_id:address.value,job_id:comparison.dataset.sourceJob,run_id:comparison.dataset.sourceRun,line:comparison.dataset.sourceLine}));
        if (current!==version) return;
        text('h4',data.plan.label,result);text('p','Shipping.net-Zieladresse: '+data.plan.target_address,result);
        data.plan.notes.forEach(function (note) {text('p',note,result);});
        var labels={name:'Kundenname',legal_name:'Rechtlicher Name',note:'Adressnotiz',street_addition:'Adresszusatz',region_id:'Region',street:'Straße',zip:'PLZ',city:'Ort',country_code:'Land',uid_number:'UID',phone:'Telefon',email:'E-Mail',name_addition:'Namenszusatz',source_customer_number:'Shipping.net-Nummer',external_customer_id:'Externe Hauptkundennummer'};
        data.plan.operations.forEach(function (op) {
          var fields=Object.keys(op.values).filter(function (key) {return labels[key] && (!op.before || String(op.before[key] || '')!==String(op.values[key] || ''));});
          if (!fields.length) return;
          text('h5',({customers:'Unternehmen',customer_addresses:'Niederlassung',customer_external_ids:'Shipping.net-Zuordnung'}[op.table])+(op.before ? ' ändern' : ' anlegen'),result);
          var table=text('table','',result);table.className='uk-table uk-table-small uk-table-divider';var head=text('tr','',text('thead','',table));['Feld','Bisher','Nachher'].forEach(function (label) {text('th',label,head);});
          var body=text('tbody','',table);fields.forEach(function (key) {var row=text('tr','',body);text('th',labels[key],row);text('td',(key==='country_code' ? ShippingnetFormat.country(op.before && op.before[key]) : op.before && op.before[key]) || '—',row).dataset.label='Bisher';text('td',(key==='country_code' ? ShippingnetFormat.country(op.values[key]) : op.values[key]) || '—',row).dataset.label='Nachher';});
        });
        token=data.token;result.hidden=false;apply.hidden=false;feedback.textContent='Noch nichts gespeichert. Die Entscheidung gilt sofort beim Speichern, auch aus einem Testlauf.';
      } catch (error) {if (current===version) feedback.textContent=error.message;}
      finally {preview.disabled=false;}
    });
    apply.addEventListener('click',async function () {
      if (!token) return;var chosen=token;token='';apply.disabled=true;preview.disabled=true;
      var controls=Array.from(box.querySelectorAll('input,select')).map(function (element) {return [element,element.disabled];});controls.forEach(function (pair) {pair[0].disabled=true;});
      try {
        var data=await request(new URLSearchParams({mode:'apply',token:chosen}));
        comparison.dispatchEvent(new CustomEvent('sn:field-adopted',{detail:{comparison:data.comparison,customerId:data.result.customer_id,addressId:data.result.address_id}}));
        action.value='';invalidate();feedback.textContent='Entscheidung gespeichert. Für eine aktuelle Gesamteinstufung den Testlauf aktualisieren.';
      } catch (error) {invalidate();feedback.textContent=error.message;}
      finally {apply.disabled=false;preview.disabled=false;controls.forEach(function (pair) {pair[0].disabled=pair[1];});}
    });
  });
}());
