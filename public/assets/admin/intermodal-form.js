'use strict';
(()=>{
 function init(root){if(root.dataset.ready)return;root.dataset.ready='1';
 const select=root.querySelector('[data-intermodal-connection]');
 function update(){let terminals=[];try{terminals=JSON.parse(select.selectedOptions[0]?.dataset.terminals||'[]');}catch{}
 for(const [key,index] of [['road_to_rail',0],['rail_to_road',terminals.length-1]]){const el=root.querySelector('[data-terminal-summary="'+key+'"]');const t=terminals[index];el.textContent=t?[t.name,t.street,[t.zip,t.city,t.country].filter(Boolean).join(' ')].filter(Boolean).join(' · '):'Bahnverbindung auswählen';}
 root.querySelector('[data-intermodal-itinerary]').textContent=terminals.length?'Terminalfolge: '+terminals.map(t=>t.name).join(' → '):'Noch keine Bahnverbindung ausgewählt.';
 }
 select.addEventListener('change',update);update();
 root.querySelectorAll('[data-intermodal-address]').forEach(section=>{
 const input=section.querySelector('[data-address-search]'),button=section.querySelector('[data-address-search-button]'),results=section.querySelector('[data-address-results]');
 async function search(){const q=input.value.trim();if(q.length<3){results.textContent='Bitte mindestens 3 Zeichen eingeben.';return;}button.disabled=true;results.textContent='Suche läuft …';
 try{const r=await fetch('/admin/intermodal/place-search?'+new URLSearchParams({q,country:section.querySelector('[data-address-field=country]').value}),{credentials:'same-origin'});const data=await r.json();if(!data.ok)throw Error(data.message||'Suche fehlgeschlagen.');results.replaceChildren();
 if(!data.results?.length)results.textContent='Keine Adresse gefunden. Sie können die Adresse manuell eintragen.';
 for(const item of data.results||[]){const b=document.createElement('button');b.type='button';b.className='uk-button uk-button-default uk-width-1-1 uk-margin-small-top';b.style.whiteSpace='normal';b.textContent=item.label||item.name||item.city;
 b.addEventListener('click',()=>{section.querySelectorAll('[data-address-field]').forEach(el=>{el.value=item[el.dataset.addressField]||'';});results.textContent='Adresse übernommen. Bitte Baustein speichern.';});results.append(b);}
 }catch(e){results.textContent=e.message;}finally{button.disabled=false;}}
 button.addEventListener('click',search);input.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();search();}});
 });
 }
 document.querySelectorAll('[data-intermodal-form]').forEach(init);
})();
