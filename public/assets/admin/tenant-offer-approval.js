(function(){
 'use strict';
 document.querySelectorAll('[data-approval-people]').forEach(root=>{
  const people=JSON.parse(root.dataset.approvalPeople),input=root.querySelector('input:not([type="hidden"])'),value=root.querySelector('[data-approval-selected]'),list=root.querySelector('[data-approval-selection]'),maximum=Math.max(1,parseInt(root.dataset.approvalMax||'100',10));
  input.removeAttribute('name');const selected=new Set();
  WenzelCompanyPicker.mount({input,value,kind:'contact',minLength:0,search:async query=>selected.size>=maximum?[]:people.filter(p=>!selected.has(String(p.id))&&(p.name+' '+p.subline).toLocaleLowerCase().includes(query.toLocaleLowerCase())),onSelect:person=>{
   if(selected.has(String(person.id))||selected.size>=maximum)return;selected.add(String(person.id));
   const row=document.createElement('div'),hidden=document.createElement('input'),remove=document.createElement('button');
   hidden.type='hidden';hidden.name=root.dataset.approvalField||'approver_contact_ids[]';hidden.value=person.id;
   remove.type='button';remove.className='wc-button wc-button--secondary';remove.textContent=person.name+' entfernen';
   remove.addEventListener('click',()=>{selected.delete(String(person.id));row.remove();});row.append(hidden,remove);list.append(row);
  }});
 });
})();
