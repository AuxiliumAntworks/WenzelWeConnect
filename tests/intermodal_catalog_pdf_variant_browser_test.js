'use strict';
/* Intermodal-Baustein, Nutzerauftrag 26.11.2026: „Mögliche Relationen im PDF ausgeben“ richtet sich nach der Variante.
   Neuer Baustein mit Direkt: aus, mit Neutral: an. Wechsel im Editor: auf Direkt aus, auf Neutral an.
   Der Haken bleibt von Hand änderbar und wird so gespeichert.
   Aufruf: NODE_PATH=<Playwright>/node_modules node tests/intermodal_catalog_pdf_variant_browser_test.js */
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
const fixture=path.join(__dirname,'support/intermodal_relation_page.php');
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});try{
 const page=await browser.newPage({viewport:{width:1440,height:1100}}),errors=[];page.on('pageerror',e=>errors.push(e.message));
 let result=null;
 await page.route('**/*',route=>{const r=route.request(),u=new URL(r.url());
  if(u.pathname==='/save'){result=JSON.parse(execFileSync('php',[fixture,'save'],{input:r.postData()}));return route.fulfill({contentType:'text/html',body:'Gespeichert'});}
  if(u.pathname==='/fixture')return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[fixture,'form',u.searchParams.get('variant')||''])});
  const file=path.join(__dirname,'../public',u.pathname);
  return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
 });
 const box=()=>page.locator('[data-intermodal-catalog-pdf]');
 const variant=v=>page.locator('[data-intermodal-variant-choice][value='+v+']').check();

 await page.goto('http://intermodal.test/fixture');
 assert.equal(await box().isChecked(),false,'Neuer Baustein Direkt: aus');
 await variant('neutral');
 assert.equal(await box().isChecked(),true,'Wechsel auf Neutral: an');
 await variant('direct');
 assert.equal(await box().isChecked(),false,'Wechsel auf Direkt: aus');
 await box().check();
 assert.equal(await box().isChecked(),true,'Direkt: von Hand einschaltbar');
 await page.locator('[data-intermodal-relation]').first().locator('.w-intermodal-relation__equipment [name$="[load_equipment_code]"]').selectOption('IM_SATTEL');
 await page.locator('[data-intermodal-relation]').first().locator('[name$="[from_terminal_id]"]').selectOption('1');
 await page.locator('[data-intermodal-relation]').first().locator('[name$="[to_terminal_id]"]').selectOption('2');
 const saved=await page.evaluate(()=>{const f=document.querySelector('form');return new URLSearchParams(new FormData(f)).toString();});
 result=JSON.parse(execFileSync('php',[fixture,'save'],{input:saved}));
 assert.ok(result.data,'Speichern ohne Fehler: '+JSON.stringify(result.error||''));assert.equal(result.data.catalog_relations_pdf,true,'Von Hand gesetzter Haken bei Direkt wird gespeichert');

 // „Ausgabe im PDF“ (Nutzerauftrag 26.11.2026): nur bei Direkt sichtbar, Wert bleibt bei Neutral erhalten.
 await page.goto('http://intermodal.test/fixture');
 const layout=v=>page.locator('[data-intermodal-pdf-layout][value='+v+']');
 assert.equal(await layout('detail').isChecked(),true,'Ausgabe: Detail vorbelegt');
 assert.equal(await layout('table').isVisible(),true,'Direkt: Auswahl sichtbar');
 await layout('table').check();
 await variant('neutral');
 assert.equal(await layout('table').isVisible(),false,'Neutral: Auswahl ausgeblendet');
 assert.equal(await layout('table').isChecked(),true,'Neutral: Wert bleibt erhalten');
 await variant('direct');
 assert.equal(await layout('table').isChecked(),true,'Zurück auf Direkt: gespeicherte Wahl gilt');
 for(const w of [1440,390]){await page.setViewportSize({width:w,height:900});assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false,w+': kein Überlauf');}
 await page.setViewportSize({width:1440,height:1100});

 // Empfänger und Mengen je Preiszeile als zweite Zeile (Nutzerentscheidungen 26.11.2026).
 await page.goto('http://intermodal.test/fixture');
 const rel=page.locator('[data-intermodal-relation]').first();
 await rel.locator('.w-intermodal-relation__equipment [name$="[load_equipment_code]"]').selectOption('IM_SATTEL');
 await rel.locator('[name$="[from_terminal_id]"]').selectOption('1');
 await rel.locator('[name$="[to_terminal_id]"]').selectOption('2');
 await rel.locator('[data-intermodal-add-price]').click();
 await rel.locator('[data-intermodal-add-price]').click();
 assert.equal(await rel.locator('[data-intermodal-price-row]').count(),2,'Zwei Preiszeilen');
 assert.equal(await rel.locator('[data-intermodal-price-row] [name$="[recipient_name]"]').count(),2,'Empfänger und Mengen in jeder Preisposition');
 assert.equal(await page.evaluate(()=>document.activeElement&&document.activeElement.name||''),await rel.locator('[data-intermodal-price-row]').nth(1).locator('input').first().getAttribute('name'),'Fokus auf Gewicht der neuen Preiszeile');
 // Felder für die Tabelle nur bei „Ausgabe im PDF: Tabelle“ und Direkt sichtbar (Nutzerentscheidung 26.11.2026).
 const recipientVisible=()=>rel.locator('[data-intermodal-price-row]').first().locator('[name$="[recipient_name]"]').isVisible();
 await page.locator('[data-intermodal-pdf-layout][value=detail]').check();
 assert.equal(await recipientVisible(),false,'Detail: Empfänger/Mengen ausgeblendet');
 assert.equal(await rel.locator('[data-intermodal-price-row]').first().locator('[name$="[transit_time]"]').isVisible(),false,'Detail: Laufzeit je Preis ausgeblendet');
 await page.locator('[data-intermodal-pdf-layout][value=table]').check();
 assert.equal(await recipientVisible(),true,'Tabelle: Empfänger/Mengen sichtbar');
 await variant('neutral');
 assert.equal(await recipientVisible(),false,'Neutral: ausgeblendet');
 await variant('direct');
 assert.equal(await recipientVisible(),true,'Zurück auf Direkt mit Tabelle: sichtbar');
 const r0=rel.locator('[data-intermodal-price-row]').nth(0),d0=r0;
 await r0.locator('[name$="[price]"]').fill('1710');
 await d0.locator('[name$="[recipient_name]"]').fill('Maes');
 await d0.locator('[name$="[recipient_zip]"]').fill('1480');
 await d0.locator('[name$="[recipient_city]"]').fill('Saintes');
 await d0.locator('select[name$="[recipient_country]"]').evaluate(el=>{el.value='DE';el.dispatchEvent(new Event('change',{bubbles:true}));});
 await d0.locator('[name$="[packages_per_shipment]"]').fill('1104');
 await d0.locator('[name$="[planned_shipments]"]').fill('24');
 await d0.locator('[name$="[pallets_per_shipment]"]').fill('-');
 await r0.locator('[name$="[weight]"]').click();
 // Zahlenformat beim Verlassen (Nutzerentscheidung 26.11.2026).
 assert.deepEqual([await r0.locator('[name$="[price]"]').inputValue(),await r0.locator('[name$="[packages_per_shipment]"]').inputValue()],['1.710,00','1.104'],'Preis und Menge formatiert');
 // Eine Markierung je Preisposition: Fokus färbt die ganze Karte.
 assert.equal(await r0.evaluate(el=>getComputedStyle(el).backgroundColor),'rgb(231, 242, 255)','Fokus markiert die ganze Preisposition');
 assert.equal(await d0.locator('.w-country-combobox').count(),1,'Länderauswahl Empfänger aufgebaut');
 const labelsOk=await d0.locator('label[for]').evaluateAll(ls=>ls.every(l=>document.getElementById(l.htmlFor)));
 assert.equal(labelsOk,true,'Labels der zweiten Zeile verweisen auf Felder');
 await rel.locator('[data-intermodal-price-row]').nth(1).locator('[data-intermodal-remove-row]').click();
 assert.equal(await rel.locator('[data-intermodal-price-row]').count(),1,'Preiszeile entfernt');
 assert.equal(await rel.locator('[name$="[recipient_name]"]').evaluateAll(els=>els.filter(e=>!e.closest('template')).length),1,'Empfängerfelder mit entfernt');
 for(const w of [1440,1024,390]){await page.setViewportSize({width:w,height:900});assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false,w+': kein Überlauf');
  await rel.locator('[data-intermodal-prices]').scrollIntoViewIfNeeded();await rel.locator('[data-intermodal-prices]').screenshot({path:require('node:path').join(process.env.INTERMODAL_EVIDENCE||require('node:os').tmpdir(),'preis-empfaenger-'+w+'.png')});}
 await page.setViewportSize({width:1440,height:1100});
 // Zwischenzeile der PDF-Tabelle (Nutzerauftrag 26.11.2026): Button nur bei Tabelle, Element am Ende, entfernbar.
 await page.locator('[data-intermodal-pdf-layout][value=table]').check();
 const addSep=rel.locator('[data-intermodal-add-separator]');
 assert.equal(await addSep.isVisible(),true,'Tabelle: Button Zwischenzeile sichtbar');
 await addSep.click();await addSep.click();
 assert.equal(await rel.locator('[data-intermodal-price-rows] > [data-intermodal-separator]').count(),2,'Zwei Zwischenzeilen eingefügt');
 assert.equal(await rel.locator('[data-intermodal-price-rows] > :last-child').evaluate(el=>el.hasAttribute('data-intermodal-separator')),true,'Zwischenzeile am Ende der Liste');
 await rel.locator('[data-intermodal-separator]').last().locator('[data-intermodal-remove-row]').click();
 assert.equal(await rel.locator('[data-intermodal-price-rows] > [data-intermodal-separator]').count(),1,'Zwischenzeile entfernt');
 assert.equal(await rel.locator('[data-intermodal-price-row]').count(),1,'Preise unverändert');
 await rel.locator('[data-intermodal-prices]').screenshot({path:require('node:path').join(process.env.INTERMODAL_EVIDENCE||require('node:os').tmpdir(),'zwischenzeile-1440.png')});
 // Feste Seite je Relation (Nutzerentscheidung 26.11.2026): andere Adresskarte hellgrau und nicht bearbeitbar, Beschriftung wechselt.
 const editorVisible=side=>rel.locator('.w-spot-stop-editor[data-stop-side='+side+']').evaluate(el=>!el.parentElement.inert&&!el.parentElement.classList.contains('w-intermodal-side-inactive'));
 const editorShown=side=>rel.locator('.w-spot-stop-editor[data-stop-side='+side+']').isVisible();
 const counterpart=()=>rel.locator('[data-intermodal-price-row]').first().locator('label[for$="-recipient-name"]').innerText();
 assert.deepEqual([await editorVisible('sender'),await editorVisible('recipient'),await editorShown('recipient'),(await counterpart()).trim()],[true,false,true,'Empfänger'],'Absender fest: Empfängerkarte sichtbar, aber ausgegraut/inert, Feld „Empfänger“');
 { const opacity=await rel.locator('.w-spot-stop-editor[data-stop-side=recipient]').evaluate(el=>Number(getComputedStyle(el.parentElement).opacity));
   assert.ok(opacity<0.6,'Ausgegraut: '+opacity);
   const recipientName=rel.locator('.w-spot-stop-editor[data-stop-side=recipient] input[name$="[name]"]').first();
   let blocked=false;try{await recipientName.fill('X',{timeout:1500});}catch(e){blocked=true;}
   assert.equal(blocked,true,'Ausgegraute Karte nicht bearbeitbar'); }
 await rel.locator('[data-intermodal-fixed-side-choice][value=recipient]').check();
 assert.deepEqual([await editorVisible('sender'),await editorVisible('recipient'),await editorShown('sender'),(await counterpart()).trim()],[false,true,true,'Absender'],'Empfänger fest: Absenderkarte ausgegraut/inert, Feld „Absender“');
 assert.equal(await page.evaluate(()=>[...new FormData(document.querySelector('form')).keys()].some(k=>/\[0\]\[sender_stops\]\[[^\]]+\]\[city\]$/.test(k))),true,'Ausgegraute Karte wird mitgesendet (Werte bleiben erhalten)');
 await rel.locator('.w-intermodal-relation__fixed-side').screenshot({path:require('node:path').join(process.env.INTERMODAL_EVIDENCE||require('node:os').tmpdir(),'feste-seite-1440.png')});
 await page.locator('[data-intermodal-pdf-layout][value=detail]').check();
 assert.deepEqual([await editorVisible('sender'),await editorVisible('recipient'),await rel.locator('[data-intermodal-fixed-side-choice]').first().isVisible()],[true,true,false],'Detail: beide Adressblöcke, keine Auswahl');
 await page.locator('[data-intermodal-pdf-layout][value=table]').check();
 await rel.locator('[data-intermodal-fixed-side-choice][value=sender]').check();
 await page.locator('[data-intermodal-pdf-layout][value=detail]').check();
 assert.equal(await addSep.isVisible(),false,'Detail: Button ausgeblendet');
 assert.equal(await rel.locator('[data-intermodal-separator]').first().isVisible(),false,'Detail: Zwischenzeile ausgeblendet');
 // Ausgeblendete Felder werden weiter gesendet, die Werte bleiben erhalten.
 const posted=await page.evaluate(()=>new URLSearchParams(new FormData(document.querySelector('form'))).toString());
 const savedRows=JSON.parse(execFileSync('php',[fixture,'save'],{input:posted}));
 assert.ok(savedRows.data,'Speichern ohne Fehler: '+JSON.stringify(savedRows.error||''));
 const p0=savedRows.data.ftl_relations[0].prices[0];
 assert.deepEqual([p0.recipient_name,p0.recipient_zip,p0.recipient_city,p0.recipient_country,p0.packages_per_shipment,p0.planned_shipments],['Maes','1480','Saintes','DE','1104','24'],'Empfänger und Mengen gespeichert');
 assert.equal(p0.pallets_per_shipment,'-','„-“ bei Paletten unverändert gespeichert');
 assert.deepEqual(savedRows.data.ftl_relations[0].table_separators,[1],'Zwischenzeile nach dem Preis gespeichert (auch bei Detail)');

 await page.goto('http://intermodal.test/fixture?variant=neutral');
 assert.equal(await box().isChecked(),true,'Neuer Baustein Neutral: an');
 assert.deepEqual(errors,[],'Keine JavaScript-Fehler');
 console.log('intermodal catalog pdf variant browser test passed');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1);});
