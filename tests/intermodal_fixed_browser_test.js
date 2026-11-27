'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});try{
 const page=await browser.newPage({viewport:{width:1440,height:1100}}),errors=[];page.on('pageerror',e=>errors.push(e.message));let result;
 const fixture=path.join(__dirname,'support/intermodal_fixed_page.php');
 await page.route('**/*',route=>{const r=route.request(),u=new URL(r.url());
 if(u.pathname==='/save'){result=JSON.parse(execFileSync('php',[fixture,'save'],{input:r.postData()}));return route.fulfill({contentType:'text/html',body:'Gespeichert'});}
 if(u.pathname==='/fixture')return route.fulfill({contentType:'text/html',body:execFileSync('php',[fixture,u.searchParams.get('mode')||'offer'])});
 if(u.pathname==='/system/intermodal/road-route')return route.fulfill({json:{ok:true,coords:[[+u.searchParams.get('from_lat'),+u.searchParams.get('from_lng')],[+u.searchParams.get('to_lat'),+u.searchParams.get('to_lng')]]}});
 if(u.pathname==='/system/intermodal/place-search')return route.fulfill({json:{ok:true,results:[{name:'Übergabe <Test>',label:'Straße 9, Deutschland',street:'Straße 9',zip:'12345',city:'Berlin',country:'DE'}]}});
 if(u.pathname==='/system/settings/intermodal/proposal'){const src=u.searchParams.get('source')||'network';const mid=src==='router'?[48.05,14.06]:[48.05,14.05];const ends=src==='router'?[[48.0005,14],mid,[48.1007,14.1]]:[[48,14],mid,[48.1,14.1]];const dense=[];for(let s=0;s<ends.length-1;s++){for(let k=0;k<40;k++){const t=k/40;dense.push([ends[s][0]+(ends[s+1][0]-ends[s][0])*t,ends[s][1]+(ends[s+1][1]-ends[s][1])*t]);}}dense.push(ends[ends.length-1]);const metrics=src==='router'?{from_m:12,to_m:5}:{from_m:62,to_m:81};return route.fulfill({json:{source:src,coords:dense,label:src==='auto'?'Vorlage <Test>':undefined,metrics,terminal_positions:{from:{terminal:[48.0006,14],rail:ends[0],distance_m:metrics.from_m,approximated:metrics.from_m>20},to:{terminal:[48.10074,14.1],rail:ends[2],distance_m:metrics.to_m,approximated:metrics.to_m>20}}}});}
 if(u.pathname==='/system/settings/intermodal/template')return route.fulfill({json:{coords:[[48,14],[48.001,14.001],[48.002,14.002]]}});
 if(u.hostname==='tile.openstreetmap.org'||u.hostname==='tiles.openrailwaymap.org')return route.fulfill({contentType:'image/png',body:Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=','base64')});
 const file=path.join(__dirname,'../public',u.pathname);
 if(fs.existsSync(file)&&fs.statSync(file).isFile()){
  if(u.pathname==='/vendor/leaflet/leaflet.js')return route.fulfill({contentType:'application/javascript',body:fs.readFileSync(file,'utf8')+'\nwindow.drawnLines=[];window.drawnMarkers=[];const originalPolyline=L.polyline;L.polyline=function(c,o){window.drawnLines.push({coords:c,options:o});return originalPolyline(c,o);};for(const kind of ["marker","circleMarker"]){const original=L[kind];L[kind]=function(c,o){window.drawnMarkers.push({kind,coords:c,options:o});return original(c,o);};}'});
  return route.fulfill({path:file});}
 return route.abort();
 });
 await page.goto('http://intermodal.test/fixture');
 const relations=page.locator('.js-spot-ftl-relations');
 await relations.locator('.js-spot-ftl-relation').first().waitFor({state:'visible'});
 assert.equal(await page.locator('.leaflet-container,[data-intermodal-connection]').count(),0,'No map or connection selection in quick entry');
 const first=relations.locator('.js-spot-ftl-relation').first();
 // Gespeicherte Relationen starten als eingeklapptes wc-accordion (Nutzerentscheidung 05.11.2026).
 assert.equal(await first.evaluate(el=>el.open),false,'Gespeicherte Relation eingeklappt');
 await first.locator('summary').click();
 // Seit 05.11.2026 eigenes Intermodal-Relationsformular (Nutzerfreigabe) statt des geteilten Komplettladung-Markups.
 assert.equal(await first.locator('[name$="[trailer]"]').getAttribute('type'),'hidden','Bisheriger Trailer-Text bleibt nur als gespeicherter Wert erhalten');
 assert.match(await first.textContent(),/Bisher gespeichert: Standard-Planentrailer/,'Bestandswert sichtbar');
 for(const field of ['load_equipment_code','transit_time','vice_versa','adr_text','load_securing','special_notes'])assert.ok(await first.locator('[name$="['+field+']"]').count()>=1,'Neues Feld vorhanden: '+field);
 await first.locator('[name$="[quantity]"]').fill('2');
 await first.locator('[data-intermodal-add-price]').click();
 await first.locator('[data-intermodal-price-row] [name$="[price]"]').fill('1.250,50');
 await first.locator('[name$="[from_terminal_id]"]').selectOption('3');
 await first.locator('[name$="[to_terminal_id]"]').selectOption('1');
 const sender=first.locator('[data-stop-side=sender]').first();
 await sender.locator('.js-spot-stop-add').click();
 await sender.locator('.js-spot-stop').last().locator('[name$="[name]"]').fill('Weitere Abholstelle');
 await sender.locator('.js-spot-stop').last().locator('[name$="[city]"]').fill('Wels');
 await page.locator('.js-spot-ftl-add-relation').click();
 const second=relations.locator('.js-spot-ftl-relation').nth(1);
 assert.equal(await second.locator('[data-intermodal-terminal-fields] select').count(),2,'New FTL relations include both terminal fields');
 await second.locator('[name$="[from_terminal_id]"]').selectOption('2');
 await second.locator('[name$="[to_terminal_id]"]').selectOption('3');
 await second.locator('.w-intermodal-relation__equipment [name$="[load_equipment_code]"]').selectOption('IM_SATTEL');
 await second.locator('[data-intermodal-add-price]').click();
 await second.locator('[data-intermodal-price-row] [name$="[price]"]').fill('500');
 await page.screenshot({path:'/tmp/weconnect-intermodal-form-desktop.png',fullPage:true,animations:'disabled'});
 await page.setViewportSize({width:390,height:900});
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'FTL terminal extension fits mobile');
 await page.screenshot({path:'/tmp/weconnect-intermodal-form-mobile.png',fullPage:true,animations:'disabled'});
 await page.getByRole('button',{name:'Baustein speichern'}).click();await page.waitForURL('**/save');
 assert.equal(result.data.ftl_relations.length,2);
 assert.equal(result.data.ftl_relations[0].trailer,'Standard-Planentrailer','Bestandstrailer bleibt erhalten, bis ein Lademittel gewählt wird');
 assert.equal(result.data.ftl_relations[0].sender_stops.length,2);
 assert.equal(result.data.ftl_relations[0].from_terminal.name,'Terminal Nord');
 assert.deepEqual(result.data.ftl_relations[0].prices,[{weight:'',fixed_slot:'0',load_state:'na',pallet_exchange:'na',price:'1.250,50',recipient_name:'',recipient_zip:'',recipient_city:'',recipient_country:'',transit_time:'',load_equipment_code:'',load_equipment_label:'',load_quantity:'',pallets_per_shipment:'',packages_per_shipment:'',planned_shipments:''}]);
 assert.equal(result.data.ftl_relations[1].load_equipment_label,'Sattelauflieger kranbar');
 assert.ok(result.pdf.includes('€ 1.250,50')&&result.pdf.includes('€ 500,00')&&!result.pdf.includes('3.001,00'),'Einzelpreise je Preisvariante, kein Gesamtpreis');
 assert.ok(!result.pdf.includes('Bahnverbindung:')&&!result.pdf.includes('Kartendaten')&&!result.pdf.includes('intermodal-transport-diagram'),'Quick PDF ohne Bahnsnapshot, Karte und Transportdiagramm');
 // Seit 05.11.2026: Einstellungen → Intermodal ohne Streckenabschnitte, Bahnverbindungen, Streckensuche und Kartendienste.
 await page.setViewportSize({width:1440,height:1100});await page.goto('http://intermodal.test/fixture?mode=settings');
 assert.equal(await page.locator('#segments,#connections,#services,[data-rail-preview],[data-rail-proposal],[data-generate-connections],.leaflet-container').count(),0,'Strecken- und Kartenverwaltung entfernt');
 assert.equal(await page.locator('#company-lock').count(),1,'Firmensperre bleibt');
 assert.equal(await page.locator('#included-services [data-included-row]').count(),2,'Katalog Enthaltene Leistungen vorhanden');
 assert.equal(await page.getByRole('link',{name:'Terminals verwalten'}).count(),1);
 assert.equal(await page.getByRole('link',{name:/PDF-Symbole|Bahnnetz/}).count(),0,'Keine Verweise auf entfernte Funktionen');
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 assert.deepEqual(errors,[]);console.log('intermodal fixed browser tests passed');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});
