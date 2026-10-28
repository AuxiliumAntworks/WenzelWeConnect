(()=>{
    'use strict';
    const form=document.querySelector('[data-toll-settings-form]');
    if(!form)return;
    const input=form.querySelector('[name="nl_correction"]'),error=form.querySelector('[data-toll-field-error]');
    const valid=()=>/^\d{1,9}(?:[.,]\d{1,2})?$/.test(input.value.trim());
    function mark(){
        input.setAttribute('aria-invalid','true');error.hidden=false;
        error.textContent='Bitte einen Betrag ab 0 mit höchstens zwei Nachkommastellen eingeben (maximal 999.999.999,99 €).';
    }
    function focus(){input.scrollIntoView({block:'center'});input.focus({preventScroll:true});}
    input.addEventListener('input',()=>{if(valid()){input.removeAttribute('aria-invalid');error.hidden=true;}});
    form.addEventListener('submit',event=>{if(!input.disabled&&!valid()){event.preventDefault();mark();focus();}});
    if(input.getAttribute('aria-invalid')==='true')focus();
})();
(()=>{
    'use strict';
    const filter=document.querySelector('[data-tariff-filter]');
    if(filter)filter.querySelector('[name="country"]').addEventListener('change',()=>{filter.querySelector('[name="source"]').disabled=true;filter.requestSubmit();});
    const refresh=document.querySelector('[data-tariff-refresh]');
    if(refresh)refresh.addEventListener('submit',()=>{refresh.querySelector('[type="submit"]').disabled=true;refresh.querySelector('[data-tariff-progress]').textContent=' Amtliche Quelle wird abgerufen …';});
})();
