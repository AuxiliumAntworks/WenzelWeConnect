'use strict';
/* Intermodal-Baustein, Nutzerentscheidungen 27.11.2026 (alle Mandanten):
   - „Feste Adresse in der Tabelle“ mit neuer Option „Beide“: beide Adressblöcke bearbeitbar, Adressfelder je Preis
     ausgeblendet (Werte werden weiter gesendet), PDF: Absender vor, Empfänger unter der Tabelle, keine Adressspalte.
   - Lademittel und Start-/Zielterminal bei Direkt (Tabelle und Detail) nicht Pflicht, nur bei Neutral (Stand 27.11.2026).
   Aufruf: NODE_PATH=<Playwright>/node_modules node tests/intermodal_fixed_side_both_browser_test.js
   Screenshots optional nach INTERMODAL_EVIDENCE. */
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),os=require('node:os'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
const fixture=path.join(__dirname,'support/intermodal_relation_page.php');
const evidence=process.env.INTERMODAL_EVIDENCE||os.tmpdir();
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});try{
 const page=await browser.newPage({viewport:{width:1440,height:1100}}),errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.route('**/*',route=>{const u=new URL(route.request().url());
  if(u.pathname==='/fixture')return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[fixture,'form',u.searchParams.get('variant')||''])});
  const file=path.join(__dirname,'../public',u.pathname);
  return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
 });
 const save=async()=>JSON.parse(execFileSync('php',[fixture,'save'],{input:await page.evaluate(()=>new URLSearchParams(new FormData(document.querySelector('form'))).toString())}));
 await page.goto('http://intermodal.test/fixture');
 const rel=page.locator('[data-intermodal-relation]').first();
 const equipment=rel.locator('.w-intermodal-relation__equipment [name$="[load_equipment_code]"]');
 const mark=rel.locator('[data-intermodal-equipment-required-mark]');
 const layout=v=>page.locator('[data-intermodal-pdf-layout][value='+v+']');
 const variant=v=>page.locator('[data-intermodal-variant-choice][value='+v+']');
 await rel.locator('[name$="[from_terminal_id]"]').selectOption('1');
 await rel.locator('[name$="[to_terminal_id]"]').selectOption('2');
 await rel.locator('[data-intermodal-add-price]').click();
 await rel.locator('[name$="[price]"]').first().fill('1.250,00');

 // Direkt/Detail: Lademittel nicht Pflicht.
 assert.deepEqual([await equipment.evaluate(el=>el.required),await mark.isVisible()],[false,false],'Direkt/Detail: Lademittel ohne Pflicht und ohne Stern');
 let res=await save();assert.ok(res.data,'Direkt/Detail: Speichern ohne Lademittel: '+JSON.stringify(res.error||''));

 // Tabelle: Lademittel optional, Speichern ohne Lademittel.
 await layout('table').check();
 assert.deepEqual([await equipment.evaluate(el=>el.required),await mark.isVisible()],[false,false],'Tabelle: Lademittel ohne Pflicht und ohne Stern');
 assert.equal(await page.evaluate(()=>document.querySelector('form').checkValidity()),true,'Tabelle: Formular ohne Lademittel gültig');
 // Neutral: wieder Pflicht, zurück auf Direkt: wieder optional.
 await variant('neutral').check();
 assert.equal(await equipment.evaluate(el=>el.required),true,'Neutral: Lademittel Pflicht');
 await variant('direct').check();
 assert.equal(await equipment.evaluate(el=>el.required),false,'Zurück auf Direkt + Tabelle: optional');

 // Feste Adresse „Beide“.
 const choice=v=>rel.locator('[data-intermodal-fixed-side-choice][value='+v+']');
 assert.equal(await rel.locator('[data-intermodal-fixed-side-choice]').count(),3,'Drei Optionen: Absender, Empfänger, Beide');
 const editorActive=side=>rel.locator('.w-spot-stop-editor[data-stop-side='+side+']').evaluate(el=>!el.parentElement.inert&&!el.parentElement.classList.contains('w-intermodal-side-inactive'));
 const addressVisible=()=>rel.locator('[data-intermodal-price-row] [name$="[recipient_name]"]').first().isVisible();
 assert.deepEqual([await editorActive('sender'),await editorActive('recipient'),await addressVisible()],[true,false,true],'Absender: nur Abholung aktiv, Adressspalte sichtbar');
 await rel.locator('[data-intermodal-price-row] [name$="[recipient_name]"]').first().fill('Maes');
 await choice('both').check();
 assert.deepEqual([await editorActive('sender'),await editorActive('recipient'),await addressVisible()],[true,true,false],'Beide: beide Adressblöcke aktiv, Adressfelder je Preis ausgeblendet');
 await rel.locator('.w-spot-stop-editor[data-stop-side=sender] input[name$="[city]"]').first().fill('Linz');
 await rel.locator('.w-spot-stop-editor[data-stop-side=recipient] input[name$="[city]"]').first().fill('Köln');
 res=await save();
 assert.ok(res.data,'Speichern ohne Fehler: '+JSON.stringify(res.error||''));
 const r=res.data.ftl_relations[0];
 assert.deepEqual([r.table_fixed_side,r.load_equipment_code,r.prices[0].recipient_name],['both','','Maes'],'Gespeichert: Beide, ohne Lademittel, Adresswert bleibt erhalten');
 assert.ok(/>Absender<\/span><br>Linz/.test(res.pdf)&&/>Empfänger<\/span><br>Köln/.test(res.pdf)&&res.pdf.indexOf('Linz')<res.pdf.indexOf('Köln')&&res.pdf.indexOf('Köln')<res.pdf.indexOf('<table'),'PDF: Absender, darunter Empfänger, beide vor der Tabelle');
 assert.ok(!res.pdf.includes('>Maes</td>')&&!res.pdf.includes('>Empfänger</th>')&&!res.pdf.includes('>Fahrzeug</th>'),'PDF: keine Adress- und Fahrzeugspalte');
 // Zurück auf Empfänger: Adressfelder wieder sichtbar mit Wert.
 await choice('recipient').check();
 assert.deepEqual([await editorActive('sender'),await editorActive('recipient'),await addressVisible()],[false,true,true],'Empfänger: nur Zustellung aktiv, Adressfelder wieder sichtbar');
 assert.equal(await rel.locator('[data-intermodal-price-row] [name$="[recipient_name]"]').first().inputValue(),'Maes','Wert nach Umschalten erhalten');
 await choice('both').check();

 for(const w of [1440,390]){
  await page.setViewportSize({width:w,height:1000});
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false,w+': kein Überlauf');
  await rel.locator('.w-intermodal-relation__fixed-side').screenshot({path:path.join(evidence,'feste-adresse-beide-'+w+'.png')});
  await rel.locator('.w-intermodal-relation__load').screenshot({path:path.join(evidence,'lademittel-optional-'+w+'.png')});
  await rel.locator('[data-intermodal-prices]').screenshot({path:path.join(evidence,'preise-beide-'+w+'.png')});
 }
 // Start-/Zielterminal und Lademittel je Preiszeile (Nutzerentscheidungen 27.11.2026).
 await page.setViewportSize({width:1440,height:1100});
 await page.goto('http://intermodal.test/fixture');
 const rel2=page.locator('[data-intermodal-relation]').first();
 const terminal=side=>rel2.locator('[name$="['+side+'_terminal_id]"]');
 const termMark=rel2.locator('[data-intermodal-table-optional-mark]');
 await rel2.locator('[data-intermodal-add-price]').click();
 await rel2.locator('[data-intermodal-price-row] [name$="[price]"]').first().fill('900');
 const priceEquipment=rel2.locator('[data-intermodal-price-row] [name$="[load_equipment_code]"]').first();
 assert.deepEqual([await terminal('from').evaluate(el=>el.required),await terminal('to').evaluate(el=>el.required),await termMark.first().isVisible(),await priceEquipment.isVisible()],[false,false,false,true],'Direkt/Detail: Terminals ohne Pflicht, Lademittel je Preis sichtbar');
 await variant('neutral').check();
 assert.deepEqual([await terminal('from').evaluate(el=>el.required),await termMark.first().isVisible(),await priceEquipment.isVisible()],[true,true,false],'Neutral: Terminals Pflicht, Lademittel je Preis ausgeblendet');
 await variant('direct').check();
 await layout('table').check();
 assert.deepEqual([await terminal('from').evaluate(el=>el.required),await terminal('to').evaluate(el=>el.required),await termMark.first().isVisible(),await terminal('from').isVisible(),await priceEquipment.isVisible()],[false,false,false,true,true],'Tabelle: Terminals sichtbar ohne Pflicht, Lademittel je Preis sichtbar');
 assert.equal(await priceEquipment.locator('option').first().textContent(),'wie Relation','Leere Auswahl = Relation');
 await priceEquipment.selectOption('IM_SATTEL');
 assert.equal(await page.evaluate(()=>document.querySelector('form').checkValidity()),true,'Tabelle: ohne Terminals und Relationslademittel gültig');
 // Zeile 3: Lademittel vor den Mengen, gleiche Oberkante (Desktop).
 const rowTop=await rel2.locator('[data-intermodal-price-row]').first().locator('[name$="[load_equipment_code]"],[name$="[load_quantity]"],[name$="[pallets_per_shipment]"],[name$="[transit_time]"]').evaluateAll(e=>e.map(x=>Math.round(x.getBoundingClientRect().top)));
 assert.equal(new Set(rowTop).size,1,'Lademittel, Anzahl, Paletten und Laufzeit in einer Zeile');
 res=await save();
 assert.ok(res.data,'Speichern ohne Terminals: '+JSON.stringify(res.error||''));
 const r2=res.data.ftl_relations[0];
 assert.deepEqual([r2.from_terminal_id,r2.to_terminal_id,r2.prices[0].load_equipment_code,r2.prices[0].load_equipment_label],['','','IM_SATTEL','Sattelauflieger kranbar'],'Gespeichert: ohne Terminals, Lademittel je Preis');
 assert.ok(res.pdf.includes('>Fahrzeug</th>')&&res.pdf.includes('>Sattelauflieger kranbar</td>'),'PDF: Spalte Fahrzeug aus Preiszeile');
 await terminal('from').selectOption('1');await terminal('to').selectOption('1');
 assert.match(String((await save()).error||''),/zwei unterschiedliche/,'Gleiche Terminals weiterhin abgelehnt');
 await terminal('from').selectOption('');await terminal('to').selectOption('');
 await layout('detail').check();
 assert.equal(await terminal('from').evaluate(el=>el.required),false,'Zurück auf Detail: Terminals weiter ohne Pflicht');
 res=await save();assert.ok(res.data,'Direkt/Detail ohne Terminals speicherbar: '+JSON.stringify(res.error||''));
 assert.ok(res.pdf.includes('>Ladeeinheit</th>')&&res.pdf.includes('Sattelauflieger kranbar</td>'),'Detail-PDF: Ladeeinheit aus Preiszeile');
 await variant('neutral').check();
 assert.equal(await terminal('from').evaluate(el=>el.required),true,'Neutral: Terminals Pflicht');
 assert.match(String((await save()).error||''),/zwei unterschiedliche|Lademittel/,'Neutral: Server verlangt Terminals/Lademittel');
 await variant('direct').check();
 await layout('table').check();
 for(const w of [1440,390]){
  await page.setViewportSize({width:w,height:1000});
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false,w+': kein Überlauf (Preis-Lademittel)');
  await rel2.locator('[data-intermodal-terminal-fields]').screenshot({path:path.join(evidence,'terminals-optional-'+w+'.png')});
  await rel2.locator('[data-intermodal-price-row]').first().screenshot({path:path.join(evidence,'preis-lademittel-'+w+'.png')});
 }
 // Köpfe „Preise“ und „Enthaltene Leistungen“ hellblau wie die Fokusfläche (Nutzerauftrag 27.11.2026).
 const heads=await rel2.locator('.w-intermodal-relation__docked-heading').evaluateAll(e=>e.map(x=>[x.textContent.trim().split(/\s/)[0],getComputedStyle(x).backgroundColor]));
 const focusBg=await rel2.locator('.w-intermodal-relation__fixed-side').evaluate(x=>getComputedStyle(x).backgroundColor);
 assert.deepEqual(heads.map(h=>h[0]),['Preise','Enthaltene'],'Beide Köpfe vorhanden');
 assert.ok(heads.every(h=>h[1]===focusBg)&&focusBg!=='rgba(0, 0, 0, 0)','Köpfe im Hellblau der Fokusfläche: '+JSON.stringify(heads)+' '+focusBg);
 for(const w of [1440,390]){
  await page.setViewportSize({width:w,height:1000});
  await rel2.locator('[data-intermodal-prices] .w-intermodal-relation__docked-heading').screenshot({path:path.join(evidence,'kopf-preise-'+w+'.png')});
  await rel2.locator('.w-intermodal-relation__docked-heading').nth(1).screenshot({path:path.join(evidence,'kopf-leistungen-'+w+'.png')});
 }
 // Abwechselnd weiß/grau, nach sichtbarer Zwischenzeile neu ab weiß; Duplizieren direkt darunter (Nutzeraufträge 27.11.2026).
 await page.setViewportSize({width:1440,height:1100});
 await page.goto('http://intermodal.test/fixture');
 const rel3=page.locator('[data-intermodal-relation]').first();
 const prices=rel3.locator('[data-intermodal-price-row]');
 for(let i=0;i<3;i++){await rel3.locator('[data-intermodal-add-price]').click();await prices.nth(i).locator('[name$="[price]"]').fill(String(100+i));await prices.nth(i).locator('[name$="[weight]"]').fill('Gewicht '+i);}
 const bg=()=>prices.evaluateAll(e=>e.map(x=>x.classList.contains('w-intermodal-price--alt')?'grau':'weiß'));
 await page.mouse.move(0,0);
 assert.deepEqual(await bg(),['weiß','grau','weiß'],'Detail: abwechselnd');
 const greyColor=await prices.nth(1).evaluate(x=>getComputedStyle(x).backgroundColor),whiteColor=await prices.nth(0).evaluate(x=>getComputedStyle(x).backgroundColor);
 assert.notEqual(greyColor,whiteColor,'Grau sichtbar verschieden von weiß');
 await layout('table').check();
 await rel3.locator('[data-intermodal-add-separator]').click();
 await rel3.locator('[data-intermodal-add-price]').click();await prices.nth(3).locator('[name$="[price]"]').fill('103');await prices.nth(3).locator('[name$="[weight]"]').fill('Gewicht 3');
 assert.deepEqual(await bg(),['weiß','grau','weiß','weiß'],'Tabelle: nach Zwischenzeile neu ab weiß');
 await layout('detail').check();
 assert.deepEqual(await bg(),['weiß','grau','weiß','grau'],'Detail: Zwischenzeile unsichtbar, Wechsel läuft durch');
 await layout('table').check();
 // Duplizieren der zweiten Zeile mit allen Werten.
 await prices.nth(1).locator('[name$="[weight]"]').fill('bis 24 t');
 await prices.nth(1).locator('[name$="[load_state]"]').selectOption('loaded');
 await prices.nth(1).locator('[name$="[load_equipment_code]"]').selectOption('IM_SATTEL');
 await prices.nth(1).locator('[name$="[recipient_name]"]').fill('Maes');
 await prices.nth(1).locator('[name$="[recipient_country]"]').evaluate(s=>{s.value='DE';s.dispatchEvent(new Event('change',{bubbles:true}));});
 await prices.nth(1).locator('[name$="[pallets_per_shipment]"]').fill('26');
 assert.equal(await prices.nth(1).locator('.w-country-combobox input').first().inputValue(),'Deutschland (DE)','Quelle: Land gesetzt');
 await prices.nth(1).locator('[data-intermodal-duplicate-price]').click();
 assert.equal(await prices.count(),5,'Eine Kopie mehr');
 const vals=i=>prices.nth(i).locator('input[name]:not([type=hidden]),select[name]').evaluateAll(e=>e.map(x=>x.name.replace(/^.*\]\[/,'').replace(']','')+'='+x.value));
 assert.deepEqual(await vals(2),await vals(1),'Kopie direkt darunter mit allen Werten');
 assert.notEqual(await prices.nth(2).locator('[name$="[price]"]').getAttribute('name'),await prices.nth(1).locator('[name$="[price]"]').getAttribute('name'),'Kopie mit eigenem Feldnamen');
 assert.equal(await page.evaluate(()=>document.activeElement&&/\[weight\]$/.test(document.activeElement.name)),true,'Fokus auf Gewicht der Kopie');
 assert.equal(await prices.nth(2).locator('.w-country-combobox input').first().inputValue(),'Deutschland (DE)','Länderauswahl der Kopie zeigt Deutschland');
 assert.deepEqual(await bg(),['weiß','grau','weiß','grau','weiß'],'Wechsel nach Duplizieren neu berechnet');
 // Zeilennummer durchgehend je Relation, Zwischenzeile zählt nicht (Nutzerauftrag 27.11.2026).
 const nums=()=>prices.locator('[data-intermodal-price-number]').allTextContents();
 assert.deepEqual(await nums(),['1','2','3','4','5'],'Nummern nach Duplizieren und über Zwischenzeile durchgehend');
 const pos=await prices.nth(0).evaluate(x=>{const n=x.querySelector('[data-intermodal-price-number]').getBoundingClientRect(),i=x.querySelector('input').getBoundingClientRect();return [n.right<=i.left,Math.abs((n.top+n.height/2)-(i.top+i.height/2))<=3];});
 assert.deepEqual(pos,[true,true],'Desktop: Nummer links neben den Feldern, auf Höhe der ersten Feldzeile');
 // Graue 4-px-Linie links bündig unter der Kopflinie (Nutzerauftrag 28.11.2026).
 const line=await rel3.evaluate(r=>{const h=r.querySelector('[data-intermodal-prices] .w-intermodal-relation__docked-heading'),p=r.querySelector('[data-intermodal-price-row]'),hs=getComputedStyle(h),ps=getComputedStyle(p);return {hx:Math.round(h.getBoundingClientRect().left),px:Math.round(p.getBoundingClientRect().left),hw:hs.borderLeftWidth,pw:ps.borderLeftWidth,pc:ps.borderLeftColor,ph:Math.round(p.getBoundingClientRect().height)};});
 assert.deepEqual([line.px,line.pw,line.pc],[line.hx,line.hw,'rgb(195, 202, 211)'],'Preiszeile: graue Linie gleicher Breite und Position wie die Kopflinie '+JSON.stringify(line));
 assert.equal(await prices.nth(1).evaluate(x=>getComputedStyle(x).borderLeftColor),'rgb(152, 162, 179)','Graue Zeile: dunklere Linie');
 res=await save();
 assert.match(String(res.error||''),/nur einmal/,'Unveränderte Kopie: bestehende Eindeutigkeitsmeldung');
 await prices.nth(2).locator('[name$="[weight]"]').fill('bis 26 t');
 res=await save();
 assert.ok(res.data,'Geänderte Kopie speicherbar: '+JSON.stringify(res.error||''));
 const p=res.data.ftl_relations[0].prices;
 assert.deepEqual([p[1].weight,p[2].weight,p[2].load_equipment_code,p[2].recipient_country,p[2].pallets_per_shipment],['bis 24 t','bis 26 t','IM_SATTEL','DE','26'],'Kopie an Position 3 gespeichert');
 // Höchstzahl 12: Duplizieren gesperrt.
 while(await prices.count()<12){await rel3.locator('[data-intermodal-add-price]').click();}
 assert.equal(await prices.first().locator('[data-intermodal-duplicate-price]').isDisabled(),true,'Bei 12 Preisen gesperrt');
 await prices.last().locator('[data-intermodal-remove-row]').click();
 assert.deepEqual(await nums(),Array.from({length:11},(_,i)=>String(i+1)),'Nummern nach Entfernen lückenlos');
 assert.equal(await prices.first().locator('[data-intermodal-duplicate-price]').isDisabled(),false,'Unter 12 wieder aktiv');
 for(const w of [1440,1000,390]){
  await page.setViewportSize({width:w,height:1000});
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false,w+': kein Überlauf (Duplizieren)');
  await page.mouse.move(0,0);
  await rel3.locator('[data-intermodal-price-rows]').screenshot({path:path.join(evidence,'preise-wechsel-duplizieren-'+w+'.png')});
 }
 assert.deepEqual(errors,[],'Keine Skriptfehler');
 console.log('intermodal fixed side both browser tests passed');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1);});
