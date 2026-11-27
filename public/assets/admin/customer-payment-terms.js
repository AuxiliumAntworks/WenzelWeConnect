(function(){
  var mode=document.getElementById('customerInvoiceCycleMode');
  var period=document.getElementById('customerInvoiceCyclePeriod');
  var cycle=document.getElementById('customerInvoiceCycle')||document.querySelector('[name="invoice_cycle"]');
  function updateCycle(){
    if(!mode||!period||!cycle){return;}
    period.hidden=mode.value==='order';
    cycle.disabled=period.hidden;
  }
  function loadCycle(value){
    if(!cycle){return;}
    if(!mode){cycle.value=value;return;}
    mode.value=value.trim()==='pro Auftrag'?'order':'period';
    cycle.value=mode.value==='order'?'':value;
    updateCycle();
  }
  if(mode){mode.addEventListener('change',updateCycle);updateCycle();}

  var list=document.getElementById('customerPaymentDiscountTiers');
  var add=document.getElementById('customerPaymentDiscountAdd');
  if(!list||!add){return;}
  function row(){
var item=document.createElement('div');
item.className='wc-form-grid w-payment-discount-row uk-margin-small-top';
item.innerHTML='<div class="wc-field wc-form-grid__third"><label class="w-small">Skonto</label><div class="uk-inline uk-width-1-1"><span class="uk-form-icon uk-form-icon-flip w-muted">%</span><input class="uk-input" type="text" inputmode="decimal" pattern="[0-9]+([.,][0-9]{1,2})?" name="payment_discount_percent[]" placeholder="z. B. 2"></div></div><div class="wc-field wc-form-grid__third"><label class="w-small">bei Zahlung innerhalb</label><div class="uk-inline uk-width-1-1"><span class="uk-form-icon uk-form-icon-flip w-muted">Tage</span><input class="uk-input" type="number" min="0" max="3650" step="1" name="payment_discount_days[]" placeholder="z. B. 10"></div></div><div class="wc-field wc-form-grid__third"><span aria-hidden="true"></span><div><button class="uk-button uk-button-default w-payment-discount-remove" type="button" aria-label="Skontostufe entfernen" title="Skontostufe entfernen"><span uk-icon="trash"></span></button></div></div>';
return item;
  }
  // Translogica-Sperre (Nutzerentscheidung 20.11.2026): Zahlungsziel/Skonto in Mandanten mit TL-Nummer deaktiviert.
  var lockHost=list.closest('[data-tl-payment-locked-tenants]');
  var lockedTenants=lockHost?lockHost.dataset.tlPaymentLockedTenants.split(',').filter(Boolean):[];
  function applyLock(locked){
    if(!lockHost){return;}
    lockHost.dataset.tlPaymentLocked=locked?'1':'0';
    var netInput=lockHost.querySelector('[name="payment_terms_days"]');
    if(netInput){netInput.disabled=locked;}
    add.disabled=locked;
    list.querySelectorAll('input,button').forEach(function(element){element.disabled=locked;});
    lockHost.querySelectorAll('[data-tl-payment-hint]').forEach(function(hint){hint.hidden=!locked;});
  }
  add.addEventListener('click',function(){
if(list.querySelectorAll('.w-payment-discount-row').length>=10){return;}
list.appendChild(row());
if(window.UIkit&&typeof window.UIkit.update==='function'){window.UIkit.update(list);}
  });
  list.addEventListener('click',function(event){
var button=event.target.closest('.w-payment-discount-remove');
if(button){button.closest('.w-payment-discount-row').remove();}
  });
  var nav=document.getElementById('customerPaymentTenants');
  var payload=document.getElementById('customerPaymentProfiles');
  if(!nav||!payload){return;}
  var profiles=JSON.parse(payload.textContent);
  var form=nav.closest('form');
  var net=form.elements.namedItem('payment_terms_days');
  var selected=nav.querySelector('[aria-current="page"]').dataset.paymentTenant;
  function values(){return JSON.stringify([net.value,mode?mode.value:'',cycle.value,Array.from(list.querySelectorAll('input')).map(function(input){return input.value;})]);}
  var clean=values();
  var recovered=nav.dataset.paymentRecovered==='1';
  nav.addEventListener('click',function(event){
    var link=event.target.closest('a[data-payment-tenant]');
    if(!link||event.ctrlKey||event.metaKey||event.shiftKey||event.altKey){return;}
    event.preventDefault();
    var tenant=link.dataset.paymentTenant;
    if(tenant===selected||!profiles[tenant]){return;}
    if((recovered||values()!==clean)&&!window.confirm('Ungespeicherte Zahlungsbedingungen für diesen Mandanten verwerfen? Andere Kundeneingaben bleiben erhalten.')){return;}
    var profile=profiles[tenant];
    net.value=profile.payment_terms_days===null?'':String(profile.payment_terms_days);
    loadCycle(profile.invoice_cycle);
    list.replaceChildren();
    profile.tiers.forEach(function(tier){
      var item=row();
      item.querySelector('[name="payment_discount_days[]"]').value=tier.days;
      item.querySelector('[name="payment_discount_percent[]"]').value=Number(tier.discount_percent).toFixed(2);
      list.append(item);
    });
    Object.keys(profile.fields).forEach(function(key){form.elements.namedItem(key).value=profile.fields[key];});
    nav.querySelectorAll('[aria-current]').forEach(function(item){item.removeAttribute('aria-current');});
    link.setAttribute('aria-current','page');
    selected=tenant; clean=values(); recovered=false;
    // The signed hidden fields are authoritative. Keep reload/bookmark and POST URL in agreement.
    var url=new URL(window.location.href); url.searchParams.set('payment_tenant',tenant);
    history.replaceState(history.state,'',url);
    applyLock(lockedTenants.indexOf(String(tenant))!==-1);
    if(window.UIkit&&typeof window.UIkit.update==='function'){window.UIkit.update(list);}
  });
})();
