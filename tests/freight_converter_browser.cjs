const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'@playwright/test');
const fs=require('node:fs');const assert=require('node:assert/strict');const path=require('node:path');
const XLSX=require('../public/vendor/freight-converter/xlsx-0.20.3.min.js');
const base=process.env.CONVERTER_TEST_URL||'http://127.0.0.1:8099/system/tools/freight-converter';
const output=process.env.CONVERTER_TEST_OUTPUT||process.cwd();
function pdf(lines){
 const content='BT /F1 10 Tf 40 800 Td '+lines.map((s,i)=>(i?'0 -22 Td ':'')+'('+s.replace(/[()\\]/g,'\\$&')+') Tj').join('\n')+' ET';
 const objects=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [3 0 R] /Count 1 >>','<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>','<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>','<< /Length '+Buffer.byteLength(content)+' >>\nstream\n'+content+'\nendstream'];
 let text='%PDF-1.4\n',offsets=[0];objects.forEach((o,i)=>{offsets.push(Buffer.byteLength(text));text+=(i+1)+' 0 obj\n'+o+'\nendobj\n'});const start=Buffer.byteLength(text);text+='xref\n0 6\n0000000000 65535 f \n'+offsets.slice(1).map(o=>String(o).padStart(10,'0')+' 00000 n \n').join('')+'trailer << /Size 6 /Root 1 0 R >>\nstartxref\n'+start+'\n%%EOF';return Buffer.from(text);
}
const headers=['Absender Firma','Absender Adresse','Absender PLZ','Absender Ort','Empfänger Firma','Empfänger Adresse','Empfänger PLZ','Empfänger Ort','Ladedatum','Zustelldatum','Gewicht','Auftraggeber','Frachtzahlerreferenz'];
const values=['Muster <img src=x onerror=alert(1)> GmbH','Teststraße 1','8402','Werndorf','Empfänger mit einem sehr langen Firmennamen & Partner GmbH','Zielstraße 5','8010','Graz','27.10.2026','28.10.2026',1234,'999999','QA-20261027'];
const wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,XLSX.utils.aoa_to_sheet([headers,values]),'Aufträge');
const bytes=XLSX.write(wb,{bookType:'xlsx',type:'buffer'});
const pdfBytes=pdf(['WENZEL KONVERTER TESTFORMULAR','Testfall 1.1 - Pruefung','Absender: Muster GmbH','Absender-Adresse: Teststrasse 1 AT-8402 Werndorf','Empfaenger: Empfaenger GmbH','Ladedatum: 14.10.2026','Zustelldatum: 15.10.2026','Gewicht: 1234','Frachtzahlerreferenz: PDF-12345']);
(async()=>{
 const browser=await chromium.launch({headless:true,channel:'chrome'});
 const context=await browser.newContext({viewport:{width:1440,height:1000},acceptDownloads:true});
 const page=await context.newPage();const errors=[],requests=[],external=[];page.on('request',r=>{if(!r.url().startsWith('http://127.0.0.1:8099')&&!r.url().startsWith('data:')&&!r.url().startsWith('blob:'))external.push(r.url())});
 page.on('pageerror',e=>errors.push(e.message));page.on('request',r=>{if(r.method()!=='GET')requests.push(r.method()+' '+r.url())});
 page.on('dialog',async d=>{await d.accept(d.type()==='prompt'?'QA':undefined)});
 async function ready(){await page.goto(base);await page.waitForSelector('#preview tbody tr');await page.waitForFunction(()=>document.querySelector('[data-freight-converter]').dataset.databaseReady==='true');await page.evaluate(()=>document.fonts.ready);await page.waitForTimeout(600)}
 async function shot(name){await page.evaluate(()=>scrollTo(0,0));await page.waitForTimeout(500);await page.screenshot({path:path.join(output,name+'.png'),fullPage:true,animations:'disabled'})}
 async function upload(name,buffer,count=1){await page.locator('#file').setInputFiles({name,mimeType:'application/octet-stream',buffer:Buffer.from(buffer)});await page.waitForFunction(n=>document.querySelectorAll('#files .frow').length===n,count);await page.waitForFunction(()=>document.querySelector('[data-freight-converter]').getAttribute('aria-busy')==='false');}
 async function choose(){const select=page.locator('#files .ftpl');if(await select.count())await select.last().selectOption('allgemein-excel');await page.waitForFunction(()=>Number(document.querySelector('#rowcount').textContent)>0)}
 await ready();await page.reload();await page.waitForFunction(()=>document.querySelector('[data-freight-converter]').dataset.databaseReady==='true');assert.match(await page.locator('script[type=module][src*=freight-converter]').getAttribute('src'),/\?v=[a-f0-9]{64}$/);assert.match(await page.locator('link[href*=freight-converter]').getAttribute('href'),/\?v=[a-f0-9]{64}$/);assert.equal(await page.locator('.wc-nav-panel--tools a[href="/system/tools/freight-converter"]').count(),2);assert.equal(await page.locator('[data-mobile-nav-group=tools] a[href="/system/tools/freight-converter"]').count(),2);await shot('desktop-empty');assert.equal(await page.locator('h1').count(),1);assert.equal(await page.locator('.wc-page-header__back').count(),1);
 await upload('Aufträge.xlsx',bytes);await choose();assert.equal(await page.locator('#rowcount').innerText(),'1');
 assert.equal(await page.locator('#preview img').count(),0,'cell strings cannot inject markup');
 
 const edit=page.locator('#preview td[data-of="a13"]');await edit.fill('31.02.2026');await edit.press('Tab');
 assert.equal(await page.locator('#preview td[data-of="a13"]').getAttribute('aria-invalid'),'true');
 await page.locator('#preview td[data-of="a13"]').fill('27.10.2026');await page.locator('#preview td[data-of="a13"]').press('Tab');
 assert.equal(await page.locator('#preview td[data-of="a13"]').getAttribute('aria-invalid'),null);
 await shot('desktop-data');await page.locator('#sec-preview').scrollIntoViewIfNeeded();await page.screenshot({path:path.join(output,'desktop-preview-viewport.png'),animations:'disabled'});
 await page.locator('#preview td.no').focus();await page.locator('#preview td.no').press('Enter');await page.waitForSelector('#quelle:not(.hidden) .qtab');await page.screenshot({path:path.join(output,'desktop-source.png'),fullPage:false,animations:'disabled'});await page.locator('#qzu').click();
 const dlPromise=page.waitForEvent('download');await page.locator('#download').click();const dl=await dlPromise;const csv=fs.readFileSync(await dl.path(),'utf8');
 assert.equal(csv.charCodeAt(0),0xFEFF);assert(csv.includes('\r\n'));const result=XLSX.utils.sheet_to_json(XLSX.read(csv,{type:'string',raw:true}).Sheets.Sheet1,{header:1});assert.equal(result[0].length,18);assert.equal(result.length,2);assert.equal(result[1][6],'999999');
 assert.equal(await page.locator('#preview tr.exp').count(),1);
 await page.locator('#nurneu').uncheck();await page.locator('#csvformat').selectOption('voll');const dl2p=page.waitForEvent('download');await page.locator('#download').click();const full=fs.readFileSync(await (await dl2p).path(),'utf8');const fullRows=XLSX.utils.sheet_to_json(XLSX.read(full,{type:'string',raw:true}).Sheets.Sheet1,{header:1});assert.equal(fullRows[0].length,26);
 await upload('Andere-Datei.xlsx',bytes);assert.equal(await page.locator('#files .frow').count(),1);assert((await page.locator('#loaderr').innerText()).includes('identisch'));
 await page.setViewportSize({width:390,height:844});await shot('mobile-data');assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth),390);
 await page.locator('#preview td.no').focus();await page.locator('#preview td.no').press('Enter');await page.waitForSelector('#quelle:not(.hidden) .qtab');await page.screenshot({path:path.join(output,'mobile-source.png'),fullPage:false,animations:'disabled'});await page.locator('#qzu').click();
 const secondContext=await browser.newContext();const second=await secondContext.newPage();await second.goto(base+'?actor=12');await second.waitForFunction(()=>document.querySelector('[data-freight-converter]').dataset.databaseReady==='true');assert((await second.locator('#expinfo').innerText()).includes('0 Aufträge'));await secondContext.close();
 await page.setViewportSize({width:1440,height:1000});await ready();
 await upload('Test.pdf',pdfBytes);assert.equal(await page.locator('#rowcount').innerText(),'1');await page.locator('#preview td.no').focus();await page.locator('#preview td.no').press('Enter');await page.waitForSelector('#quelle canvas');await page.waitForTimeout(500);assert((await page.locator('#qinhalt').innerText()).indexOf('nicht möglich')===-1);await page.screenshot({path:path.join(output,'pdf-source.png'),fullPage:false,animations:'disabled'});await page.locator('#qzu').click();await page.locator('[data-x]').click();assert.equal(await page.locator('#rowcount').innerText(),'0');
 const eml=Buffer.from('MIME-Version: 1.0\r\nSubject: QA Auftrag\r\nContent-Type: multipart/mixed; boundary="QA"\r\n\r\n--QA\r\nContent-Type: application/pdf; name="Auftrag.pdf"\r\nContent-Disposition: attachment; filename="Auftrag.pdf"\r\nContent-Transfer-Encoding: base64\r\n\r\n'+pdfBytes.toString('base64')+'\r\n--QA--\r\n');
 await upload('Auftrag.eml',eml);assert.equal(await page.locator('#rowcount').innerText(),'1');await page.locator('[data-x]').click();
 const cfb=XLSX.CFB.utils.cfb_new();XLSX.CFB.utils.cfb_add(cfb,'__substg1.0_0037001F',Buffer.from('QA Nachricht\0','utf16le'));XLSX.CFB.utils.cfb_add(cfb,'__attach_version1.0_#00000000/__substg1.0_3707001F',Buffer.from('Auftrag.pdf\0','utf16le'));XLSX.CFB.utils.cfb_add(cfb,'__attach_version1.0_#00000000/__substg1.0_37010102',pdfBytes);
 await upload('Auftrag.msg',XLSX.CFB.write(cfb,{type:'buffer'}));assert.equal(await page.locator('#rowcount').innerText(),'1');await page.locator('[data-x]').click();
 for(const [name,data] of [['Auftrag.xls',XLSX.write(wb,{bookType:'biff8',type:'buffer'})],['Auftrag.csv',Buffer.from(XLSX.utils.sheet_to_csv(wb.Sheets['Aufträge'],{FS:';'}))]]){await upload(name,data);await choose();assert.equal(await page.locator('#rowcount').innerText(),'1');await page.locator('[data-x]').click()}
 await page.locator('#file').setInputFiles({name:'bad.pdf',mimeType:'application/pdf',buffer:Buffer.from('not a pdf')});await page.waitForFunction(()=>document.querySelector('#loaderr').textContent.includes('konnte nicht gelesen'));assert.equal(await page.locator('#rowcount').innerText(),'0');
 assert(requests.length>0&&requests.every(r=>/^POST .*\/freight-converter\/(state|files)\?/.test(r)),'Only authenticated persistence endpoints');assert.equal(await page.evaluate(()=>Object.keys(localStorage).filter(k=>k.startsWith('weconnect.freight-converter.')).length),0);assert.deepEqual(external,[],'No external runtime dependencies or data calls');assert.deepEqual(errors,[]);
 console.log('Browser integration: OK (real layout desktop/mobile, XLSX/XLS/CSV/PDF/EML/MSG, correction, source views, 18/26 columns, duplicates, history, user isolation, invalid PDF, DB and protected file writes)');
 if(process.env.CONVERTER_REFERENCE_URL){
  const reference=await context.newPage();reference.on('dialog',d=>d.accept(d.type()==='prompt'?'QA':undefined));
  await reference.goto(process.env.CONVERTER_REFERENCE_URL);await reference.waitForSelector('#preview tbody tr');
  await reference.locator('#file').setInputFiles({name:'Aufträge.xlsx',mimeType:'application/octet-stream',buffer:Buffer.from(bytes)});
  await reference.waitForSelector('#files .ftpl');await reference.locator('#files .ftpl').selectOption('allgemein-excel');
  await reference.locator('#protokoll').uncheck();await reference.locator('#csvformat').selectOption('voll');
  const goldenDownload=reference.waitForEvent('download');await reference.locator('#download').click();
  const golden=fs.readFileSync(await(await goldenDownload).path(),'utf8');assert.equal(full,golden,'All 26 exported columns match original converter byte-for-byte');
  await reference.screenshot({path:path.join(output,'original-desktop.png'),fullPage:true,animations:'disabled'});
  console.log('Original comparison: 26-column CSV byte-identical for synthetic XLSX');
 }
 await browser.close();
})().catch(e=>{console.error(e);process.exit(1)});
