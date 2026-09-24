(function(){
'use strict';
const form=document.querySelector('[data-tender-request-form]');if(!form)return;
const input=form.querySelector('#tender-request-recipient'),value=form.querySelector('[name=recipient]');input.removeAttribute('name');
const initial=JSON.parse(form.dataset.initial||'null');input.value=initial?.name||'';
WenzelCompanyPicker.mount({input,value,initial,kind:'contact',minLength:0,search:async(query,signal)=>{
 const params=new URLSearchParams({id:form.dataset.id,tenant:form.dataset.tenant,q:query});
 const response=await fetch('/system/tenders/request-people?'+params,{signal,headers:{Accept:'application/json'}});
 if(!response.ok)throw new Error('Empfänger konnten nicht geladen werden.');return (await response.json()).items||[];
}});
form.addEventListener('submit',event=>{input.setCustomValidity(Number(value.value)>0?'':'Bitte einen Empfänger aus der Trefferliste wählen.');if(!input.checkValidity()){event.preventDefault();input.reportValidity();}});
})();
