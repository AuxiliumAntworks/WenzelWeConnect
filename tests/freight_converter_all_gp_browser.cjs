const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'@playwright/test');
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const XLSX=require('../public/vendor/freight-converter/xlsx-0.20.3.min.js');
const templates=require('../app/Resources/freight-converter/templates.json').filter(t=>!t.test);
const base=process.env.CONVERTER_TEST_URL||'http://127.0.0.1:8099/system/tools/freight-converter';
const output=process.env.CONVERTER_TEST_OUTPUT||process.cwd();
(async()=>{
 const browser=await chromium.launch({headless:true,channel:'chrome'});
 try {
 const context=await browser.newContext({viewport:{width:1440,height:1000}}),page=await context.newPage(),errors=[];
 page.on('pageerror',e=>errors.push(e.message));page.on('dialog',d=>d.accept());
 await page.goto(base+'/templates?actor=7');
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:1000});
  for(const t of templates){
   await page.goto(base+'/templates?id='+t.id);const gp=page.locator('#template-auftraggeberGp');
   assert.equal(await gp.count(),1,t.id);assert.equal(await gp.inputValue(),t.auftraggeberGp,t.id+' default');
   assert.equal(await page.locator('.wc-page-header__back').count(),1);assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth),width,t.id+' overflow');
   const boxes=await page.locator('form .freight-template-grid .wc-field:not(.freight-template-wide) input:not([type="hidden"])').evaluateAll(es=>es.map(e=>({y:e.getBoundingClientRect().y,h:e.getBoundingClientRect().height})));
   for(let i=1;i<boxes.length;i++)if(width===390)assert(boxes[i].y>boxes[i-1].y,t.id);else if(i%2)assert.deepEqual(boxes[i],boxes[i-1],t.id+' paired inputs');
   if(['zellstoff-poels','transportex-ladeauftrag','transporeon','pengg-excel','allgemein-excel'].includes(t.id))await page.screenshot({path:path.join(output,'all-gp-'+t.id+'-'+width+'.png'),fullPage:true});
  }
 }
 // Real Excel pipeline for a template without a fixed source payer.
 const detail=base+'/templates?id=allgemein-excel';await page.goto(detail);await page.locator('#template-auftraggeberGp').fill('009876');
 await page.getByRole('button',{name:'Vorlage speichern',exact:true}).click();await page.waitForURL('**&saved=1');await page.reload();assert.equal(await page.locator('#template-auftraggeberGp').inputValue(),'009876');
 const wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,XLSX.utils.aoa_to_sheet([['Absender Firma','Absender Adresse','Absender PLZ','Absender Ort','Empfänger Firma','Empfänger Adresse','Empfänger PLZ','Empfänger Ort','Ladedatum','Zustelldatum','Gewicht','Auftraggeber'],['Test GmbH','Teststraße 1','8402','Werndorf','Ziel GmbH','Zielstraße 2','8010','Graz','27.10.2026','28.10.2026',1000,'Neuer Kunde']]),'Test');
 const bytes=Buffer.from(XLSX.write(wb,{type:'buffer',bookType:'xlsx'}));
 await page.goto(base);await page.waitForFunction(()=>document.querySelector('[data-freight-converter]').dataset.databaseReady==='true');
 await page.locator('#file').setInputFiles({name:'all-gp-general.xlsx',mimeType:'application/octet-stream',buffer:bytes});await page.locator('#files .ftpl').selectOption('allgemein-excel');await page.waitForFunction(()=>document.querySelector('#rowcount').textContent==='1');assert.equal(await page.locator('#preview td[data-of="a12"]').innerText(),'009876');
 await page.locator('#nurneu').uncheck();
 for(const format of ['import','voll']){
  await page.locator('#csvformat').selectOption(format);const download=page.waitForEvent('download');await page.locator('#download').click();const csv=fs.readFileSync(await(await download).path(),'utf8');const wb=XLSX.read(csv,{type:'string',raw:true}),rows=XLSX.utils.sheet_to_json(wb.Sheets[wb.SheetNames[0]],{header:1});assert.equal(rows[0].length,format==='import'?18:26);assert.equal(rows[1][format==='import'?6:12],'009876');
 }
 await page.goto(detail);await page.getByRole('button',{name:'Ausgangswerte wiederherstellen',exact:true}).click();await page.waitForURL('**&saved=1');assert.equal(await page.locator('#template-auftraggeberGp').inputValue(),'');
 const readContext=await browser.newContext(),reader=await readContext.newPage();await reader.goto(detail+'&actor=8');assert.notEqual(await reader.locator('#template-auftraggeberGp').getAttribute('readonly'),null);assert.equal(await reader.getByRole('button',{name:'Vorlage speichern',exact:true}).count(),0);
 assert.deepEqual(errors,[]);console.log('All GP browser: OK — all 23 fields/defaults on desktop/mobile, aligned inputs, single header back, no overflow, general XLSX → stored GP → 18/26 CSV with leading zeroes, reset, read-only');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
