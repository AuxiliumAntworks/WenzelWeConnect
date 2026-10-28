(() => {
  const form=document.querySelector('[data-freight-template-form]');
  if(!form)return;
  const fields=[...form.querySelectorAll('input:not([type="hidden"]):not(:disabled)')];
  function mark(field,message) {
    field.setAttribute('aria-invalid',message?'true':'false');
    const hint=document.getElementById(field.id+'-error');if(!hint)return;hint.textContent=message;hint.hidden=!message;
  }
  function message(field) {
    if(field.id==='template-customer-search')return field.value.trim()&&!document.getElementById('template-customerId').value?'Bitte einen Kunden aus der Trefferliste auswählen oder das Suchfeld leeren.':'';
    if(field.required&&!field.value.trim())return 'Bitte dieses Feld ausfüllen.';
    if(field.value.length>500||/[\x00-\x1f\x7f]/.test(field.value))return 'Bitte höchstens 500 Zeichen ohne Zeilenumbrüche eingeben.';
    if(field.id==='template-auftraggeberGp'&&field.value!==''&&!/^\d{3,12}$/.test(field.value))return 'Bitte 3 bis 12 Ziffern eingeben oder das Feld leer lassen.';
    if(field.name.includes('gewicht')&&field.value&&!/^\d+(?:[.,]\d+)?$/.test(field.value))return 'Bitte ein nicht negatives Gewicht eingeben.';
    if(/__(palettentausch|adr)\]/.test(field.name)&&!['','Ja','Nein'].includes(field.value))return 'Bitte Ja, Nein oder einen leeren Wert verwenden.';
    if(field.id.startsWith('template-signatur')&&field.value!==''&&!/[a-zA-Z0-9äöüÄÖÜß]/.test(field.value))return 'Bitte mindestens einen Erkennungsbegriff eingeben.';
    return '';
  }
  const customer=document.getElementById('template-customer-search'),customerId=document.getElementById('template-customerId');
  if(customer && customerId && window.WenzelCompanyPicker) {
    const picker=window.WenzelCompanyPicker.mount({input:customer,value:customerId,label:'Kunde aus WeConnect',initial:JSON.parse(customerId.dataset.customerInitial||'null'),canClear:!customer.readOnly,
      search:async(q,signal)=>{const response=await fetch('/system/tools/freight-converter/templates/customers?q='+encodeURIComponent(q),{credentials:'same-origin',cache:'no-store',signal});if(!response.ok)throw new Error('Kundensuche fehlgeschlagen.');return (await response.json()).items;},
      onSelect:()=>mark(customer,''),onClear:()=>mark(customer,'')});
    const help=document.createElement('div'),hint=picker.root.querySelector('.wc-company-picker__hint'),error=document.getElementById(customer.id+'-error');
    help.append(picker.selected,hint,error);picker.root.append(help);
    customer.setAttribute('aria-describedby',hint.id+' '+error.id);
  }
  const focusError=()=>{const field=fields.find(f=>f.getAttribute('aria-invalid')==='true');if(field){field.scrollIntoView({block:'center'});field.focus({preventScroll:true});}};
  fields.forEach(field=>field.addEventListener('input',()=>mark(field,message(field))));
  form.addEventListener('submit',event=>{
    if(event.submitter?.value==='reset')return;
    fields.forEach(field=>mark(field,message(field)));
    if(fields.some(field=>field.getAttribute('aria-invalid')==='true')){event.preventDefault();focusError();}
  });
  focusError();
})();
