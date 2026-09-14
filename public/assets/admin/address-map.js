(function () {
    'use strict';
    const form=document.getElementById('address-map-form');if(!form)return;
    const $=selector=>document.querySelector(selector), input=name=>form.elements[name];
    const status=$('[data-map-status]'), stop=$('[data-stop]'), submit=form.querySelector('[type=submit]');
    const search=$('#address-map-customer'), customerResults=$('[data-customer-results]');
    let rows=[],page=0,running=false,cancelled=false,searchTimer,searchAbort,searchVersion=0,savedMapId=0,savedCustomerId=0,savedContentCurrent=false,savedTitle='',savedListVersion=0,preparedSource=null,dirty=false;
    let map,layer;const markers=new Map();
    if(window.L){
        map=L.map($('[data-map-canvas]'),{preferCanvas:true}).setView([47.6,14.1],6);layer=L.layerGroup().addTo(map);
        L.tileLayer($('[data-map-canvas]').dataset.tileUrl,{maxZoom:18,attribution:'© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'}).addTo(map);
    }else{status.textContent='Die Kartenanzeige konnte nicht geladen werden. Bitte die Seite neu laden.';submit.disabled=true;}
    function source(){
        const customer=input('source').value==='customer';$('[data-customer-panel]').hidden=false;
        $('[data-list-panel]').hidden=customer;$('[data-list-country]').hidden=customer;
        search.required=customer;input('list').required=!customer;
        search.setCustomValidity(customer && !Number(input('customer_id').value)?'Bitte einen Kunden aus der Livesuche auswählen.':'');
    }
    input('source').addEventListener('change',()=>{source();tableChanged();});source();
    for(const field of [input('list'),input('country')])field.addEventListener('input',tableChanged);
    function tableChanged(){dirty=true;savedContentCurrent=false;actions();if(rows.length)status.textContent='Tabelle geändert. Bitte „Auf Karte anzeigen“ ausführen, bevor die Karte gespeichert oder exportiert wird.';}
    function closeSearch(){clearTimeout(searchTimer);searchVersion++;if(searchAbort)searchAbort.abort();customerResults.replaceChildren();customerResults.classList.remove('is-open');}
    search.addEventListener('input',()=>{
        input('customer_id').value='';if(input('source').value==='customer')tableChanged();refreshSaved();source();closeSearch();const version=searchVersion;
        searchTimer=setTimeout(async()=>{
            searchAbort=new AbortController();
            try{
                const response=await fetch('/admin/tools/address-map/customers?q='+encodeURIComponent(search.value.trim()),{signal:searchAbort.signal,headers:{Accept:'application/json'}});
                if(!response.ok)throw Error();const data=await response.json();if(version!==searchVersion)return;
                customerResults.replaceChildren();
                for(const item of data.items){const button=document.createElement('button');button.type='button';button.className='w-offer-live-result';
                    const main=document.createElement('span');main.className='w-offer-live-result__main';
                    const title=document.createElement('span');title.className='w-offer-live-result__title';title.textContent=item.name;
                    const meta=document.createElement('span');meta.className='w-offer-live-result__meta';meta.textContent=item.subline;
                    main.append(title,meta);button.append(main);button.addEventListener('click',()=>{if(savedCustomerId!==Number(item.id)){savedMapId=0;savedCustomerId=0;savedContentCurrent=false;mapUrl();}input('customer_id').value=item.id;search.value=item.name;closeSearch();source();refreshSaved();});customerResults.append(button);
                }
                if(!data.items.length)customerResults.textContent='Keine passenden Kunden gefunden.';
                customerResults.classList.add('is-open');
            }catch(error){if(error.name!=='AbortError'){customerResults.textContent='Die Kundensuche konnte nicht geladen werden.';customerResults.classList.add('is-open');}}
        },180);
    });
    search.addEventListener('keydown',event=>{if(event.key==='ArrowDown' && customerResults.querySelector('button')){event.preventDefault();customerResults.querySelector('button').focus();}if(event.key==='Escape')closeSearch();});
    customerResults.addEventListener('keydown',event=>{const target=event.key==='ArrowDown'?event.target.nextElementSibling:event.key==='ArrowUp'?event.target.previousElementSibling:null;if(target){event.preventDefault();target.focus();}if(event.key==='Escape'){closeSearch();search.focus();}});
    async function post(path,data,pdf=false){
        const body=new FormData();for(const [key,value]of Object.entries(data))body.append(key,value);
        for(const token of form.querySelectorAll('input[type=hidden]'))if(token.name!=='customer_id')body.append(token.name,token.value);
        const controller=new AbortController(),timeout=setTimeout(()=>controller.abort(),path==='pdf'?120000:45000);
        try{const response=await fetch('/admin/tools/address-map/'+path,{method:'POST',body,signal:controller.signal,headers:{Accept:'application/json'}});
            if(pdf && response.ok && (response.headers.get('content-type')||'').includes('application/pdf'))return await response.blob();
            const result=await response.json();if(!response.ok || result.error)throw Error(result.error||'Verarbeitung fehlgeschlagen.');return result;
        }finally{clearTimeout(timeout);}
    }
    const format=row=>[row.label,row.street,[row.zip,row.city].filter(Boolean).join(' ')].filter(Boolean).join(' · ');
    function visible(){const country=$('[data-country-filter]').value,filter=$('[data-result-filter]').value;return rows.filter(row=>(!country || country===row.country_code)&&(!filter || (filter==='located'?row.status==='located':row.status!=='located')));}
    function fit(){if(markers.size)map.fitBounds(L.latLngBounds(Array.from(markers.values()).map(marker=>marker.getLatLng())),{padding:[30,30],maxZoom:12});}
    function renderMap(){
        if(!map)return;layer.clearLayers();markers.clear();const groups=new Map();
        for(const row of visible())if(row.status==='located'){const key=row.lat+','+row.lng;if(!groups.has(key))groups.set(key,[]);groups.get(key).push(row);}
        for(const group of groups.values()){
            const popup=document.createElement('div');popup.className='address-map-popup';
            const title=document.createElement('strong');title.textContent=group.length+' Einträge · ungefähre Position';popup.append(title);
            for(const row of group){const item=document.createElement('p');item.textContent='#'+row.line+' · '+format(row)+' · '+row.country_code;popup.append(item);}
            const marker=L.circleMarker([group[0].lat,group[0].lng],{radius:Math.min(16,7+Math.log2(group.length)*2),color:'#111429',weight:2,fillColor:'#82bc21',fillOpacity:.85}).addTo(layer).bindPopup(popup);
            marker.bindTooltip(group.length+' Einträge');for(const row of group)markers.set(row.line,marker);
        }
    }
    function renderTable(){
        const filtered=visible(),pages=Math.max(1,Math.ceil(filtered.length/100));page=Math.min(page,pages-1);const table=$('[data-result-rows]');table.replaceChildren();
        for(const row of filtered.slice(page*100,page*100+100)){
            const tr=document.createElement('tr');for(const value of [row.line,format(row),row.country_code,row.message+(row.suggestions?.length?' Vorschläge: '+row.suggestions.join(', '):'')]){const td=document.createElement('td');td.textContent=value;tr.append(td);}
            const td=document.createElement('td');if(row.status==='located'){const button=document.createElement('button');button.type='button';button.className='wc-button wc-button--secondary';button.textContent='Zeigen';button.addEventListener('click',()=>{map.setView([row.lat,row.lng],12);markers.get(row.line)?.openPopup();$('[data-map-canvas]').scrollIntoView({block:'center',behavior:'smooth'});});td.append(button);}tr.append(td);table.append(tr);
        }
        $('[data-page]').textContent=filtered.length+' Einträge · Seite '+(page+1)+' / '+pages;
        $('[data-previous]').disabled=page===0;$('[data-next]').disabled=page>=pages-1;
    }
    function render(){renderMap();renderTable();actions();}
    function progress(prefix='') {const found=rows.filter(r=>r.status==='located').length,pending=rows.filter(r=>r.status==='pending').length;status.textContent=prefix+rows.length+' Einträge · '+found+' eingezeichnet · '+(rows.length-found-pending)+' zu prüfen'+(pending?' · '+pending+' ausständig':'');}
    $('[data-fit]').addEventListener('click',fit);$('[data-previous]').addEventListener('click',()=>{page--;renderTable();});$('[data-next]').addEventListener('click',()=>{page++;renderTable();});
    for(const filter of [$('[data-country-filter]'),$('[data-result-filter]')])filter.addEventListener('change',()=>{page=0;render();fit();});
    stop.addEventListener('click',()=>{cancelled=true;stop.disabled=true;status.textContent='Wird nach dem laufenden Land angehalten …';});
    form.addEventListener('submit',async event=>{
        event.preventDefault();if(running || !map)return;running=true;dirty=true;savedContentCurrent=false;actions();cancelled=false;submit.disabled=true;stop.hidden=false;stop.disabled=false;closeSearch();
        for(const field of form.querySelectorAll('input:not([type=hidden]),textarea,select'))field.disabled=true;
        status.textContent='Adressliste wird vorbereitet …';
        try{
            const result=await post('prepare',{source:input('source').value,customer_id:input('customer_id').value,list:input('list').value,country:input('country').value});rows=result.rows;preparedSource=result.source;dirty=false;page=0;$('[data-map-saved-info]').textContent='';
            const countries=Array.from(new Set(rows.map(row=>row.country_code))).sort(),select=$('[data-country-filter]');select.replaceChildren(new Option('Alle Länder',''));for(const country of countries)select.add(new Option(country||'Land fehlt',country));
            $('[data-result-filter]').value='';render();progress();
            for(const country of countries){
                if(cancelled)break;const group=rows.filter(row=>row.status==='pending'&&row.country_code===country);if(!group.length)continue;
                progress('Verorte '+country+' … ');
                try{const result=await post('locate',{country,rows:JSON.stringify(group)});const updated=new Map(result.rows.map(row=>[row.line,row]));rows=rows.map(row=>updated.get(row.line)||row);}
                catch(error){rows=rows.map(row=>row.status==='pending'&&row.country_code===country?{...row,status:'unavailable',message:error.name==='AbortError'?'Zeitüberschreitung. Bitte erneut versuchen.':error.message}:row);}
                render();fit();progress();
            }
            if(cancelled)rows=rows.map(row=>row.status==='pending'?{...row,status:'stopped',message:'Verarbeitung angehalten.'}:row);
            render();fit();progress(cancelled?'Angehalten. ':'Fertig. ');
        }catch(error){status.textContent=error.name==='AbortError'?'Zeitüberschreitung. Bitte erneut versuchen.':error.message;}
        finally{running=false;submit.disabled=false;stop.hidden=true;for(const field of form.querySelectorAll('input,textarea,select'))field.disabled=false;source();actions();}
    });
    function actions(){
        for(const field of form.querySelectorAll('input:not([type=hidden]),textarea,select'))field.disabled=running;
        if(running)closeSearch();
        const ready=!running && !dirty && rows.some(row=>row.status==='located');
        $('[data-pdf]').disabled=!ready;
        if($('[data-save-map]'))$('[data-save-map]').disabled=!ready;
        $('[data-load-map]').disabled=running || !$('[data-saved-maps]').value;
        $('[data-saved-maps]').disabled=running;
        $('[data-new-map]').disabled=running;
        $('[data-map-title]').disabled=running;
    }
    async function refreshSaved(){
        const version=++savedListVersion,customerId=Number(input('customer_id').value),select=$('[data-saved-maps]');
        select.replaceChildren(new Option(customerId?'Karten werden geladen …':'Bitte zuerst einen Kunden auswählen',''));actions();
        if(!customerId)return;
        try{
            const response=await fetch('/admin/tools/address-map/saved?customer_id='+customerId,{headers:{Accept:'application/json'}}),result=await response.json();
            if(version!==savedListVersion)return;if(!response.ok || result.error)throw Error(result.error||'Karten konnten nicht geladen werden.');
            select.replaceChildren(new Option(result.items.length?'Gespeicherte Karte auswählen':'Noch keine Kundenkarte gespeichert',''));
            for(const item of result.items)select.add(new Option(item.title+' · '+item.created_at,item.id));
            if(savedMapId)select.value=String(savedMapId);actions();
        }catch(error){if(version===savedListVersion){select.replaceChildren(new Option('Karten konnten nicht geladen werden',''));$('[data-map-saved-info]').textContent=error.message;}}
    }
    function mapUrl(){
        const url=new URL(location.href);
        if(savedMapId)url.searchParams.set('map_id',savedMapId);else url.searchParams.delete('map_id');
        history.replaceState(null,'',url);
    }
    $('[data-new-map]').addEventListener('click',()=>{
        if(running)return;
        savedMapId=0;savedCustomerId=0;savedContentCurrent=false;savedTitle='';mapUrl();rows=[];preparedSource=null;dirty=false;page=0;
        input('source').value='list';input('list').value='';$('[data-map-title]').value='Adresskarte';
        $('[data-map-saved-info]').textContent='';$('[data-saved-maps]').value='';source();render();status.textContent='Neue Karte: Standortliste eingeben und auf der Karte anzeigen.';
    });
    function savedNotice(message,customerId){
        const info=$('[data-map-saved-info]'),link=document.createElement('a');
        link.href='/admin/customers/show?id='+Number(customerId)+'#customer-tab-documents';
        link.target='_blank';link.rel='noopener';link.textContent='Beim Kunden unter Dokumente ansehen';
        info.replaceChildren(document.createTextNode(message+' '),link);
    }
    async function loadMap(id){
        if(running || !id)return;running=true;submit.disabled=true;actions();status.textContent='Gespeicherte Karte wird geladen …';
        try{
            const response=await fetch('/admin/tools/address-map/saved?id='+encodeURIComponent(id),{headers:{Accept:'application/json'}}),result=await response.json();
            if(!response.ok || result.error)throw Error(result.error||'Karte konnte nicht geladen werden.');
            const saved=result.map;rows=saved.rows;savedMapId=Number(saved.id);savedCustomerId=Number(saved.customer_id);savedContentCurrent=true;mapUrl();savedTitle=saved.title;page=0;
            input('customer_id').value=saved.customer_id;search.value=saved.customer_name;preparedSource=saved.source;dirty=false;input('source').value='list';input('list').value=saved.source.text;input('country').value=saved.source.default_country;source();$('[data-map-title]').value=saved.title;
            const select=$('[data-country-filter]');select.replaceChildren(new Option('Alle Länder',''));for(const country of Array.from(new Set(rows.map(r=>r.country_code))).sort())select.add(new Option(country,country));
            $('[data-result-filter]').value='';render();fit();progress('Gespeicherte Karte. ');
            savedNotice('Gespeichert bei '+saved.customer_name+' · '+saved.created_at+'. Beim Speichern wird diese Karte aktualisiert.',saved.customer_id);
            await refreshSaved();
        }catch(error){status.textContent=error.message;}
        finally{running=false;submit.disabled=false;actions();}
    }
    $('[data-saved-maps]').addEventListener('change',actions);
    $('[data-load-map]').addEventListener('click',()=>loadMap($('[data-saved-maps]').value));
    $('[data-save-map]')?.addEventListener('click',async()=>{
        if(running || dirty)return;
        if(!Number(input('customer_id').value)){status.textContent='Bitte den Kunden zum Speichern aus der Livesuche auswählen.';search.focus();return;}
        const title=$('[data-map-title]').value.trim();if(!title){status.textContent='Bitte einen Namen für die Karte eingeben.';$('[data-map-title]').focus();return;}
        running=true;submit.disabled=true;actions();status.textContent='Kartenbild wird erstellt und beim Kunden gespeichert …';
        try{
            const result=await post('save',{map_id:savedMapId,customer_id:input('customer_id').value,title,rows:JSON.stringify(rows),source_json:JSON.stringify(preparedSource)});savedMapId=Number(result.id);savedCustomerId=Number(input('customer_id').value);savedContentCurrent=true;mapUrl();savedTitle=title;
            savedNotice('Karte gespeichert. In Angeboten und Leads unter „Dokumente“ auswählbar.',input('customer_id').value);progress('Gespeichert. ');await refreshSaved();
        }catch(error){status.textContent=error.name==='AbortError'?'Zeitüberschreitung. Vor erneutem Speichern die gespeicherten Karten neu laden.':error.message;}
        finally{running=false;submit.disabled=false;actions();}
    });
    $('[data-pdf]').addEventListener('click',async()=>{
        if(running || dirty)return;running=true;submit.disabled=true;actions();status.textContent='PDF mit Briefpapier wird erstellt …';
        try{
            const title=$('[data-map-title]').value.trim()||'Adresskarte';
            const blob=await post('pdf',{map_id:savedContentCurrent && savedTitle===title && savedCustomerId===Number(input('customer_id').value)?savedMapId:0,customer_id:input('customer_id').value,title,rows:JSON.stringify(rows)},true);
            const url=URL.createObjectURL(blob),link=document.createElement('a');link.href=url;link.download='adresskarte.pdf';document.body.append(link);link.click();link.remove();setTimeout(()=>URL.revokeObjectURL(url),30000);progress('PDF erstellt. ');
        }catch(error){status.textContent=error.name==='AbortError'?'Zeitüberschreitung beim PDF-Export. Bitte erneut versuchen.':error.message;}
        finally{running=false;submit.disabled=false;actions();}
    });
    renderTable();actions();
    const initialId=new URLSearchParams(location.search).get('map_id');
    if(initialId)loadMap(initialId);else refreshSaved();
}());
