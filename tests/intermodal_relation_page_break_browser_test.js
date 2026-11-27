'use strict';
/* Seitenumbruch je Relation im Intermodal-Baustein (Nutzerentscheidung 10.11.2026): Auswahlfeld oben im
   Relationsinhalt, Standard „Kein Umbruch“, neue und duplizierte Relationen, Speichern im Rundlauf mit
   PDF-Marker, Desktop/Mobil ohne Überlauf.
   Aufruf: NODE_PATH=<Playwright>/node_modules node tests/intermodal_relation_page_break_browser_test.js */
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
const fixture=path.join(__dirname,'support/intermodal_relation_page.php');
const out=process.env.INTERMODAL_EVIDENCE||path.join(require('node:os').tmpdir(),'weconnect-intermodal-page-break');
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
 const select=first.locator('[name$="[relation_page_break]"]');
 assert.equal(await select.inputValue(),'none','Standard „Kein Umbruch“');
 assert.deepEqual(await select.locator('option').allTextContents(),['Kein Umbruch','Vor der Relation','Nach der Relation','Vor und nach der Relation']);
 assert.equal(await first.locator('summary [name$="[relation_page_break]"]').count(),0,'Nicht im Akkordeonkopf');
 const label=await first.locator('label[for$="-page-break"]');
 assert.equal((await label.textContent()).trim(),'Seitenumbruch im PDF');
 assert.equal(await select.evaluate(el=>el.id===document.querySelector('label[for="'+el.id+'"]')?.htmlFor),true,'Label verknüpft');
 // Oben im Inhalt: vor dem Terminalpaar, mit Abstand zum Terminalpaar.
 const boxes=await first.evaluate(el=>{const s=el.querySelector('[name$="[relation_page_break]"]').getBoundingClientRect(),r=el.querySelector('.w-intermodal-relation__route').getBoundingClientRect(),b=el.querySelector('.wc-accordion__body').getBoundingClientRect();return {s:s.top,sb:s.bottom,r:r.top,b:b.top,sw:s.width,bw:b.width};});
 assert.ok(boxes.sb<boxes.r && boxes.s-boxes.b<60,'Feld oben im Inhalt vor dem Terminalpaar '+JSON.stringify(boxes));
 assert.ok(boxes.sw<boxes.bw*0.5,'Feld kompakt (Drittelbreite) auf Desktop');

 await first.locator('.w-intermodal-relation__equipment [name$="[load_equipment_code]"]').selectOption('IM_SATTEL');
 await first.locator('[name$="[from_terminal_id]"]').selectOption('1');
 await first.locator('[name$="[to_terminal_id]"]').selectOption('2');
 await first.locator('[data-intermodal-add-price]').click();
 await first.locator('[data-intermodal-price-row] [name$="[price]"]').fill('1.000,00');
 await select.selectOption('after');
 // Neue Relation startet mit „Kein Umbruch“; Duplikat übernimmt die Auswahl.
 await page.locator('.js-spot-ftl-add-relation').click();
 const second=rel().nth(1);
 await second.locator('.w-editorjs-holder').nth(1).waitFor();
 assert.equal(await second.locator('[name$="[relation_page_break]"]').inputValue(),'none','Neue Relation ohne Umbruch');
 await second.locator('.w-intermodal-relation__equipment [name$="[load_equipment_code]"]').selectOption('IM_C45');
 await second.locator('[name$="[from_terminal_id]"]').selectOption('2');
 await second.locator('[name$="[to_terminal_id]"]').selectOption('1');
 await second.locator('[data-intermodal-add-price]').click();
 await second.locator('[data-intermodal-price-row] [name$="[price]"]').fill('500');
 await second.locator('[name$="[relation_page_break]"]').selectOption('before');
 await second.locator('[data-intermodal-duplicate-relation]').click();
 await rel().nth(2).locator('.w-editorjs-holder').nth(1).waitFor();
 assert.equal(await rel().nth(2).locator('[name$="[relation_page_break]"]').inputValue(),'before','Duplikat übernimmt die Auswahl');
 const ids=await page.evaluate(()=>[...document.querySelectorAll('[id]')].map(e=>e.id));assert.equal(new Set(ids).size,ids.length,'IDs eindeutig');

 for(const [w,h] of [[1440,1100],[390,900]]){
  await page.setViewportSize({width:w,height:h});
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,w+' px ohne horizontalen Überlauf');
  await second.scrollIntoViewIfNeeded();
  await second.screenshot({path:path.join(out,'intermodal-relation-page-break-'+w+'.png'),animations:'disabled'});
 }
 await page.setViewportSize({width:1440,height:1100});
 await page.getByRole('button',{name:'Baustein speichern'}).click();await page.waitForURL('**/save');
 assert.ok(result&&!result.error,result&&result.error);
 assert.deepEqual(result.data.ftl_relations.map(r=>r.relation_page_break),['after','before','before'],'Gespeicherte Auswahl je Relation');
 // Nach 1 und vor 2 teilen sich einen Umbruch; vor 3 folgt ein zweiter.
 assert.equal(result.pdf.split('<!--WENZEL_PDF_PAGEBREAK-->').length-1,2,'PDF-Umbrüche im Rundlauf');
 assert.deepEqual(errors,[],'Keine JavaScript-Fehler');
 console.log('intermodal relation page break browser test passed');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1);});
