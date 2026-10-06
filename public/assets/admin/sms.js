(() => {
    'use strict';
    const form = document.getElementById('sms-form');
    if (!form || !window.WenzelCompanyPicker) return;
    const el = id => document.getElementById('sms-' + id);
    const initial = JSON.parse(document.getElementById('sms-initial').textContent);
    const companyId = el('company-id'), contactId = el('contact-id');
    const clearContact = () => {
        contactId.value = ''; el('contact').value = ''; el('mobile').value = '';
        el('recipient-context').value = ''; el('recipient-signature').value = '';
        contactId.dispatchEvent(new Event('change', {bubbles:true}));
        el('contact').disabled = !Number(companyId.value);
    };
    const search = async (kind, q, signal) => {
        const url = new URL('/system/tools/sms/search', location.origin);
        for (const [k,v] of Object.entries({kind, q, tenant:form.dataset.tenant, customer:companyId.value})) url.searchParams.set(k,v);
        const response = await fetch(url, {signal, credentials:'same-origin', headers:{Accept:'application/json'}});
        if (!response.ok) throw new Error('Suche nicht verfügbar');
        return (await response.json()).items;
    };
    window.WenzelCompanyPicker.mount({input:el('company'),value:companyId,initial:initial.company,
        search:(q,s)=>search('company',q,s),onSelect:item=>{el('company').title=item.name;clearContact();},onClear:()=>{el('company').title='';clearContact();}});
    window.WenzelCompanyPicker.mount({input:el('contact'),value:contactId,kind:'contact',initial:initial.contact,
        search:(q,s)=>search('contact',q,s),onClear:()=>{
            el('mobile').value='';el('recipient-context').value='';el('recipient-signature').value='';
        },onSelect:item=>{
            el('contact').title=item.name;el('mobile').value = item.mobile || '';
            el('recipient-context').value = item.fields.context;
            el('recipient-signature').value = item.fields.signature;
        }});
    el('contact').disabled = !Number(companyId.value);
    el('company').title=initial.company?.name||'';el('contact').title=initial.contact?.name||'';
    el('contact').placeholder = 'Name, E-Mail oder Telefonnummer …';
    const basic = new Set(Array.from('@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà'));
    const extended = new Set(Array.from('\f^{}\\[~]|€'));
    const update = () => {
        const text = el('body').value, chars = Array.from(text);
        const gsm = chars.every(c=>basic.has(c)||extended.has(c));
        const units = gsm ? chars.reduce((n,c)=>n+(extended.has(c)?2:1),0) : text.length;
        const segments = units === 0 ? 0 : units <= (gsm?160:70) ? 1 : Math.ceil(units/(gsm?153:67));
        el('counter').textContent = `${chars.length} Zeichen · ca. ${segments} ${segments===1?'SMS-Segment':'SMS-Segmente'} · maximal ${form.dataset.limit}`;
    };
    el('body').addEventListener('input',update);update();
    form.addEventListener('submit',event=>{
        if (!el('recipient-context').value || !el('recipient-signature').value) {
            event.preventDefault();el('contact').setCustomValidity('Bitte einen Kunden-Ansprechpartner auswählen.');el('contact').reportValidity();return;
        }
        el('send').disabled = true;
    });
})();
