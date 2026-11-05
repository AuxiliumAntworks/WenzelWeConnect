'use strict';
/* Intermodal-Relation (Nutzerauftrag 05.11.2026): Bedienung im Browser mit echten Assets.
   Variante, Preiszeilen, Fixplätze, ADR, enthaltene Leistungen, Editor.js samt Variablenauswahl
   in neuen Relationen, Pflicht-Lademittel, Desktop/Mobil ohne Überlauf, Speichern im Rundlauf.
   Aufruf: NODE_PATH=<Playwright>/node_modules node tests/intermodal_relation_extension_browser_test.js */
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
const fixture=path.join(__dirname,'support/intermodal_relation_page.php');
const out=process.env.INTERMODAL_EVIDENCE||path.join(require('node:os').tmpdir(),'weconnect-intermodal-relation');
fs.mkdirSync(out,{recursive:true});
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});try{
 const page=await browser.newPage({viewport:{width:1440,height:1100}}),errors=[];page.on('pageerror',e=>errors.push(e.message));
 let result=null;
 await page.route('**/*',route=>{const r=route.request(),u=new URL(r.url());
  if(u.pathname==='/save'){result=JSON.parse(execFileSync('php',[fixture,'save'],{input:r.postData()}));return route.fulfill({contentType:'text/html',body:'Gespeichert'});}
  if(u.pathname==='/fixture')return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[fixture,'form',u.searchParams.get('variant')||''])});
  const file=path.join(__dirname,'../public',u.pathname);
  return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
 });
 await page.goto('http://intermodal.test/fixture');
 const rel=()=>page.locator('[data-intermodal-relation]');
 const first=rel().first();
 await first.locator('.w-editorjs-holder').nth(1).waitFor();
 assert.equal(await first.locator('.w-editorjs-holder').count(),2,'Ladungssicherung und Besonderheiten mit Editor');
 await page.waitForFunction(()=>document.querySelectorAll('[data-intermodal-relation] .w-editor-variable-button').length>=2);
 assert.equal(await first.locator('[data-intermodal-relation-title]').textContent(),'Relation 1');
 assert.equal(await first.locator('[data-intermodal-direct-only]').isVisible(),true,'Direkt zeigt Vor- und Nachlauf');
 assert.equal(await first.locator('[data-intermodal-fixed-slots]').isHidden(),true,'Fixplätze erst bei Fixplatz-Preis');
 assert.equal(await first.locator('[data-intermodal-adr-fields]').isHidden(),true,'ADR-Felder erst bei ADR');
 assert.deepEqual(await first.locator('[data-intermodal-service-text]').evaluateAll(e=>e.map(x=>x.value)),['Kranhub','Schienenfracht'],'Standardvorbelegung');
 assert.equal(await page.evaluate(()=>document.getElementById('block-edit-form').checkValidity()),false,'Lademittel ist Pflicht');

 await first.locator('[name$="[load_equipment_code]"]').selectOption('IM_SATTEL');
 await first.locator('[name$="[from_terminal_id]"]').selectOption('1');
 await first.locator('[name$="[to_terminal_id]"]').selectOption('2');
 await first.locator('[name$="[transit_time]"]').fill('48 Stunden');
 await first.locator('[name$="[description]"]').fill('Stahlcoils');
 await first.locator('[data-intermodal-add-price]').click();
 let rows=first.locator('[data-intermodal-price-row]');
 await rows.nth(0).locator('[name$="[load_state]"]').selectOption('loaded');
 await rows.nth(0).locator('[name$="[price]"]').fill('1.000,00');
 await first.locator('[data-intermodal-add-price]').click();
 await rows.nth(1).locator('[name$="[fixed_slot]"]').selectOption('1');
 await rows.nth(1).locator('[name$="[load_state]"]').selectOption('empty');
 await rows.nth(1).locator('[name$="[price]"]').fill('800');
 assert.equal(await first.locator('[data-intermodal-fixed-slots]').isVisible(),true,'Fixplatztabelle bei Fixplatz-Preis');
 assert.match(await first.locator('[data-intermodal-direction=export]').textContent(),/^Terminal Wels → Terminal Duisburg/);
 await first.locator('[name$="[fixed_slots][mon][export]"]').fill('2');
 await first.locator('[name$="[fixed_slots][fri][import]"]').fill('1');
 await first.locator('[data-intermodal-adr-toggle]').check();
 assert.equal(await first.locator('[data-intermodal-adr-fields]').isVisible(),true);
 await first.locator('[name$="[adr_text]"]').fill('UN 1203');
 await first.locator('[name$="[adr_surcharge]"]').fill('12,5');
 await first.locator('[name$="[adr_display]"]').selectOption('total');
 await first.locator('[data-intermodal-catalog]').selectOption({label:'1 Zwischenlagerung im Terminal (max. 48 Stunden)'});
 await first.locator('[data-intermodal-add-catalog-service]').click();
 await first.locator('[data-intermodal-service-row]').nth(1).locator('[data-intermodal-remove-row]').click();
 await first.locator('[data-intermodal-add-service]').click();
 await first.locator('[data-intermodal-service-row]').last().locator('[data-intermodal-service-text]').fill('Gestellung Leerequipment');
 await first.locator('.w-editorjs-holder').first().locator('[contenteditable=true]').first().click();
 await page.keyboard.type('Sicherung mit Kantenschutz');

 // Neue Relation: eindeutige IDs, Editor.js samt Variablenauswahl, Vorbelegung, Nummerierung.
 await page.locator('.js-spot-ftl-add-relation').click();
 const second=rel().nth(1);
 await second.locator('.w-editorjs-holder').nth(1).waitFor();
 await page.waitForFunction(()=>document.querySelectorAll('[data-intermodal-relation]')[1].querySelectorAll('.w-editor-variable-button').length>=2);
 assert.equal(await second.locator('[data-intermodal-relation-title]').textContent(),'Relation 2');
 assert.equal(await page.locator('[id*="__UID__"],[name*="__FTL_INDEX__"]:not(template *)').count(),0,'Platzhalter ersetzt');
 const ids=await page.evaluate(()=>[...document.querySelectorAll('[id]')].map(e=>e.id));assert.equal(new Set(ids).size,ids.length,'IDs eindeutig');
 assert.equal(await second.locator('[data-intermodal-service-row]').count(),2,'Vorbelegung auch in neuer Relation');
 await second.locator('[name$="[load_equipment_code]"]').selectOption('IM_C45');
 await second.locator('[name$="[from_terminal_id]"]').selectOption('2');
 await second.locator('[name$="[to_terminal_id]"]').selectOption('1');
 await second.locator('[data-intermodal-add-price]').click();
 await second.locator('[data-intermodal-price-row] [name$="[price]"]').fill('500');
 await second.locator('[name="spot_request_ftl_relations[1][vice_versa]"][type=checkbox]').check();
 await second.locator('.w-editorjs-holder').nth(1).locator('[contenteditable=true]').first().click();
 await page.keyboard.type('Besonderheit Relation 2');

 // Variante Neutral blendet Vor-/Nachlauf aus und sperrt die Felder; Direkt stellt sie wieder her.
 await page.locator('[data-intermodal-variant-choice][value=neutral]').check();
 assert.equal(await first.locator('[data-intermodal-direct-only]').isHidden(),true);
 assert.equal(await second.locator('[data-intermodal-direct-only] input').first().isDisabled(),true);
 await page.locator('[data-intermodal-variant-choice][value=direct]').check();
 assert.equal(await second.locator('[data-intermodal-direct-only] input').first().isDisabled(),false);
 const sender=first.locator('[data-stop-side=sender]').first();
 await sender.locator('.js-spot-stop').first().locator('[name$="[name]"]').fill('Werk Linz');
 await sender.locator('.js-spot-stop').first().locator('[name$="[city]"]').fill('Linz');

 // Feldpaare fluchten (Lademittel/Anzahl, Beladung/Beschreibung, Beschreibung/Regellaufzeit).
 const top=async field=>Math.round((await page.locator('[name="spot_request_ftl_relations[0]['+field+']"]').boundingBox()).y);
 assert.equal(await top('load_equipment_code'),await top('quantity'),'Lademittel/Anzahl fluchten');
 assert.equal(await top('loading_type'),await top('description'),'Beladung/Beschreibung fluchten');
 assert.equal(await top('adr_text'),await top('adr_surcharge'),'ADR-Text/Zuschlag fluchten');
 assert.equal(await top('adr_unit'),await top('adr_display'),'Zuschlag in/Anzeige fluchten');
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'Desktop ohne horizontalen Überlauf');
 await page.screenshot({path:path.join(out,'intermodal-relation-1440.png'),fullPage:true,animations:'disabled'});
 await page.setViewportSize({width:390,height:900});
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'Mobil ohne horizontalen Überlauf');
 await page.screenshot({path:path.join(out,'intermodal-relation-390.png'),fullPage:true,animations:'disabled'});
 await page.setViewportSize({width:1440,height:1100});

 await page.getByRole('button',{name:'Baustein speichern'}).click();await page.waitForURL('**/save');
 assert.ok(result&&!result.error,result&&result.error);
 const [a,b]=result.data.ftl_relations;
 assert.equal(result.data.variant,'direct');
 assert.equal(a.load_equipment_label,'Sattelauflieger kranbar');
 assert.deepEqual(a.prices,[{fixed_slot:'0',load_state:'loaded',price:'1.000,00'},{fixed_slot:'1',load_state:'empty',price:'800'}]);
 assert.equal(a.fixed_slots.mon.export,'2');assert.equal(a.fixed_slots.fri.import,'1');
 assert.deepEqual(a.included_services.map(s=>s.quantity+'|'+s.text),['2|Kranhub','1|Zwischenlagerung im Terminal (max. 48 Stunden)','|Gestellung Leerequipment']);
 assert.equal(a.adr,'1');assert.equal(a.adr_display,'total');assert.equal(a.sender_stops[0].name,'Werk Linz');
 assert.match(a.load_securing,/"blocks"/);assert.match(a.load_securing,/Sicherung mit Kantenschutz/);
 assert.equal(b.vice_versa,'1');assert.equal(b.load_equipment_label,'Container 45 Fuß High Cube');assert.match(b.special_notes,/Besonderheit Relation 2/);
 for(const text of ['€ 1.125,00','inkl. ADR-Zuschlag 12,5 %','€ 900,00','Fixplätze je Werktag','Sicherung mit Kantenschutz','Besonderheit Relation 2','⇄','€ 500,00'])assert.ok(result.pdf.includes(text),'PDF: '+text);
 assert.ok(!result.pdf.includes('Transportablauf'),'Kein Transportdiagramm');

 // Gespeicherte Variante Neutral wird angezeigt; Vor-/Nachlauf ausgeblendet.
 await page.goto('http://intermodal.test/fixture?variant=neutral');
 await rel().first().locator('.w-editorjs-holder').nth(1).waitFor();
 assert.equal(await page.locator('[data-intermodal-variant-choice][value=neutral]').isChecked(),true);
 assert.equal(await rel().first().locator('[data-intermodal-direct-only]').isHidden(),true);
 await page.screenshot({path:path.join(out,'intermodal-relation-neutral-1440.png'),fullPage:true,animations:'disabled'});
 // Bestand: Trailer und Positionspreis werden angezeigt und übernommen.
 await page.goto('http://intermodal.test/fixture?variant=legacy');
 await rel().first().locator('.w-editorjs-holder').nth(1).waitFor();
 assert.match(await rel().first().textContent(),/Bisher gespeichert: Megatrailer Bestand/);
 assert.equal(await rel().first().locator('[data-intermodal-price-row] [name$="[price]"]').inputValue(),'1.250,50');
 assert.equal(await page.evaluate(()=>document.getElementById('block-edit-form').checkValidity()),true,'Bestandsrelation ohne Lademittel speicherbar');
 await page.setViewportSize({width:390,height:900});
 await page.screenshot({path:path.join(out,'intermodal-relation-legacy-390.png'),fullPage:true,animations:'disabled'});
 // Einstellungen → Intermodal: Katalog „Enthaltene Leistungen“.
 const settings=await browser.newPage({viewport:{width:1440,height:1000}});
 await settings.route('**/*',route=>{const u=new URL(route.request().url());if(u.pathname==='/settings')return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[path.join(__dirname,'support/intermodal_fixed_page.php'),'settings'])});const f=path.join(__dirname,'../public',u.pathname);return u.hostname==='intermodal.test'&&fs.existsSync(f)&&fs.statSync(f).isFile()?route.fulfill({path:f}):route.abort();});
 await settings.goto('http://intermodal.test/settings');
 const catalog=settings.locator('#included-services');
 assert.equal(await catalog.locator('[data-included-row]').count(),2);
 assert.equal(await catalog.locator('[name="included_services[0][is_default]"]').isChecked(),true);
 await catalog.locator('[data-included-add]').click();
 assert.equal(await catalog.locator('[data-included-row]').count(),3);
 assert.equal(await settings.evaluate(()=>document.activeElement.name.endsWith('[label]')),true,'Fokus im neuen Eintrag');
 await catalog.locator('[data-included-row]').last().locator('[data-included-remove]').click();
 assert.equal(await catalog.locator('[data-included-row]').count(),2);
 await catalog.screenshot({path:path.join(out,'intermodal-catalog-settings-1440.png'),animations:'disabled'});
 await settings.setViewportSize({width:390,height:900});
 assert.equal(await catalog.evaluate(el=>el.scrollWidth<=el.clientWidth+1),true,'Katalog mobil ohne Überlauf');
 await catalog.screenshot({path:path.join(out,'intermodal-catalog-settings-390.png'),animations:'disabled'});
 await settings.close();
 assert.deepEqual(errors,[]);
 console.log('intermodal relation extension browser tests passed ('+out+')');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});
