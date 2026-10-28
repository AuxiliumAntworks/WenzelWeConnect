const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'@playwright/test');
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const XLSX=require('../public/vendor/freight-converter/xlsx-0.20.3.min.js');
const base=process.env.CONVERTER_TEST_URL||'http://127.0.0.1:8099/system/tools/freight-converter';
const output=process.env.CONVERTER_TEST_OUTPUT||process.cwd();
(async()=>{
 const browser=await chromium.launch({headless:true,channel:'chrome'});
 const ctx=await browser.newContext({viewport:{width:1440,height:1000},acceptDownloads:true});
 await ctx.addInitScript(()=>{window.converterStorageWrites=[];const set=Storage.prototype.setItem;Storage.prototype.setItem=function(k,v){if(k.startsWith('weconnect.freight-converter'))window.converterStorageWrites.push(k);return set.call(this,k,v);};});
 const page=await ctx.newPage(),errors=[],prompts=[];page.on('pageerror',e=>errors.push(e.message));page.on('dialog',d=>{if(d.type()==='prompt')prompts.push(d.message());return d.accept();});
 async function open(p=page){await p.goto(base+'?actor=8');await p.waitForFunction(()=>document.querySelector('[data-freight-converter]').dataset.databaseReady==='true');}
 async function saved(p=page){await p.waitForFunction(()=>document.querySelector('#persistence-status').textContent==='In der Datenbank gespeichert.');}
 async function state(p=page){return p.evaluate(async()=>await(await fetch('/system/tools/freight-converter/state')).json());}
 await open();
 await page.evaluate(()=>{const pre='weconnect.freight-converter.v1.3.8.';localStorage.setItem(pre+'wenzelKonverterGP',JSON.stringify({qafirma:{name:'QA Firma',nr:'876543',t:1}}));localStorage.setItem(pre+'wenzelKonverterKuerzel','FORGED');localStorage.setItem(pre+'wenzelKonverterCsvFormat','voll');});
 await open();assert.equal(await page.locator('#csvformat').inputValue(),'voll');assert.match(await page.locator('#expinfo').innerText(),/Benutzerinitialen: AB/);
 assert.equal(await page.evaluate(()=>Object.keys(localStorage).filter(k=>k.startsWith('weconnect.freight-converter')).length),0,'Legacy data removed only after DB commit');
 assert.equal(JSON.parse((await state()).values.wenzelKonverterGP).qafirma.nr,'876543');
 const wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,XLSX.utils.aoa_to_sheet([['Absender Firma','Empfänger Firma','Ladedatum','Zustelldatum','Auftraggeber','Frachtzahlerreferenz'],['QA Start','QA Ziel','27.10.2026','28.10.2026','123456','DB-QA']]),'Daten');
 const bytes=Buffer.from(XLSX.write(wb,{bookType:'xlsx',type:'buffer'})),name='QA-'+('SehrLangerDateiname'.repeat(10))+'.xlsx';
 await page.locator('#file').setInputFiles({name,mimeType:'application/octet-stream',buffer:bytes});await page.waitForSelector('#files .ftpl');await page.locator('#files .ftpl').selectOption('allgemein-excel');
 await page.locator('[data-pr]').click();await saved();assert.match(await page.locator('[data-pr]').innerText(),/AB/);assert.equal(prompts.length,0);
 const reviews=JSON.parse((await state()).values.reviews);assert.equal(Object.values(reviews)[0].actor,8);assert.equal(Object.values(reviews)[0].k,'AB');
 // No CSV is offered if the atomic protocol write fails.
 let downloaded=0;page.on('download',()=>downloaded++);
 await page.route('**/freight-converter/state?*',async route=>{const r=route.request();if(r.method()==='POST'&&r.postDataJSON()?.export)return route.fulfill({status:503,contentType:'application/json',body:JSON.stringify({error:'Synthetischer Speicherausfall'})});return route.continue();});
 await page.locator('#download').click();await page.waitForFunction(()=>document.querySelector('#persistence-status').textContent.includes('Synthetischer Speicherausfall'));assert.equal(downloaded,0);
 assert.equal((await page.evaluate(async()=>await(await fetch('/system/tools/freight-converter/events')).json())).length,0);
 await page.screenshot({path:path.join(output,'database-error-desktop.png'),fullPage:true});
 await page.unroute('**/freight-converter/state?*');await page.locator('#persistence-retry').click();await saved();
 assert.equal(await page.locator('#editnote').innerText(),'','Focusing unchanged cells must not create edits');assert.match(await page.locator('[data-pr]').innerText(),/AB/);
 const events=await page.evaluate(async()=>await(await fetch('/system/tools/freight-converter/events')).json());assert.equal(events.length,1,'retry produces one export');
 await page.locator('#stored-protocols').click();await page.waitForSelector('#server-archive a[href*=protocol]');
 const protocolDownload=page.waitForEvent('download');await page.locator('#server-archive a[href*=protocol]').click();const protocol=fs.readFileSync(await(await protocolDownload).path(),'utf8');assert(protocol.includes('AB')&&!protocol.includes('FORGED'));
 const csvDownload=page.waitForEvent('download');await page.locator('#server-archive a[href*="kind=csv"]').click();assert(fs.readFileSync(await(await csvDownload).path(),'utf8').includes('DB-QA'));
 await page.screenshot({path:path.join(output,'database-protocol-desktop.png'),fullPage:true});
 // Different browser instance, same account: DB values and originals are available.
 const ctx2=await browser.newContext({viewport:{width:390,height:844},acceptDownloads:true}),other=await ctx2.newPage();other.on('dialog',d=>d.accept());await open(other);
 assert.equal(await other.locator('#csvformat').inputValue(),'voll');assert.match(await other.locator('#expinfo').innerText(),/1 Aufträge/);
 await other.locator('#stored-files').click();await other.waitForSelector('#server-archive button');
 assert.equal(await other.evaluate(()=>document.documentElement.scrollWidth),390,'Long archive filename wraps on mobile');
 await other.screenshot({path:path.join(output,'database-originals-mobile.png'),fullPage:true});
 await other.locator('#server-archive button').first().click();await other.waitForSelector('#files .ftpl');await other.locator('#files .ftpl').selectOption('allgemein-excel');assert.match(await other.locator('[data-pr]').innerText(),/AB/);
 const rawDownload=other.waitForEvent('download');await other.locator('#server-archive a').first().click();assert.deepEqual(fs.readFileSync(await(await rawDownload).path()),bytes,'Original archive bytes');
 await other.locator('#preview td[data-of="a13"]').fill('29.10.2026');await other.locator('#preview td[data-of="a13"]').press('Tab');assert.equal(await other.locator('[data-pr]').innerText(),'prüfen','Changed contents invalidate earlier review');
 // Concurrent pages must not overwrite each other.
 await page.locator('#csvformat').selectOption('import');await saved();
 await other.locator('#csvformat').selectOption('import');await other.waitForFunction(()=>document.querySelector('#persistence-status').textContent.includes('anderes Fenster'));
 assert.equal((await state()).values.wenzelKonverterCsvFormat,'import');
 await other.screenshot({path:path.join(output,'database-conflict-mobile.png'),fullPage:true});
 // Endpoint CSRF and owner guards via the real controller.
 const signed=await page.locator('[data-freight-converter]').getAttribute('data-server-context');
 const denied=await ctx.request.post(base+'/state',{data:{signed:JSON.parse(signed),requestId:'a'.repeat(32),revision:(await state()).revision,values:{}}});assert.equal(denied.status(),403);
 const foreign=await ctx.request.get(base+'/download?owner=7&id='+events[0].id+'&kind=protocol');assert.equal(foreign.status(),403);
 assert.deepEqual(await page.evaluate(()=>window.converterStorageWrites),[]);assert.deepEqual(await other.evaluate(()=>window.converterStorageWrites||[]),[]);assert.deepEqual(errors,[]);
 const blockedContext=await browser.newContext();await blockedContext.addInitScript(()=>Object.defineProperty(window,'localStorage',{get(){throw new DOMException('Blocked','SecurityError');}}));
 const blockedPage=await blockedContext.newPage();await open(blockedPage);assert.match(await blockedPage.locator('#expinfo').innerText(),/Benutzerinitialen: AB/);await blockedContext.close();
 await ctx2.close();await browser.close();console.log('Database browser: OK — migration of old browser values, initials, review persistence, no new browser storage, failed export, retry, archive, cross-browser reload, original bytes, CAS, CSRF and owner guards');
})().catch(e=>{console.error(e);process.exit(1)});
