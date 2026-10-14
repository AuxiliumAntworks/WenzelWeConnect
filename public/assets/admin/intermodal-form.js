'use strict';
(()=>{
 function init(root){if(root.dataset.ready)return;root.dataset.ready='1';
 const loading=root.querySelector('[data-ftl-loading]'),loadingOther=root.querySelector('[data-ftl-loading-other]');
 if(loading&&loadingOther){const sync=()=>{loadingOther.hidden=loading.value!=='other';loadingOther.querySelector('input').required=loading.value==='other';};loading.addEventListener('change',sync);sync();}
 const quantity=root.querySelector('[name="intermodal_ftl[quantity]"]'),price=root.querySelector('[name="intermodal_ftl[price]"]'),total=root.querySelector('[data-ftl-total]');
 function decimal(value){let v=value.trim().replace(/EUR|€/gi,'').replace(/\s/g,'');if(v.includes(','))v=v.replace(/\./g,'').replace(',','.');return Number(v);}
 if(quantity&&price&&total){const sum=()=>{const q=decimal(quantity.value),p=decimal(price.value);total.textContent=price.value.trim()&&Number.isFinite(q)&&Number.isFinite(p)?'Gesamtpreis Komplettladung: '+(q*p).toLocaleString('de-AT',{style:'currency',currency:'EUR'}):'Gesamtpreis Komplettladung: noch kein Positionspreis erfasst.';};quantity.addEventListener('input',sum);price.addEventListener('input',sum);sum();}
 const select=root.querySelector('[data-intermodal-connection]');
 const from=root.querySelector('[data-intermodal-terminal=from]'),to=root.querySelector('[data-intermodal-terminal=to]');
 const choiceField=root.querySelector('[data-intermodal-connection-field]'),status=root.querySelector('[data-intermodal-connection-status]');
 const options=Array.from(select.options).filter(o=>o.value!=='').map(option=>{
  let terminals=[];try{terminals=JSON.parse(option.dataset.terminals||'[]');}catch{}
  return {option,from:String(terminals[0]?.terminal_id||''),to:String(terminals[terminals.length-1]?.terminal_id||'')};
 });
 function update(){let terminals=[];try{terminals=JSON.parse(select.selectedOptions[0]?.dataset.terminals||'[]');}catch{}
 for(const [key,index] of [['road_to_rail',0],['rail_to_road',terminals.length-1]]){const el=root.querySelector('[data-terminal-summary="'+key+'"]');const t=terminals[index];el.textContent=t?[t.name,t.street,[t.zip,t.city,t.country].filter(Boolean).join(' ')].filter(Boolean).join(' · '):'Start- und Zielterminal auswählen';}
 root.querySelector('[data-intermodal-itinerary]').textContent=terminals.length?'Terminalfolge: '+terminals.map(t=>t.name).join(' → '):'Noch keine Bahnverbindung ausgewählt.';
 }
 function resolve(){
  const previous=select.value,complete=!!from.value&&!!to.value;
  const matches=complete?options.filter(o=>o.from===from.value&&o.to===to.value):[];
  select.replaceChildren(new Option('Bitte Streckenverlauf auswählen',''),...matches.map(o=>o.option.cloneNode(true)));
  select.value=matches.some(o=>o.option.value===previous)?previous:(matches.length===1?matches[0].option.value:'');
  choiceField.hidden=matches.length<2;
  select.required=matches.length>1;
  const message=!complete?'Bitte Start- und Zielterminal auswählen.':!matches.length?'Für diese Terminals ist keine verwendbare Bahnverbindung hinterlegt.':matches.length===1?'Bahnverbindung automatisch ermittelt.':select.value!==''?'Streckenverlauf ausgewählt.':'Mehrere Bahnverbindungen verfügbar. Bitte den Streckenverlauf auswählen.';
  status.textContent=message;
  to.setCustomValidity(complete&&!matches.length?message:'');
  update();
 }
 select.addEventListener('change',()=>{status.textContent='Streckenverlauf ausgewählt.';update();});
 from.addEventListener('change',resolve);to.addEventListener('change',resolve);resolve();
 root.querySelectorAll('[data-intermodal-address]').forEach(section=>{
 const extra=section.querySelector('[data-ftl-additional-stops]'),template=section.querySelector('[data-ftl-stop-template]'),add=section.querySelector('[data-ftl-stop-add]');
 function renumber(){if(!extra)return;const rows=Array.from(extra.children);rows.forEach((row,i)=>{row.querySelectorAll('[name]').forEach(el=>{el.name=el.name.replace(/\[\d+\]/,'['+i+']');});row.querySelectorAll('[id],[for]').forEach(el=>{for(const attr of ['id','for'])if(el.hasAttribute(attr))el.setAttribute(attr,el.getAttribute(attr).replace(/-\d+-/,'-'+i+'-'));});row.querySelector('[data-ftl-stop-up]').disabled=i===0;row.querySelector('[data-ftl-stop-down]').disabled=i===rows.length-1;});if(add)add.disabled=rows.length>=20;}
 if(add&&extra&&template){add.addEventListener('click',()=>{if(extra.children.length>=20)return;extra.insertAdjacentHTML('beforeend',template.innerHTML.replace(/__INDEX__/g,String(extra.children.length)));renumber();extra.lastElementChild.querySelector('input')?.focus();});extra.addEventListener('click',event=>{const row=event.target.closest('[data-ftl-additional-stop]');if(!row)return;if(event.target.closest('[data-ftl-stop-remove]'))row.remove();else if(event.target.closest('[data-ftl-stop-up]')&&row.previousElementSibling)extra.insertBefore(row,row.previousElementSibling);else if(event.target.closest('[data-ftl-stop-down]')&&row.nextElementSibling)extra.insertBefore(row.nextElementSibling,row);renumber();});renumber();}
 const input=section.querySelector('[data-address-search]'),button=section.querySelector('[data-address-search-button]'),results=section.querySelector('[data-address-results]');
 function applyAddress(item){
  section.querySelectorAll('[data-address-field]').forEach(el=>{
   const value=String(item[el.dataset.addressField]||'');
   // Preserve a known customer country even if the current catalog lacks it.
   if(el.tagName==='SELECT' && value && !Array.from(el.options).some(option=>option.value===value))el.add(new Option(value,value));
   el.value=value;
   el.dispatchEvent(new Event('input',{bubbles:true}));
   el.dispatchEvent(new Event('change',{bubbles:true}));
  });
 }
 const customerSelect=section.querySelector('[data-customer-address-select]'),adopt=section.querySelector('[data-customer-address-adopt]'),customerStatus=section.querySelector('[data-customer-address-status]');
 if(adopt&&customerSelect)adopt.addEventListener('click',()=>{
  let item;try{item=JSON.parse(customerSelect.selectedOptions[0]?.dataset.customerAddress||'null');}catch{}
  if(!item||typeof item!=='object'){customerStatus.textContent='Bitte eine Kundenadresse auswählen.';return;}
  applyAddress(item);
  results.replaceChildren();
  customerStatus.textContent='Kundenadresse übernommen. Noch nicht gespeichert.';
 });
 async function search(){const q=input.value.trim();if(q.length<3){results.textContent='Bitte mindestens 3 Zeichen eingeben.';return;}button.disabled=true;results.textContent='Suche läuft …';
 try{const r=await fetch('/system/intermodal/place-search?'+new URLSearchParams({q,country:section.querySelector('[data-address-field=country]').value}),{credentials:'same-origin'});const data=await r.json();if(!data.ok)throw Error(data.message||'Suche fehlgeschlagen.');results.replaceChildren();
 if(!data.results?.length)results.textContent='Keine Adresse gefunden. Sie können die Adresse manuell eintragen.';
 for(const item of data.results||[]){const b=document.createElement('button');b.type='button';b.className='uk-button uk-button-default uk-width-1-1 uk-margin-small-top';b.style.whiteSpace='normal';b.textContent=item.label||item.name||item.city;
 b.addEventListener('click',()=>{applyAddress(item);if(customerStatus)customerStatus.textContent='';results.textContent='Adresse übernommen. Bitte Baustein speichern.';});results.append(b);}
 }catch(e){results.textContent=e.message;}finally{button.disabled=false;}}
 button.addEventListener('click',search);input.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();search();}});
 });
 }
 document.querySelectorAll('[data-intermodal-form]').forEach(init);
})();
