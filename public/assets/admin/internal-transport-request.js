(function () {
    'use strict';
    const form = document.getElementById('internal-transport-request');
    if (!form) return;
    const field = name => form.elements.namedItem(name);
    let customer = JSON.parse(document.getElementById('itr-customer-data').textContent);
    const search = document.getElementById('itr-customer-search');
    const contacts = () => {
        const select = field('customer_contact_id'); select.replaceChildren(new Option('Bitte auswählen', ''));
        (customer?.contacts || []).forEach(contact => {const option=new Option(contact.name,contact.id);option.dataset.email=contact.email||'';option.dataset.phone=contact.phone||'';select.add(option);});
        select.disabled=!customer || !(customer.contacts||[]).length;
    };
    field('customer_contact_id').disabled=!customer || !(customer.contacts||[]).length;
    async function customerJson(query, signal) {
        const response = await fetch('/system/transport-requests/customers?' + query, {signal, headers:{Accept:'application/json'}});
        if (!response.ok) throw new Error('customer');
        return (await response.json()).data;
    }
    const picker = WenzelCompanyPicker.mount({input:search, value:field('customer_id'), initial:customer, label:'Unternehmen *',
        search:(q, signal) => customerJson('q=' + encodeURIComponent(q), signal),
        resolve:item => customerJson('id=' + encodeURIComponent(item.id)),
        onSelect:item => {
            customer=item; contacts(); field('contact_name').value='';
            field('email').value=item.email || ''; field('phone').value=item.phone || '';
        },
        onClear:() => {customer=null; contacts(); for (const name of ['contact_name','email','phone']) field(name).value='';}
    });
    // Stable IDs for the form's browser checks and accessible search relationship.
    picker.results.id='itr-customer-results'; search.setAttribute('aria-controls',picker.results.id);
    field('customer_contact_id').addEventListener('change',()=>{const contact=customer?.contacts.find(c=>String(c.id)===field('customer_contact_id').value);if(contact){field('contact_name').value=contact.name;field('email').value=contact.email;field('phone').value=contact.phone;}else{field('contact_name').value='';field('email').value=customer?.email||'';field('phone').value=customer?.phone||'';}});
    form.querySelectorAll('[data-customer-address]').forEach(button=>button.addEventListener('click',()=>{
        if(!customer){search.setCustomValidity('Bitte zuerst einen Kunden auswählen.');search.reportValidity();search.focus();return;}
        const prefix=button.dataset.customerAddress;for(const [target,source] of Object.entries({company:'name',street:'street',zip:'zip',city:'city',country:'country_code'})){const input=field(prefix+'_'+target);input.value=customer[source]||'';input.dispatchEvent(new Event('change',{bubbles:true}));}
    }));
    function required(input,active){input.required=active;const label=input.closest('label')?.querySelector('span');if(label){label.dataset.baseLabel??=label.textContent.replace(/\s*\*$/,'');label.textContent=label.dataset.baseLabel+(active?' *':'');}}
    function syncMode(){const mode=field('service_type').value;form.querySelectorAll('[data-transport-modes]').forEach(section=>{const active=section.dataset.transportModes.split(' ').includes(mode);section.hidden=!active;section.querySelectorAll('input,select,textarea').forEach(input=>input.disabled=!active);});
        for(const prefix of ['pickup','delivery']){required(field(prefix+'_country'),mode!=='warehouse');required(field(prefix+'_city'),['general_cargo','ltl','ftl','other'].includes(mode));}
        required(field('goods_description'),mode==='ftl');
        for(const name of ['container_type','container_count'])required(field(name),mode==='sea'&&field('sea_load').value==='fcl');
    }
    field('sea_load').addEventListener('change',syncMode);
    field('service_type').addEventListener('change',syncMode);syncMode();
    const items=document.getElementById('itr-items');let nextIndex=items.children.length;
    function totals(){let count=0,weight=0;items.querySelectorAll('[data-load-item]').forEach(item=>{const input=key=>item.querySelector('[name$="['+key+']"]');const q=Number(input('quantity').value)||0,w=Number(input('weight_per_colli_kg').value)||0;count+=q;weight+=q*w;input('quantity').min='1';input('quantity').step='1';
        const type=input('package_type').value;for(const dimension of ['length_cm','width_cm','height_cm'])required(input(dimension),['custom','special','bundle'].includes(type));required(input('custom_label'),['custom','special'].includes(type));required(input('un_number'),input('dangerous_goods').value==='1');
    });document.getElementById('itr-totals').textContent=count+' Colli · '+weight.toLocaleString('de-AT',{maximumFractionDigits:2})+' kg gesamt';items.querySelectorAll('[data-remove-item]').forEach(button=>button.disabled=items.children.length===1);document.getElementById('itr-add-item').disabled=items.children.length>=50;}
    document.getElementById('itr-add-item').addEventListener('click',()=>{if(items.children.length>=50)return;const template=document.createElement('template');template.innerHTML=document.getElementById('itr-item-template').innerHTML.replaceAll('__INDEX__',String(nextIndex++));items.append(template.content.cloneNode(true));totals();items.lastElementChild.querySelector('input').focus();});
    items.addEventListener('click',event=>{const button=event.target.closest('[data-remove-item]');if(button&&items.children.length>1){button.closest('[data-load-item]').remove();totals();}});items.addEventListener('input',totals);totals();
    form.addEventListener('submit',event=>{if(!field('customer_id').value){event.preventDefault();search.setCustomValidity('Bitte einen Kunden auswählen.');search.reportValidity();return;}form.querySelector('button[type="submit"]').disabled=true;document.getElementById('itr-submit-status').textContent='Anfrage wird gespeichert und intern gesendet …';});
    if(document.getElementById('itr-errors'))document.getElementById('itr-errors').focus();
})();
