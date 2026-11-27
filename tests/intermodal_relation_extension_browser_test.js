'use strict';
/* Intermodal-Relation (Nutzerauftrag 05.11.2026): Bedienung im Browser mit echten Assets.
  Relation als wc-accordion mit Kurzinfo, kompakte Zeilen (Nutzerentscheidung 05.11.2026).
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
 assert.equal(await first.evaluate(el=>el.tagName==='DETAILS'&&el.classList.contains('wc-accordion')&&el.open),true,'Neue Relation als offenes wc-accordion');
 assert.equal(await first.locator('summary .js-spot-ftl-remove-relation').count(),0,'Keine Aktion im Akkordeonkopf');
 assert.equal(await first.locator('.wc-accordion__body > .wc-actions:last-child .js-spot-ftl-remove-relation').count(),1,'Relation entfernen unten im Inhalt');
 assert.equal(await first.locator('[data-intermodal-relation-summary]').textContent(),'Noch nicht erfasst');
 assert.equal(await first.locator('[data-intermodal-direct-only]').isVisible(),true,'Direkt zeigt Vor- und Nachlauf');
 assert.equal(await first.locator('[data-intermodal-fixed-slots]').isHidden(),true,'Fixplätze erst bei Fixplatz-Preis');
 assert.equal(await first.locator('[data-intermodal-adr-fields]').isHidden(),true,'ADR-Felder erst bei ADR');
 assert.deepEqual(await first.locator('[data-intermodal-service-text]').evaluateAll(e=>e.map(x=>x.value)),['Kranhub','Schienenfracht'],'Standardvorbelegung');
 // Seit 27.11.2026: Lademittel und Terminals bei Direkt nicht Pflicht, nur bei Neutral.
 assert.deepEqual(await first.locator('.w-intermodal-relation__equipment select, [name$="_terminal_id]"]').evaluateAll(e=>e.map(x=>x.required)),[false,false,false],'Direkt: Lademittel und Terminals nicht Pflicht');

 await first.locator('.w-intermodal-relation__equipment [name$="[load_equipment_code]"]').selectOption('IM_SATTEL');
 await first.locator('[name$="[from_terminal_id]"]').selectOption('1');
 await first.locator('[name$="[to_terminal_id]"]').selectOption('2');
 await first.locator('[name$="[transit_time]"]:not([name*="[prices]"])').fill('48 Stunden');
 await first.locator('[name$="[description]"]').fill('Stahlcoils');
 await first.locator('[data-intermodal-add-price]').click();
 let rows=first.locator('[data-intermodal-price-row]');
 assert.equal(await page.evaluate(()=>document.activeElement&&document.activeElement.name||''),await rows.nth(0).locator('[name$="[weight]"]').getAttribute('name'),'Neue Preiszeile: Fokus im ersten Feld „Gewicht“');
 await rows.nth(0).locator('[name$="[weight]"]').fill('bis 24 t');
 await rows.nth(0).locator('[name$="[load_state]"]').selectOption('loaded');
 await rows.nth(0).locator('[name$="[pallet_exchange]"]').selectOption('without');
 await rows.nth(0).locator('[name$="[price]"]').fill('1.000,00');
 await first.locator('[data-intermodal-add-price]').click();
 await rows.nth(1).locator('[name$="[fixed_slot]"]').selectOption('1');
 await rows.nth(1).locator('[name$="[load_state]"]').selectOption('empty');
 await rows.nth(1).locator('[name$="[price]"]').fill('800');
 // Gewicht vor Fixplatz, Zustand, Preis in derselben Zeile (Nutzerauftrag 10.11.2026).
 { const cells=await rows.nth(0).locator('input[name],select[name]').evaluateAll(e=>e.map(x=>{const b=x.getBoundingClientRect();return {n:x.name.replace(/^.*\]\[/,'').replace(']',''),x:b.x,y:b.y,h:b.height};}));
   // Seit 26.11.2026 Formularkarte: Zeile 1 Gewicht…Preis, danach Empfänger und Mengen (Nutzerentscheidungen 26.11.2026).
   assert.deepEqual(cells.map(c=>c.n),['weight','fixed_slot','load_state','pallet_exchange','price','recipient_name','recipient_zip','recipient_city','recipient_country','load_equipment_code','load_quantity','pallets_per_shipment','packages_per_shipment','planned_shipments','transit_time'],'Reihenfolge der Felder in der Preisposition');
   cells.splice(5);
   const fit=await rows.nth(0).locator('select:not([data-country-enhanced]):visible').evaluateAll(e=>e.map(x=>{const c=document.createElement('canvas').getContext('2d'),s=getComputedStyle(x);c.font=s.font;return x.clientWidth-(c.measureText(x.options[x.selectedIndex].text).width+parseFloat(s.paddingLeft)+parseFloat(s.paddingRight));}));
   assert.ok(fit.every(v=>v>=0),'Auswahltexte vollständig lesbar: '+JSON.stringify(fit));
   assert.ok(Math.max(...cells.map(c=>c.y))-Math.min(...cells.map(c=>c.y))<=1&&Math.max(...cells.map(c=>c.h))-Math.min(...cells.map(c=>c.h))<=1,'Preisfelder fluchten: '+JSON.stringify(cells)); }
 assert.equal(await first.locator('[data-intermodal-fixed-slots]').isVisible(),true,'Fixplatztabelle bei Fixplatz-Preis');
 // Fixplätze nur „Export“/„Import“ ohne Strecke (Nutzerauftrag 25.11.2026).
 assert.equal(await first.locator('[data-intermodal-direction]').count(),0,'Keine Strecke bei Fixplätzen');
 assert.deepEqual((await first.locator('[data-intermodal-fixed-slots] tbody td[data-label=Richtung]').allTextContents()).map(t=>t.trim()),['Export','Import'],'Richtung nur Export/Import');
 assert.equal(await first.locator('[data-intermodal-relation-summary]').textContent(),'Terminal Wels → Terminal Duisburg (DeCeTe) mit sehr langer Bezeichnung · Sattelauflieger kranbar · 2 Preise','Kurzinfo im Kopf');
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
 assert.equal(await second.evaluate(el=>el.open),true,'Neu hinzugefügte Relation ist aufgeklappt');
 assert.equal(await page.locator('[id*="__UID__"],[name*="__FTL_INDEX__"]:not(template *)').count(),0,'Platzhalter ersetzt');
 const ids=await page.evaluate(()=>[...document.querySelectorAll('[id]')].map(e=>e.id));assert.equal(new Set(ids).size,ids.length,'IDs eindeutig');
 assert.equal(await second.locator('[data-intermodal-service-row]').count(),2,'Vorbelegung auch in neuer Relation');
 await second.locator('.w-intermodal-relation__equipment [name$="[load_equipment_code]"]').selectOption('IM_C45');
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

 // Kompakte Zeilen: Terminals + vice versa, Lademittel bis Regellaufzeit, ADR-Felder samt Kennzeichen, Absender/Empfänger.
 const box=async field=>(await page.locator('[name="spot_request_ftl_relations[0]['+field+']"]:not([type=hidden])').first().boundingBox());
 const top=async field=>Math.round((await box(field)).y);
 const sameRow=async(fields,msg)=>{const ys=[];for(const f of fields)ys.push(await top(f));assert.ok(Math.max(...ys)-Math.min(...ys)<=1,msg+' '+ys.join('/'));};
 const bottom=async field=>{const b=await box(field);return Math.round(b.y+b.height);};
 assert.equal(await bottom('from_terminal_id'),await bottom('to_terminal_id'),'Start-/Zielterminal fluchten');
 { const t=await box('to_terminal_id'),v=await first.locator('.w-intermodal-relation__vice-versa').boundingBox();assert.ok(v.x>=t.x+t.width&&Math.abs((v.y+v.height/2)-(t.y+t.height/2))<=6,'vice versa in derselben Zeile'); }
 await sameRow(['load_equipment_code','quantity','loading_type','description','transit_time'],'Lademittel bis Regellaufzeit in einer Zeile');
 await sameRow(['adr_text','adr_surcharge','adr_unit','adr_display'],'ADR-Felder in einer Zeile');
 await sameRow(['adr','b2c','aviso','pallet_exchange'],'ADR, B2C, Aviso, Lademitteltausch in einer Zeile');
 { const s=await first.locator('.w-spot-stop-editor[data-stop-side=sender]').boundingBox(),r=await first.locator('.w-spot-stop-editor[data-stop-side=recipient]').boundingBox();
   assert.ok(Math.abs(s.y-r.y)<1&&r.x>s.x+s.width-1,'Absender und Empfänger nebeneinander'); }
 // Schmalere Formularbreite: Felder brechen geordnet um, ohne Überlauf.
 await page.setViewportSize({width:1000,height:1100});
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'1000 px ohne horizontalen Überlauf');
 // Beide Oberkanten im selben Moment messen; die Relation verschiebt sich nach dem Größenwechsel kurz als Ganzes (27.11.2026).
 { const [a,b]=await page.evaluate(()=>['load_equipment_code','quantity'].map(n=>Math.round(document.querySelector('[name="spot_request_ftl_relations[0]['+n+']"]:not([type=hidden])').getBoundingClientRect().top)));assert.equal(a,b,'1000 px: Lademittel/Anzahl fluchten'); }
 await page.screenshot({path:path.join(out,'intermodal-relation-1000.png'),fullPage:true,animations:'disabled'});
 await page.setViewportSize({width:1440,height:1100});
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
 const extras={recipient_name:'',recipient_zip:'',recipient_city:'',recipient_country:'',transit_time:'',load_equipment_code:'',load_equipment_label:'',load_quantity:'',pallets_per_shipment:'',packages_per_shipment:'',planned_shipments:''};
 assert.deepEqual(a.prices,[{weight:'bis 24 t',fixed_slot:'0',load_state:'loaded',pallet_exchange:'without',price:'1.000,00',...extras},{weight:'',fixed_slot:'1',load_state:'empty',pallet_exchange:'na',price:'800,00',...extras}]);
 assert.equal(a.fixed_slots.mon.export,'2');assert.equal(a.fixed_slots.fri.import,'1');
 assert.deepEqual(a.included_services.map(s=>s.quantity+'|'+s.text),['2|Kranhub','1|Zwischenlagerung im Terminal (max. 48 Stunden)','|Gestellung Leerequipment']);
 assert.equal(a.adr,'1');assert.equal(a.adr_display,'total');assert.equal(a.sender_stops[0].name,'Werk Linz');
 assert.match(a.load_securing,/"blocks"/);assert.match(a.load_securing,/Sicherung mit Kantenschutz/);
 assert.equal(b.vice_versa,'1');assert.equal(b.load_equipment_label,'Container 45 Fuß High Cube');assert.match(b.special_notes,/Besonderheit Relation 2/);
 for(const text of ['€ 1.125,00','inkl. ADR-Zuschlag 12,5 %','€ 900,00','Fixplätze je Werktag','Sicherung mit Kantenschutz','Besonderheit Relation 2','&#8644;','€ 500,00'])assert.ok(result.pdf.includes(text),'PDF: '+text);
 assert.ok(!result.pdf.includes('Transportablauf'),'Kein Transportdiagramm');

 // Gespeicherte Variante Neutral wird angezeigt; Vor-/Nachlauf ausgeblendet.
 await page.goto('http://intermodal.test/fixture?variant=neutral');
 await rel().first().locator('.w-editorjs-holder').nth(1).waitFor();
 assert.equal(await page.locator('[data-intermodal-variant-choice][value=neutral]').isChecked(),true);
 assert.equal(await rel().first().locator('[data-intermodal-direct-only]').isHidden(),true);
 assert.equal(await rel().first().locator('[name$="[loading_type]"]').isHidden(),true,'Neutral: Beladung ausgeblendet');
 assert.equal(await rel().first().locator('input[type=checkbox][name$="[b2c]"]').isHidden(),true,'Neutral: B2C ausgeblendet');
 assert.equal(await rel().first().locator('input[type=checkbox][name$="[b2c]"]').isDisabled(),false,'Neutral: B2C-Wert bleibt erhalten');
 assert.equal(await rel().first().locator('[name$="[loading_type]"]').isDisabled(),false,'Neutral: Beladungswert bleibt erhalten');
 { const f=['load_equipment_code','quantity','description','transit_time'],b=[];for(const n of f)b.push(await rel().first().locator('[name="spot_request_ftl_relations[0]['+n+']"]').boundingBox());
   assert.ok(Math.max(...b.map(x=>x.y))-Math.min(...b.map(x=>x.y))<1,'Neutral: Lademittel bis Regellaufzeit in einer Zeile');
   const used=b[3].x+b[3].width-b[0].x,area=await rel().first().locator('.w-intermodal-relation__load').boundingBox();assert.ok(used>area.width-2,'Neutral: Zeile ohne Lücke für Beladung'); }
 await page.screenshot({path:path.join(out,'intermodal-relation-neutral-1440.png'),fullPage:true,animations:'disabled'});
 // Bestand: Trailer und Positionspreis werden angezeigt und übernommen.
 await page.goto('http://intermodal.test/fixture?variant=legacy');
 await rel().first().locator('.w-editorjs-holder').nth(1).waitFor({state:'attached'});
 assert.equal(await rel().first().evaluate(el=>el.open),false,'Gespeicherte Relation startet eingeklappt');
 assert.equal(await rel().first().locator('[data-intermodal-relation-summary]').textContent(),'Terminal Wels → Terminal Duisburg (DeCeTe) mit sehr langer Bezeichnung · 1 Preis','Kurzinfo gespeicherter Relation');
 await page.screenshot({path:path.join(out,'intermodal-relation-collapsed-1440.png'),fullPage:true,animations:'disabled'});
 // Pflichtfeld in eingeklappter Relation: Browserprüfung klappt die Relation auf und fokussiert das Feld.
 // Terminals sind seit 27.11.2026 nur bei Neutral Pflicht; daher hier Neutral.
 await page.locator('[data-intermodal-variant-choice][value=neutral]').check();
 assert.equal(await rel().first().evaluate(el=>el.open),false,'Relation bleibt beim Variantenwechsel eingeklappt');
 await rel().first().locator('[name$="[from_terminal_id]"]').evaluate(el=>{el.value='';});
 assert.equal(await page.evaluate(()=>document.getElementById('block-edit-form').reportValidity()),false);
 assert.equal(await rel().first().evaluate(el=>el.open),true,'Pflichtfeldfehler öffnet Relation');
 assert.equal(await page.evaluate(()=>document.activeElement&&document.activeElement.name||''),'spot_request_ftl_relations[0][from_terminal_id]','Fokus auf fehlendem Feld');
 await page.goto('http://intermodal.test/fixture?variant=legacy');
 await rel().first().locator('.w-editorjs-holder').nth(1).waitFor({state:'attached'});
 await rel().first().evaluate(el=>{el.open=true;});
 assert.match(await rel().first().textContent(),/Bisher gespeichert: Megatrailer Bestand/);
 assert.equal(await rel().first().locator('[data-intermodal-price-row] [name$="[price]"]').inputValue(),'1.250,50');
 assert.equal(await page.evaluate(()=>document.getElementById('block-edit-form').checkValidity()),true,'Bestandsrelation ohne Lademittel speicherbar');
 await page.setViewportSize({width:390,height:900});
 await page.screenshot({path:path.join(out,'intermodal-relation-legacy-390.png'),fullPage:true,animations:'disabled'});
 // Speicherfehler „Relation 1: …“ öffnet die betroffene Relation.
 await page.setViewportSize({width:1440,height:1100});
 await page.goto('http://intermodal.test/fixture?variant=legacy-error');
 await rel().first().locator('.w-editorjs-holder').nth(1).waitFor({state:'attached'});
 assert.equal(await rel().first().evaluate(el=>el.open),true,'Serverfehler öffnet betroffene Relation');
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
