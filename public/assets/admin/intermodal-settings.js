'use strict';
(()=>{
const form=document.querySelector('[data-intermodal-connection-form]');
if(form){const list=form.querySelector('[data-connection-legs]'),template=form.querySelector('template');function bounds(){const rows=[...list.children];rows.forEach((r,i)=>{r.querySelector('[data-leg-up]').disabled=i===0;r.querySelector('[data-leg-down]').disabled=i===rows.length-1;});}bounds();form.addEventListener('click',e=>{const button=e.target.closest('button');if(!button)return;const row=button.closest('[data-connection-leg]');if(button.hasAttribute('data-leg-add')){list.append(template.content.cloneNode(true));}else if(row){if(button.hasAttribute('data-leg-up')&&row.previousElementSibling)list.insertBefore(row,row.previousElementSibling);if(button.hasAttribute('data-leg-down')&&row.nextElementSibling)list.insertBefore(row.nextElementSibling,row);if(button.hasAttribute('data-leg-remove'))row.remove();}bounds();});}

const root=document.querySelector('[data-intermodal-segment-form]');if(!root)return;
const canvas=root.querySelector('[data-rail-preview]'),status=root.querySelector('[data-rail-preview-status]'),compareBox=root.querySelector('[data-rail-compare]'),positionsBox=root.querySelector('[data-rail-terminal-positions]'),cancelButton=root.querySelector('[data-rail-cancel]'),searchStatus=root.querySelector('[data-rail-searching]');
const generated=root.querySelector('[data-rail-generated]'),reverseBox=root.querySelector('[data-rail-reverse]'),statusSelect=root.querySelector('[data-rail-status]'),sourceNote=root.querySelector('[name=source_note]');
const proposalButtons=[...root.querySelectorAll('[data-rail-proposal]')];
// Zwei unabhängige Ermittlungsverfahren, die gegenübergestellt werden.
const SOURCES={
 auto:{label:'Automatische Ermittlung',color:'#348016',note:'Automatisch ermittelter Vorschlag; Verlauf noch zu prüfen'},
 network:{label:'Bahnnetz-Suche (OpenStreetMap)',color:'#111429',note:'Bahnnetz-Vorschlag (OpenStreetMap); Verlauf noch zu prüfen'},
 router:{label:'Bahn-Router',color:'#1e6fd9',note:'Bahn-Router-Vorschlag; Verlauf noch zu prüfen'}
};
let map,group,coords=JSON.parse(canvas.dataset.coords||'[]');
const variants={};
const details={};
let selectionRevision=0;   // Quelle -> [[lat,lng],...]
let chosen=null;     // übernommene Quelle (füllt das versteckte Feld) oder null bei Datei/Vorlage

function km(a,b){const r=Math.PI/180,lat=(b[0]-a[0])*r,lon=(b[1]-a[1])*r;return 12742*Math.asin(Math.min(1,Math.sqrt(Math.sin(lat/2)**2+Math.cos(a[0]*r)*Math.cos(b[0]*r)*Math.sin(lon/2)**2)));}
function finite(p){return Array.isArray(p)&&p.length>=2&&p.slice(0,2).every(Number.isFinite);}
function stats(list){if(!Array.isArray(list)||list.length<2||list.length>50000||!list.every(finite))return{points:0,km:0,gaps:1};let length=0;for(let i=1;i<list.length;i++){if(finite(list[i])&&finite(list[i-1]))length+=km(list[i-1],list[i]);}return{points:list.length,km:length,gaps:window.WIntermodalRailGeometry.split(list).gaps.length};}
function orient(list){return reverseBox.checked?[...list].reverse():list;}
function terminalPositions(){
 const positions=chosen?details[chosen]?.terminal_positions:null;
 if(!positions)return [];
 const entries=['from','to'].map(key=>({key,...positions[key],name:root.querySelector('[name='+key+'_terminal_id]').selectedOptions[0]?.textContent||'Terminal'}));
 if(!entries.every(p=>finite(p.terminal)&&finite(p.rail)&&Number.isFinite(p.distance_m)&&p.distance_m>=0))return [];
 return reverseBox.checked?entries.reverse():entries;
}
function positionText(point){return point.map(value=>value.toFixed(6)).join(', ');}
function popup(text){const element=document.createElement('span');element.textContent=text;return element;}
function renderPositions(){
 const positions=terminalPositions();positionsBox.textContent='';positionsBox.hidden=!positions.length;
 if(!positions.length)return;
 const heading=document.createElement('strong');heading.textContent='Gleispositionen des gewählten Verlaufs';positionsBox.append(heading);
 const rows=document.createElement('div');rows.className='uk-grid-small uk-child-width-1-2@m uk-margin-small-top';rows.setAttribute('uk-grid','');
 positions.forEach((position,index)=>{
  const row=document.createElement('div');row.dataset.railTerminalPosition=index===0?'from':'to';
  const label=document.createElement('strong');label.textContent=(index===0?'Abgang: ':'Ziel: ')+position.name;
  const coordinates=document.createElement('div');coordinates.dataset.railPositionCoords='';coordinates.textContent='Gleisposition: '+positionText(position.rail);
  const distance=document.createElement('div');distance.className='w-muted';distance.textContent=Math.round(position.distance_m)+' m vom Terminal'+(position.distance_m>20?' · angenähert':'');
  row.append(label,coordinates,distance);rows.append(row);
 });
 const legend=document.createElement('p');legend.className='w-muted uk-margin-small-top uk-margin-remove-bottom';legend.textContent='Blaue Marker: Terminalposition. Grüne Punkte: Anfang und Ende des Gleisverlaufs.';
 positionsBox.append(rows,legend);
}

async function init(){
 if(!window.L){await new Promise((resolve,reject)=>{const css=document.createElement('link');css.rel='stylesheet';css.href='/vendor/leaflet/leaflet.css';document.head.append(css);const script=document.createElement('script');script.src='/vendor/leaflet/leaflet.js';script.onload=resolve;script.onerror=reject;document.head.append(script);});}
 map=L.map(canvas,{scrollWheelZoom:true}).setView([48,14],5);
 const base=L.tileLayer(canvas.dataset.tileUrl,{maxZoom:19,attribution:'© OpenStreetMap-Mitwirkende'}).addTo(map);
 // Schienennetz-Overlay zum Ermitteln/Prüfen des Streckenverlaufs am echten Gleis.
 const overlayUrl=(canvas.dataset.railwayOverlayUrl||'').trim();
 if(overlayUrl){
  const railway=L.tileLayer(overlayUrl,{maxZoom:19,attribution:'Schienennetz: <a href="https://www.openrailwaymap.org/" target="_blank" rel="noopener">OpenRailwayMap</a> (CC-BY-SA&nbsp;2.0)'}).addTo(map);
  L.control.layers({'OpenStreetMap':base},{'Schienennetz (OpenRailwayMap)':railway},{collapsed:false}).addTo(map);
 }
 draw();
}

function draw(){
 renderPositions();
 if(!map)return;
 if(group){map.removeLayer(group);group=null;}
 const items=[];
 // Nicht übernommene Vergleichsvarianten dünn/gestrichelt in ihrer Quellenfarbe.
 for(const key of Object.keys(variants)){
  if(key===chosen||!SOURCES[key])continue;
  window.WIntermodalRailGeometry.split(orient(variants[key])).parts.forEach(part=>items.push(L.polyline(part,{color:SOURCES[key].color,weight:3,opacity:.6,dashArray:'6 6'})));
 }
 const primary=orient(coords);
 if(primary.length>=2){
  const checked=window.WIntermodalRailGeometry.split(primary);
  const primaryColor=chosen&&SOURCES[chosen]?SOURCES[chosen].color:'#111429';
  checked.parts.forEach(part=>items.push(L.polyline(part,{color:primaryColor,weight:4})));
  const positions=terminalPositions();
  if(positions.length){positions.forEach((position,index)=>{
   const label=(index===0?'Abgang: ':'Ziel: ')+position.name;
   items.push(L.marker(position.terminal).bindPopup(popup(label+' · Terminalposition: '+positionText(position.terminal))));
   items.push(L.circleMarker(position.rail,{color:'#245710',fillColor:'#82bc21',fillOpacity:1,radius:7,weight:2}).bindPopup(popup(label+' · Gleisposition: '+positionText(position.rail))));
  });}else{items.push(L.marker(primary[0]).bindPopup('Abgang'),L.marker(primary[primary.length-1]).bindPopup('Ziel'));}
  checked.gaps.forEach(gap=>{if(gap.from)items.push(L.circleMarker(gap.from,{color:'#d97706',radius:6}).bindPopup('Streckenlücke: '+gap.km.toFixed(1)+' km'));if(gap.to)items.push(L.circleMarker(gap.to,{color:'#d97706',radius:6}));});
  if(checked.gaps.length){statusSelect.value='unreviewed';status.textContent='Schienenverlauf unvollständig: '+checked.gaps.length+' Lücke(n), bis '+Math.max(...checked.gaps.map(g=>g.km||0)).toLocaleString('de-AT',{maximumFractionDigits:1})+' km. Lücken werden nicht als gerade Bahnlinie dargestellt. Bitte anderen Verlauf wählen oder importieren.';}
  else status.textContent='Verlauf mit '+coords.length.toLocaleString('de-AT')+' Punkten ohne große Geometrielücken. Bitte Fahrtrichtung und Terminalanschlüsse prüfen.';
 }
 if(!items.length)return;
 group=L.featureGroup(items).addTo(map);
 map.fitBounds(group.getBounds(),{padding:[20,20]});
}

function renderCompare(){
 const keys=Object.keys(variants).filter(k=>SOURCES[k]);
 if(!keys.length){compareBox.hidden=true;compareBox.textContent='';return;}
 compareBox.hidden=false;compareBox.textContent='';
 const table=document.createElement('table');table.className='uk-table uk-table-small uk-table-divider uk-margin-remove';
 table.innerHTML='<thead><tr><th>Quelle</th><th>Punkte</th><th>Länge</th><th>Geometrielücken</th><th>Terminalabstände</th><th></th></tr></thead>';
 const body=document.createElement('tbody');
 for(const key of keys){
  const s=stats(variants[key]),row=document.createElement('tr');
  const metrics=details[key]?.metrics;
  const values=[details[key]?.label||SOURCES[key].label,s.points.toLocaleString('de-AT'),s.km.toLocaleString('de-AT',{maximumFractionDigits:1})+' km',s.gaps?s.gaps+' – nicht übernehmbar':'keine',metrics?'Abgang '+Math.round(reverseBox.checked?metrics.to_m:metrics.from_m)+' m · Ziel '+Math.round(reverseBox.checked?metrics.from_m:metrics.to_m)+' m':'–'];
  values.forEach((value,index)=>{const cell=document.createElement('td');cell.textContent=value;if(index===0)cell.style.borderLeft='4px solid '+SOURCES[key].color;row.append(cell);});
  const cell=document.createElement('td');
  if(key===chosen){cell.textContent='✓ übernommen';}
  else{const b=document.createElement('button');b.type='button';b.className='uk-button uk-button-default uk-button-small';b.textContent='Diesen Verlauf übernehmen';b.dataset.adopt=key;if(s.gaps)b.disabled=true;cell.append(b);}
  row.append(cell);body.append(row);
 }
 table.append(body);compareBox.append(table);
}

function adopt(key){
 if(!variants[key]||stats(variants[key]).gaps)return;
 chosen=key;coords=variants[key];
 generated.value=JSON.stringify({type:'LineString',coordinates:coords.map(p=>[p[1],p[0]])});
 root.querySelector('[data-rail-template]').value='';root.querySelector('[data-rail-file]').value='';
 reverseBox.checked=false;statusSelect.value='unreviewed';
 sourceNote.value=details[key]?.source_note||SOURCES[key].note;
 draw();renderCompare();
}

function clearVariants(){for(const k of Object.keys(variants)){delete variants[k];delete details[k];}chosen=null;renderCompare();renderPositions();}

function read(data){if(data.type==='FeatureCollection'){if(data.features?.length!==1)throw Error('Genau eine LineString erforderlich.');data=data.features[0];}if(data.type==='Feature')data=data.geometry;if(data.type!=='LineString'||!Array.isArray(data.coordinates))throw Error('GeoJSON-LineString erforderlich.');return data.coordinates.map(p=>[p[1],p[0]]);}

root.querySelector('[data-rail-file]').addEventListener('change',async e=>{const file=e.target.files[0];if(!file)return;cancelPending();const revision=selectionRevision;try{if(file.size>5000000)throw Error('Datei zu groß (maximal 5 MB).');const parsed=read(JSON.parse(await file.text()));if(revision!==selectionRevision)return;coords=parsed;clearVariants();root.querySelector('[data-rail-template]').value='';generated.value='';statusSelect.value='unreviewed';draw();}catch(err){if(revision===selectionRevision)status.textContent=err.message;}});
root.querySelector('[data-rail-template]').addEventListener('change',async e=>{cancelPending();const revision=selectionRevision;if(!e.target.value)return;try{const response=await fetch('/system/settings/intermodal/template?'+new URLSearchParams({key:e.target.value}),{credentials:'same-origin'});if(!response.ok)throw Error('Vorlage nicht verfügbar.');const result=await response.json();if(revision!==selectionRevision)return;coords=result.coords;clearVariants();generated.value='';root.querySelector('[data-rail-file]').value='';statusSelect.value='unreviewed';draw();}catch(err){if(revision===selectionRevision)status.textContent=err.message;}});

let pending=null;
function setBusy(state){proposalButtons.forEach(b=>b.disabled=state);cancelButton.hidden=!state;searchStatus.hidden=!state;canvas.setAttribute('aria-busy',String(state));}
function cancelPending(){selectionRevision++;if(pending){pending.abort();pending=null;}setBusy(false);}
cancelButton.addEventListener('click',()=>{cancelPending();status.textContent='Suche abgebrochen.';});

for(const field of root.querySelectorAll('[name=from_terminal_id],[name=to_terminal_id]'))field.addEventListener('change',()=>{
 cancelPending();coords=[];clearVariants();
 if(group){map.removeLayer(group);group=null;}
 generated.value='';root.querySelector('[data-rail-template]').value='';root.querySelector('[data-rail-file]').value='';
 statusSelect.value='unreviewed';
 status.textContent='Terminalauswahl geändert. Bitte passenden Verlauf neu laden und prüfen.';
});

compareBox.addEventListener('click',e=>{const b=e.target.closest('[data-adopt]');if(b){cancelPending();adopt(b.dataset.adopt);}});

for(const button of proposalButtons)button.addEventListener('click',async()=>{
 const src=button.dataset.railSource; if(!SOURCES[src])return;
 cancelPending();const request=new AbortController();pending=request;setBusy(true);
 const timer=setTimeout(()=>request.abort(),13000);
 status.textContent='Gleisverlauf wird ermittelt und an die Terminalpositionen angenähert. Die Suche dauert höchstens wenige Sekunden …';
 try{
  const params=new URLSearchParams({from:root.querySelector('[name=from_terminal_id]').value,to:root.querySelector('[name=to_terminal_id]').value,source:src,exclude_id:root.querySelector('[name=id]').value});
  const response=await fetch('/system/settings/intermodal/proposal?'+params,{credentials:'same-origin',signal:request.signal});
  const result=await response.json();if(pending!==request)return;
  if(!response.ok)throw Error(result.error||'Vorschlag nicht verfügbar.');
  if(!Array.isArray(result.coords)||stats(result.coords).gaps)throw Error('Der Vorschlag enthält keinen vollständigen Gleisverlauf. Bitte eine andere Variante wählen.');
  variants[src]=result.coords;details[src]=result;
  if(src==='auto'||!chosen){adopt(src);}else{draw();renderCompare();status.textContent='Vergleichsvorschlag geladen. Der gewählte Verlauf bleibt erhalten; passende Variante mit „Diesen Verlauf übernehmen“ wählen.';}
 }catch(error){if(pending===request)status.textContent=error.name==='AbortError'?'Die Abfrage hat zu lange gedauert. Bitte eine Vorlage wählen oder einen Verlauf importieren.':error.message;}
 finally{clearTimeout(timer);if(pending===request){pending=null;setBusy(false);}}
});

reverseBox.addEventListener('change',()=>{cancelPending();statusSelect.value='unreviewed';draw();renderCompare();});
init().catch(()=>{status.textContent='Kartenvorschau konnte nicht geladen werden.';});
})();
