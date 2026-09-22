'use strict';
(()=>{
 function leaflet(){if(window.L)return Promise.resolve();if(window.wIntermodalLeaflet)return window.wIntermodalLeaflet;
 return window.wIntermodalLeaflet=new Promise((resolve,reject)=>{const css=document.createElement('link');css.rel='stylesheet';css.href='/vendor/leaflet/leaflet.css';document.head.append(css);const js=document.createElement('script');js.src='/vendor/leaflet/leaflet.js';js.onload=resolve;js.onerror=()=>reject(Error('Die Karte konnte nicht geladen werden.'));document.head.append(js);});}
 async function init(root){if(root.dataset.ready)return;root.dataset.ready='1';const status=root.querySelector('[data-map-status]');
 try{await leaflet();const points=JSON.parse(root.dataset.mapPoints);const map=L.map(root.querySelector('[data-map-canvas]'),{scrollWheelZoom:false}).setView([48,14],5);L.tileLayer(root.dataset.tileUrl,{maxZoom:18,attribution:'© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>'}).addTo(map);
 const bounds=[];function info(s){const p=document.createElement('p');p.textContent=s;status.append(p);}function fit(){if(bounds.length>1)map.fitBounds(bounds,{padding:[24,24]});}
 for(const p of points){if(!p.has_coords)continue;bounds.push([p.lat,p.lng]);const popup=document.createElement('div');popup.textContent=p.idx+'. '+p.label+' · '+p.name+' · '+p.address;L.marker([p.lat,p.lng]).addTo(map).bindPopup(popup);}
 for(let i=0;i<points.length-1;i++){const a=points[i],b=points[i+1];if(a.mode_after==='rail'){
 if(a.rail_coords?.length>=2){L.polyline(a.rail_coords,{color:'#111429',weight:5}).addTo(map);a.rail_coords.forEach(c=>bounds.push(c));}continue;}
 if(!a.has_coords||!b.has_coords)continue;
 fetch('/system/intermodal/road-route?'+new URLSearchParams({from_lat:a.lat,from_lng:a.lng,to_lat:b.lat,to_lng:b.lng}),{credentials:'same-origin'}).then(r=>r.json()).then(r=>{if(!r.ok||!r.coords?.length)throw Error();L.polyline(r.coords,{color:'#82bc21',weight:5}).addTo(map);r.coords.forEach(c=>bounds.push(c));fit();}).catch(()=>info('Straßenverlauf für '+a.label+' → '+b.label+' derzeit nicht verfügbar.'));
 }fit();setTimeout(()=>map.invalidateSize(),200);
 }catch(e){status.textContent=e.message;}}
 document.querySelectorAll('[data-intermodal-map]').forEach(init);
})();
