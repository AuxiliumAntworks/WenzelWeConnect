'use strict';
/* Intermodal-Relation, Nutzerauftrag 10.11.2026: „Fixplatz im PDF“ in der Titelzeile „Preise“ (alle Geräte) und
   seit 26.11.2026 daneben „Lademitteltausch im PDF“; mobil stehen beide untereinander unter dem Titel (Nutzerentscheidung 26.11.2026),
   „Merkmale im PDF“ in eigener Zeile unter den Merkmal-Checkboxen. Vorbelegung Merkmale: Direkt ein, Neutral aus,
   Wechsel auf Neutral schaltet aus. Fixplatz aus + Preis „mit Fixplatz“: ohne Sperre speicherbar (Nutzerentscheidung 10.11.2026).
   Aufruf: NODE_PATH=<Playwright>/node_modules node tests/intermodal_pdf_toggles_browser_test.js */
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
const fixture=path.join(__dirname,'support/intermodal_relation_page.php');
const out=process.env.INTERMODAL_EVIDENCE||path.join(require('node:os').tmpdir(),'weconnect-intermodal-relation');
fs.mkdirSync(out,{recursive:true});
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});try{
 const page=await browser.newPage({viewport:{width:1440,height:1100}}),errors=[];page.on('pageerror',e=>errors.push(e.message));
 let result=null,posts=0;
 await page.route('**/*',route=>{const r=route.request(),u=new URL(r.url());
  if(u.pathname==='/save'){posts++;result=JSON.parse(execFileSync('php',[fixture,'save'],{input:r.postData()}));return route.fulfill({contentType:'text/html',body:'Gespeichert'});}
  if(u.pathname==='/fixture')return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[fixture,'form',u.searchParams.get('variant')||''])});
  const file=path.join(__dirname,'../public',u.pathname);
  return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
 });
 const rel=()=>page.locator('[data-intermodal-relation]');

 // Direkt: beide Schalter ein; Lage im Formular.
 await page.goto('http://intermodal.test/fixture');
 const first=rel().first();
 const fixed=first.locator('[data-intermodal-pdf-fixed-slot]'),features=first.locator('[data-intermodal-pdf-features]');
 assert.equal(await fixed.isChecked(),true,'Fixplatz im PDF: Standard ein');
 assert.equal(await features.isChecked(),true,'Direkt: Merkmale im PDF ein');
 const layout=async()=>page.evaluate(()=>{const r=document.querySelector('[data-intermodal-relation]');const b=e=>e.getBoundingClientRect();
  const head=r.querySelector('[data-intermodal-prices] .wc-table-heading'),title=head.querySelector('.wc-table-heading__title'),check=r.querySelector('[data-intermodal-pdf-fixed-slot]').closest('label'),exchange=r.querySelector('[data-intermodal-pdf-pallet-exchange]').closest('label');
  const flags=r.querySelectorAll('.w-intermodal-relation__flags'),pdf=r.querySelector('[data-intermodal-pdf-features]').closest('label');
  return {inHead:head.contains(check)&&head.contains(exchange),exchangeH:b(exchange).height,exchangeRight:b(exchange).left>=b(check).right-1&&Math.abs(b(exchange).top-b(check).top)<=2,stacked:b(check).top>=b(title).bottom-1&&b(exchange).top>=b(check).bottom-1&&Math.abs(b(exchange).left-b(check).left)<=1,sameLine:Math.abs((b(title).top+b(title).height/2)-(b(check).top+b(check).height/2))<=12,right:b(check).right<=b(head).right+1&&b(check).left>b(title).right,
   checkH:b(check).height,below:b(pdf).top>=b(flags[0]).bottom-1,flagsCount:flags.length,overflow:document.documentElement.scrollWidth>innerWidth};});
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:1000});
  const l=await layout();
  assert.ok(l.inHead&&l.checkH>=44&&l.exchangeH>=44&&l.below&&l.flagsCount===2&&!l.overflow,width+': '+JSON.stringify(l));
  if(width===1440)assert.ok(l.sameLine&&l.right&&l.exchangeRight,'Desktop: beide Checkboxen rechts auf Höhe des Titels '+JSON.stringify(l));
  else assert.ok(l.stacked,'Mobil: beide Checkboxen untereinander unter dem Titel '+JSON.stringify(l));
  assert.equal(await fixed.isVisible(),true,width+': Fixplatz-Checkbox sichtbar');
  await first.locator('[data-intermodal-prices]').scrollIntoViewIfNeeded();
  await page.screenshot({path:path.join(out,'intermodal-pdf-toggles-'+width+'.png'),fullPage:true,animations:'disabled'});
 }
 await page.setViewportSize({width:1440,height:1100});

 // Variante Neutral schaltet Merkmale aus; neue Relation im Neutral-Baustein startet aus.
 await page.locator('[data-intermodal-variant-choice][value=neutral]').check();
 assert.equal(await features.isChecked(),false,'Wechsel auf Neutral: Merkmale aus');
 assert.equal(await fixed.isChecked(),true,'Fixplatz unberührt');
 await page.locator('.js-spot-ftl-add-relation').click();
 assert.equal(await rel().nth(1).locator('[data-intermodal-pdf-features]').isChecked(),false,'Neue Relation (Neutral): Merkmale aus');
 await rel().nth(1).locator('.js-spot-ftl-remove-relation').click();
 await page.locator('[data-intermodal-variant-choice][value=direct]').check();
 await page.locator('.js-spot-ftl-add-relation').click();
 assert.equal(await rel().nth(1).locator('[data-intermodal-pdf-features]').isChecked(),true,'Neue Relation (Direkt): Merkmale ein');
 await rel().nth(1).locator('.js-spot-ftl-remove-relation').click();

 // Fixplatz aus + Preis „mit Fixplatz“: keine Sperre, kein Feldfehler (Nutzerentscheidung 10.11.2026).
 await first.locator('.w-intermodal-relation__equipment [name$="[load_equipment_code]"]').selectOption('IM_SATTEL');
 await first.locator('[name$="[from_terminal_id]"]').selectOption('1');
 await first.locator('[name$="[to_terminal_id]"]').selectOption('2');
 await first.locator('[data-intermodal-add-price]').click();
 const row=first.locator('[data-intermodal-price-row]').first();
 await fixed.uncheck();
 const select=row.locator('[name$="[fixed_slot]"]');
 await select.selectOption('1');
 await row.locator('[name$="[load_state]"]').selectOption('loaded');
 await row.locator('[name$="[price]"]').fill('1.000,00');
 assert.equal(await select.getAttribute('aria-invalid'),null,'Kein Feldfehler');
 assert.equal(await select.evaluate(e=>e.validationMessage),'','Keine Validierungsmeldung');
 assert.equal(await fixed.isChecked(),false,'Schalter bleibt aus');
 assert.equal(await first.locator('[data-intermodal-fixed-slots]').isVisible(),true,'Fixplätze je Werktag im Formular sichtbar');
 await page.screenshot({path:path.join(out,'intermodal-pdf-fixed-slot-off-with-fixed.png'),fullPage:false,animations:'disabled'});

 // Speichern: Fixplatz aus, Merkmale aus (Direkt) → PDF ohne Spalte Fixplatz und ohne Zeile Merkmale.
 await features.uncheck();
 await page.getByRole('button',{name:'Baustein speichern'}).click();await page.waitForURL('**/save');
 assert.ok(result&&!result.error,result&&result.error);
 const a=result.data.ftl_relations[0];
 assert.equal(a.pdf_fixed_slot,'0');assert.equal(a.pdf_features,'0');assert.equal(a.prices[0].fixed_slot,'1','„mit Fixplatz“ gespeichert');
 assert.ok(!result.pdf.includes('Fixplatz')&&!result.pdf.includes('>Merkmale<')&&!result.pdf.includes('Zustellung B2'),'PDF ohne Fixplatz und Merkmale');
 assert.ok(result.pdf.includes('€ 1.000,00'),'Preis bleibt');
 assert.deepEqual(errors,[]);
 console.log('intermodal pdf toggles browser test passed ('+out+')');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1);});
