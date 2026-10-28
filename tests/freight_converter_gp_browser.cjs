const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'@playwright/test');
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const XLSX=require('../public/vendor/freight-converter/xlsx-0.20.3.min.js');
const base=process.env.CONVERTER_TEST_URL||'http://127.0.0.1:8099/system/tools/freight-converter';
const output=process.env.CONVERTER_TEST_OUTPUT||process.cwd();
(async()=>{
 const browser=await chromium.launch({headless:true,channel:'chrome'});
 try {
 const context=await browser.newContext({viewport:{width:1440,height:1000}}),page=await context.newPage(),errors=[];
 page.on('pageerror',e=>errors.push(e.message));page.on('dialog',d=>d.accept());
 const detail=base+'/templates?id=umicore-bleidispo';
 await page.goto(detail+'&actor=7');
 const gp=page.locator('#template-auftraggeberGp');if(await gp.inputValue()!=='400056'){await page.getByRole('button',{name:'Ausgangswerte wiederherstellen',exact:true}).click();await page.waitForURL('**&saved=1');}assert.equal(await gp.inputValue(),'400056');
 assert.equal(await page.locator('.wc-page-header__back').count(),1);
 const payer=await page.locator('#template-customer-search').boundingBox(),number=await gp.boundingBox();
 assert.equal(payer.y,number.y);assert.equal(payer.height,number.height);
 await page.screenshot({path:path.join(output,'umicore-gp-desktop.png'),fullPage:true});
 await gp.fill('12');await page.getByRole('button',{name:'Vorlage speichern',exact:true}).click();
 assert.equal(await gp.getAttribute('aria-invalid'),'true');assert.equal(await gp.evaluate(e=>e===document.activeElement),true);
 const values=await page.locator('form[data-freight-template-form]').evaluate(f=>Object.fromEntries(new FormData(f)));
 const response=await context.request.post(detail,{form:{...values,'values[auftraggeberGp]':'x400056'}});assert.equal(response.status(),422);
 await page.setViewportSize({width:390,height:844});assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth),390);
 await page.screenshot({path:path.join(output,'umicore-gp-error-mobile.png'),fullPage:true});
 await gp.fill('004567');assert.equal(await gp.getAttribute('aria-invalid'),'false');
 await page.getByRole('button',{name:'Vorlage speichern',exact:true}).click();await page.waitForURL('**&saved=1');await page.reload();assert.equal(await gp.inputValue(),'004567');
 assert((await gp.boundingBox()).y<(await page.locator('#template-customer-search').boundingBox()).y);
 await page.screenshot({path:path.join(output,'umicore-gp-mobile.png'),fullPage:true});
 const wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,XLSX.utils.aoa_to_sheet([['UMICORE'],['28.09.','05.','x','114/100'],['29.09.','06.','x','114/110']]),'PbDispo102026');const buffer=XLSX.write(wb,{type:'buffer',bookType:'xlsx'});
 async function importFile(){await page.goto(base);await page.waitForFunction(()=>document.querySelector('[data-freight-converter]').dataset.databaseReady==='true');await page.locator('#file').setInputFiles({name:'synthetic-umicore.xlsx',mimeType:'application/octet-stream',buffer:Buffer.from(buffer)});await page.waitForFunction(()=>document.querySelector('#rowcount').textContent==='2');}
 await page.setViewportSize({width:1440,height:1000});await importFile();assert.match(await page.locator('#files .tplname').innerText(),/Umicore/);
 assert.equal(await page.locator('#preview td[data-of="a12"]').first().innerText(),'004567');assert.match(await page.locator('#preview td[data-of="a12"]').first().getAttribute('title'),/Vorlagenwert/);
 await page.locator('#csvformat').selectOption('import');await page.locator('#nurneu').uncheck();const download=page.waitForEvent('download');await page.locator('#download').click();const csv=fs.readFileSync(await(await download).path(),'utf8');const book=XLSX.read(csv,{type:'string',raw:true}),rows=XLSX.utils.sheet_to_json(book.Sheets[book.SheetNames[0]],{header:1});assert.equal(rows[0].length,18);assert.equal(rows[1][6],'004567');
 await page.goto(detail);await gp.fill('');await page.getByRole('button',{name:'Vorlage speichern',exact:true}).click();await page.waitForURL('**&saved=1');await importFile();assert.equal(await page.locator('#preview td[data-of="a12"]').first().innerText(),'Umicore NV');assert.equal(await page.locator('#preview td[data-of="a12"]').first().getAttribute('aria-invalid'),'true');
 await page.goto(detail);await page.getByRole('button',{name:'Ausgangswerte wiederherstellen',exact:true}).click();await page.waitForURL('**&saved=1');assert.equal(await gp.inputValue(),'400056');
 const reader=await browser.newContext();const read=await reader.newPage();await read.goto(detail+'&actor=8');assert.equal(await read.locator('#template-auftraggeberGp').inputValue(),'400056');assert.notEqual(await read.locator('#template-auftraggeberGp').getAttribute('readonly'),null);assert.equal(await read.getByRole('button',{name:'Vorlage speichern',exact:true}).count(),0);
 assert.deepEqual(errors,[]);console.log('Template GP browser: OK — desktop/mobile alignment, validation/focus, DB save/reload, leading zeroes in real Umicore XLSX → preview → CSV, empty value, reset, read-only');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
