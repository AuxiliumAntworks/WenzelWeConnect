(() => {
  'use strict';
  const init=()=>{
    const root=document.getElementById('customerBookingLinks'), rows=document.getElementById('customerBookingRows');
    const add=document.getElementById('addCustomerBookingLink'), template=document.getElementById('customerBookingRowTemplate');
    if (!root || !add) return;
    let next=rows.children.length;
    const show=(field,message)=>{
      const error=field.closest('.wc-field').querySelector('[data-booking-error]');
      error.id=field.id+'-error';error.textContent=message;error.hidden=!message;
      if(message){field.setAttribute('aria-invalid','true');field.setAttribute('aria-describedby',error.id);}
      else{field.removeAttribute('aria-invalid');field.removeAttribute('aria-describedby');}
    };
    const validate=row=>{
      const label=row.querySelector('[data-booking-label]'), url=row.querySelector('[data-booking-url]');
      const used=!!(label.value.trim() || url.value.trim());
      label.setCustomValidity(used && !label.value.trim()?'Bitte eine Bezeichnung eingeben.':'');
      url.setCustomValidity('');
      if(used){
        try{const parsed=new URL(url.value.trim());if(!['http:','https:'].includes(parsed.protocol)||!parsed.hostname||parsed.username||parsed.password||/[\s\\]/.test(url.value.trim()))throw new Error();}
        catch(_){url.setCustomValidity('Bitte einen gültigen HTTP-/HTTPS-Link ohne Zugangsdaten eingeben.');}
      }
      return [label,url];
    };
    const refresh=()=>{add.disabled=rows.children.length>=20;};
    const bind=row=>{
      validate(row).forEach(field=>{
        field.addEventListener('input',()=>{validate(row).forEach(input=>{if(input.validity.valid)show(input,'');});});
        field.addEventListener('invalid',event=>{show(field,field.validationMessage);if(event.defaultPrevented)return;event.preventDefault();field.scrollIntoView({block:'center'});field.focus({preventScroll:true});});
      });
      row.querySelector('[data-booking-remove]').addEventListener('click',()=>{row.remove();refresh();});
    };
    Array.from(rows.children).forEach(bind);
    add.addEventListener('click',()=>{
      if(rows.children.length>=20)return;
      const fragment=template.content.cloneNode(true), index=next++;
      fragment.querySelectorAll('[id],[name],[for]').forEach(el=>['id','name','for'].forEach(attr=>{if(el.hasAttribute(attr))el.setAttribute(attr,el.getAttribute(attr).replaceAll('__INDEX__',index));}));
      const row=fragment.firstElementChild;rows.append(fragment);bind(row);refresh();row.querySelector('input').focus();
    });
    refresh();
    const serverError=document.getElementById('customer-booking-link-error');
    if(!serverError.hidden){
      document.getElementById('customer-edit-tab-logistics')?.click();
      const fields=Array.from(rows.children).flatMap(validate);
      const first=fields.find(field=>!field.validity.valid)||fields[0];
      if(first){
        show(first,first.validationMessage||serverError.textContent);
        const focus=()=>{first.scrollIntoView({block:'center'});first.focus({preventScroll:true});};
        if(document.readyState==='complete')focus();else window.addEventListener('load',()=>requestAnimationFrame(focus),{once:true});
      }
    }
  };
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();
