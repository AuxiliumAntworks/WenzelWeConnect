'use strict';
/* Intermodal-Relation, Nutzerauftrag 05.11.2026: „Relation duplizieren“ neben „Relation entfernen“ (Entfernen mit
   destruktiver Semantik). Kopie direkt darunter mit allen aktuellen Eingaben: Terminals, Lademittel, Preise,
   Fixplätze, ADR, Leistungen, Vor-/Nachlauf mit Länderauswahl, Ladungssicherung/Besonderheiten (Editor.js).
   Kopie ist eigenständig bedienbar, IDs eindeutig, Speichern im Rundlauf. Synthetische Fixture, echte Assets. */
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
const fixture=path.join(__dirname,'support/intermodal_relation_page.php');
const out=process.env.INTERMODAL_EVIDENCE||path.join(require('node:os').tmpdir(),'weconnect-intermodal-duplicate');
fs.mkdirSync(out,{recursive:true});
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});try{
 const page=await browser.newPage({viewport:{width:1440,height:1100}}),errors=[];page.on('pageerror',e=>errors.push(e.message));
 let result=null;
 await page.route('**/*',route=>{const r=route.request(),u=new URL(r.url());
  if(u.pathname==='/save'){result=JSON.parse(execFileSync('php',[fixture,'save'],{input:r.postData()}));return route.fulfill({contentType:'text/html',body:'Gespeichert'});}
  if(u.pathname==='/fixture')return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[fixture,'form','legacy'])});
  const file=path.join(__dirname,'../public',u.pathname);
  return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
 });
 await page.goto('http://intermodal.test/fixture');
 const rel=()=>page.locator('[data-intermodal-relation]');
 const first=rel().first();
 await first.locator('.w-editorjs-holder [contenteditable="true"]').first().waitFor({state:'attached'});
 await first.evaluate(el=>{el.open=true;});

 // Buttons nach Vorgabe: Duplizieren sekundär vor Entfernen (destruktiv, rot).
 const actions=first.locator('.wc-accordion__body > .wc-actions:last-child button');
 assert.deepEqual(await actions.evaluateAll(b=>b.map(x=>x.textContent.trim())),['Relation duplizieren','Relation entfernen']);
 assert.equal(await actions.nth(0).evaluate(b=>b.classList.contains('uk-button-default')&&b.classList.contains('uk-button-small')),true,'Duplizieren als Sekundäraktion');
 assert.equal(await actions.nth(1).evaluate(b=>b.classList.contains('uk-button-danger')&&b.classList.contains('uk-button-small')),true,'Entfernen mit negativer Semantik');

 // Relation 1 befüllen.
 await first.locator('.w-intermodal-relation__equipment [name$="[load_equipment_code]"]').selectOption('IM_SATTEL');
 await first.locator('[name$="[transit_time]"]:not([name*="[prices]"])').fill('48 Stunden');
 await first.locator('[data-intermodal-add-price]').click();
 const rows=first.locator('[data-intermodal-price-row]');
 await rows.last().locator('[name$="[fixed_slot]"]').selectOption('1');
 await rows.last().locator('[name$="[load_state]"]').selectOption('loaded');
 await rows.last().locator('[name$="[weight]"]').fill('bis 26 t');
 await rows.last().locator('[name$="[price]"]').fill('1.000,00');
 const priceCount=await rows.count();
 await first.locator('[name$="[fixed_slots][mon][export]"]').fill('2');
 await first.locator('[data-intermodal-adr-toggle]').check();
 await first.locator('[name$="[adr_text]"]').fill('UN 1203');
 await first.locator('[data-intermodal-add-service]').click();
 await first.locator('[data-intermodal-service-row] [data-intermodal-service-text]').last().fill('Eigene Leistung A');
 await first.locator('.w-editorjs-holder').nth(0).locator('[contenteditable="true"]').first().click();await page.keyboard.type('Gurte je Lademittel');
 await first.locator('.w-editorjs-holder').nth(1).locator('[contenteditable="true"]').first().click();await page.keyboard.type('Nur werktags');

 // Duplizieren.
 await first.locator('[data-intermodal-duplicate-relation]').click();
 await rel().nth(1).locator('.w-editorjs-holder [contenteditable="true"]').first().waitFor();
 const copy=rel().nth(1);
 assert.equal(await rel().count(),2);
 assert.equal(await copy.evaluate(el=>el.open),true,'Kopie aufgeklappt');
 assert.equal(await copy.locator('[data-intermodal-relation-title]').textContent(),'Relation 2');
 assert.equal(await copy.locator('.w-intermodal-relation__equipment [name$="[load_equipment_code]"]').inputValue(),'IM_SATTEL');
 assert.equal(await copy.locator('[name$="[from_terminal_id]"]').inputValue(),await first.locator('[name$="[from_terminal_id]"]').inputValue());
 assert.equal(await copy.locator('[name$="[transit_time]"]:not([name*="[prices]"])').inputValue(),'48 Stunden');
 assert.equal(await copy.locator('[data-intermodal-price-row]').count(),priceCount);
 assert.equal(await copy.locator('[data-intermodal-price-row] [name$="[price]"]').last().inputValue(),'1.000,00');
 assert.equal(await copy.locator('[data-intermodal-price-row] [name$="[fixed_slot]"]').last().inputValue(),'1');
 assert.equal(await copy.locator('[data-intermodal-price-row] [name$="[weight]"]').last().inputValue(),'bis 26 t','Gewicht wird mitkopiert');
 assert.equal(await copy.locator('[name$="[fixed_slots][mon][export]"]').inputValue(),'2');
 assert.equal(await copy.locator('[data-intermodal-adr-toggle]').isChecked(),true);
 assert.equal(await copy.locator('[name$="[adr_text]"]').inputValue(),'UN 1203');
 assert.equal(await copy.locator('[data-intermodal-service-text]').last().inputValue(),'Eigene Leistung A');
 assert.match(await copy.locator('.w-editorjs-holder').nth(0).innerText(),/Gurte je Lademittel/);
 assert.match(await copy.locator('.w-editorjs-holder').nth(1).innerText(),/Nur werktags/);
 assert.equal(await copy.locator('.w-editorjs-holder').count(),2,'Je Feld genau ein Editor');
 assert.equal(await copy.locator('.w-editor-variable-toolbar').nth(0).locator('button:not([data-editor-source-toggle])').count(),2,'Variablen + Bausteinstandard laden in der Kopie');
 assert.equal(await copy.locator('.w-editor-variable-toolbar').nth(0).locator('[data-editor-source-toggle]').count(),1,'Quelltext-Umschalter genau einmal in der Kopie');
 assert.equal(await copy.locator('[data-intermodal-relation-summary]').textContent(),await first.locator('[data-intermodal-relation-summary]').textContent());
 // Vor-/Nachlauf und Länderauswahl.
 assert.equal(await copy.locator('[name*="[sender_stops]"][name$="[name]"]').first().inputValue(),'Werk Linz');
 const countryWrappers=await copy.locator('.w-country-combobox').count(),countrySelects=await copy.locator('select[name$="[country]"], select[name$="[recipient_country]"]').count();
 assert.ok(countrySelects>0&&countryWrappers===countrySelects,'Länderauswahl in der Kopie genau einmal aufgebaut');
 // Namen und IDs.
 assert.equal(await copy.evaluate(el=>[...el.querySelectorAll('[name]')].every(n=>n.name.startsWith('spot_request_ftl_relations[1]'))),true,'Feldnamen auf Relation 2');
 assert.equal(await page.evaluate(()=>{const ids=[...document.querySelectorAll('[id]')].map(e=>e.id);return ids.length===new Set(ids).size;}),true,'IDs eindeutig');
 assert.equal(await copy.locator('label[for]').evaluateAll(ls=>ls.every(l=>document.getElementById(l.htmlFor)&&l.closest('[data-intermodal-relation]').contains(document.getElementById(l.htmlFor)))),true,'Labels verweisen auf Felder der Kopie');

 // Kopie unabhängig ändern: Original bleibt.
 await copy.locator('[name$="[transit_time]"]:not([name*="[prices]"])').fill('72 Stunden');
 await copy.locator('[data-intermodal-add-price]').click();
 const copyRow=copy.locator('[data-intermodal-price-row]').last();
 await copyRow.locator('[name$="[fixed_slot]"]').selectOption('1');await copyRow.locator('[name$="[load_state]"]').selectOption('empty');await copyRow.locator('[name$="[price]"]').fill('900');
 await copy.locator('[data-intermodal-adr-toggle]').uncheck();
 await copy.locator('.w-editorjs-holder').nth(0).locator('[contenteditable="true"]').first().click();await page.keyboard.press('End');await page.keyboard.type(' Kopie');
 assert.equal(await first.locator('[name$="[transit_time]"]:not([name*="[prices]"])').inputValue(),'48 Stunden');
 assert.equal(await first.locator('[data-intermodal-price-row]').count(),priceCount);
 assert.equal(await first.locator('[data-intermodal-adr-toggle]').isChecked(),true);
 assert.doesNotMatch(await first.locator('.w-editorjs-holder').nth(0).innerText(),/Kopie/);
 await copy.locator('.wc-accordion__body > .wc-actions:last-child').scrollIntoViewIfNeeded();
 await page.waitForTimeout(500);await page.screenshot({path:path.join(out,'relation-duplizieren-1440.png'),fullPage:false});

 // Speichern im Rundlauf.
 await page.getByRole('button',{name:'Baustein speichern'}).click();await page.waitForURL('**/save');
 assert.ok(result&&!result.error,result&&result.error);
 const [a,b]=result.data.ftl_relations;
 assert.equal(result.data.ftl_relations.length,2);
 assert.equal(a.transit_time,'48 Stunden');assert.equal(b.transit_time,'72 Stunden');
 assert.equal(a.prices.length,priceCount);assert.deepEqual(a.prices[priceCount-1],{weight:'bis 26 t',fixed_slot:'1',load_state:'loaded',pallet_exchange:'na',price:'1.000,00',recipient_name:'',recipient_zip:'',recipient_city:'',recipient_country:'',transit_time:'',load_equipment_code:'',load_equipment_label:'',load_quantity:'',pallets_per_shipment:'',packages_per_shipment:'',planned_shipments:''});
 assert.equal(b.prices.length,priceCount+1);assert.deepEqual(b.prices.slice(0,priceCount),a.prices);
 assert.equal(a.adr,'1');assert.equal(b.adr,'0');
 assert.equal(a.fixed_slots.mon.export,'2');assert.equal(b.fixed_slots.mon.export,'2');
 assert.equal(a.sender_stops[0].name,'Werk Linz');assert.equal(b.sender_stops[0].name,'Werk Linz');
 assert.equal(b.from_terminal_id,a.from_terminal_id);assert.equal(b.load_equipment_code,'IM_SATTEL');
 assert.deepEqual(b.included_services.map(s=>s.text),a.included_services.map(s=>s.text));
 assert.match(a.load_securing,/Gurte je Lademittel/);assert.doesNotMatch(a.load_securing,/Kopie/);
 assert.match(b.load_securing,/Gurte je Lademittel Kopie/);assert.match(b.special_notes,/Nur werktags/);
 assert.deepEqual(errors,[]);

 // Mobil: beide Buttons sichtbar, kein Überlauf.
 const m=await browser.newPage({viewport:{width:390,height:844}});
 await m.route('**/*',route=>{const u=new URL(route.request().url());if(u.pathname==='/fixture')return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[fixture,'form','legacy'])});const file=path.join(__dirname,'../public',u.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();});
 await m.goto('http://intermodal.test/fixture');
 const mrel=m.locator('[data-intermodal-relation]').first();await mrel.locator('.w-editorjs-holder').first().waitFor({state:'attached'});await mrel.evaluate(el=>{el.open=true;});
 await mrel.locator('[data-intermodal-duplicate-relation]').click();
 await m.locator('[data-intermodal-relation]').nth(1).locator('.w-editorjs-holder').first().waitFor();
 const mact=m.locator('[data-intermodal-relation]').nth(1).locator('.wc-accordion__body > .wc-actions:last-child');
 await mact.scrollIntoViewIfNeeded();
 for(const b of await mact.locator('button').all()){const box=await b.boundingBox();assert.ok(box.x>=0&&box.x+box.width<=390,'Button innerhalb der Breite');}
 assert.equal(await m.evaluate(()=>document.documentElement.scrollWidth<=390),true,'Kein Überlauf mobil');
 await m.waitForTimeout(500);await m.screenshot({path:path.join(out,'relation-duplizieren-390.png'),fullPage:false});
 console.log('intermodal relation duplicate browser tests passed ('+out+')');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1);});
