const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'@playwright/test');
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const base=process.env.CONVERTER_TEST_URL||'http://127.0.0.1:8099/system/tools/freight-converter';
const output=process.env.CONVERTER_TEST_OUTPUT||process.cwd();
function pdf(lines){
 const content='BT /F1 10 Tf 40 800 Td '+lines.map((s,i)=>(i?'0 -22 Td ':'')+'('+s.replace(/[()\\]/g,'\\$&')+') Tj').join('\n')+' ET';
 const objects=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [3 0 R] /Count 1 >>','<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>','<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>','<< /Length '+Buffer.byteLength(content)+' >>\nstream\n'+content+'\nendstream'];
 let text='%PDF-1.4\n',offsets=[0];objects.forEach((o,i)=>{offsets.push(Buffer.byteLength(text));text+=(i+1)+' 0 obj\n'+o+'\nendobj\n'});const start=Buffer.byteLength(text);text+='xref\n0 6\n0000000000 65535 f \n'+offsets.slice(1).map(o=>String(o).padStart(10,'0')+' 00000 n \n').join('')+'trailer << /Size 6 /Root 1 0 R >>\nstartxref\n'+start+'\n%%EOF';return Buffer.from(text);
}
(async()=>{
 const browser=await chromium.launch({headless:true,channel:'chrome'});
 const context=await browser.newContext({viewport:{width:1440,height:1000}}),page=await context.newPage();
 const errors=[];page.on('pageerror',e=>errors.push(e.message));
 const detail=base+'/templates?id=zellstoff-poels';
 await page.goto(base+'?actor=7');await page.waitForFunction(()=>document.querySelector('[data-freight-converter]').dataset.databaseReady==='true');
 assert.equal(await page.locator('.facts,#template-count').count(),0);
 assert.equal(await page.getByText('Vorlagenbasis 22.10.2026',{exact:false}).count(),0);
 for(const id of ['stored-files','stored-protocols']){assert.equal(await page.locator('.w-actionbar #'+id).count(),1);await page.locator('#'+id).click();await page.getByText('Noch keine Einträge vorhanden.',{exact:true}).waitFor();}
 await page.screenshot({path:path.join(output,'actions-desktop.png'),fullPage:true});
 await page.getByRole('link',{name:'Vorlagen',exact:true}).click();await page.waitForURL('**/freight-converter/templates');await page.locator('.freight-template-grid article').first().waitFor();assert.equal(await page.locator('.freight-template-grid article').count(),23);assert.equal(await page.locator('.wc-page-header__back').count(),1);
 await page.screenshot({path:path.join(output,'templates-desktop.png'),fullPage:true});
 await page.goto(detail);const form=page.locator('form[data-freight-template-form]');assert.equal(await form.getByRole('button',{name:'Vorlage speichern',exact:true}).count(),1);
 await page.locator('#template-name').fill('');await form.getByRole('button',{name:'Vorlage speichern',exact:true}).click();assert.equal(await page.locator('#template-name').getAttribute('aria-invalid'),'true');assert.equal(await page.evaluate(()=>document.activeElement.id),'template-name');
 await page.screenshot({path:path.join(output,'template-error-desktop.png'),fullPage:true});
 const label='Synthetische Vorlage mit langem Namen für Desktop und Mobil';
 await page.locator('#template-name').fill(label);assert.equal(await page.locator('#template-name').getAttribute('aria-invalid'),'false');await page.locator('#template-signatur').fill('SYNTHETIC PULP');await page.locator('#template-regel__auftraggeber').fill('888888');
 const concurrent=await context.newPage();await concurrent.goto(detail);
 await form.getByRole('button',{name:'Vorlage speichern',exact:true}).click();await page.waitForURL('**&saved=1');assert.equal(await page.locator('#template-name').inputValue(),label);
 await concurrent.locator('#template-name').fill('Veraltetes Fenster');await concurrent.getByRole('button',{name:'Vorlage speichern',exact:true}).click();assert.match(await concurrent.locator('[role=alert]').innerText(),/inzwischen geändert/);assert.equal(await concurrent.locator('#template-name').inputValue(),'Veraltetes Fenster');await concurrent.close();
 // Server validation, CSRF and signed template binding.
 const input=await page.locator('form[data-freight-template-form]').evaluate(f=>Object.fromEntries(new FormData(f)));
 const invalid={...input,'values[name]':''};let response=await context.request.post(detail,{form:invalid});assert.equal(response.status(),422);assert((await response.text()).includes('aria-invalid="true"'));
 const noCsrf={...input};delete noCsrf._csrf;delete noCsrf.csrf;delete noCsrf.csrf_token;
 response=await context.request.post(detail,{form:noCsrf});assert.equal(response.status(),403);
 response=await context.request.post(base+'/templates?id=laakirchen-paper',{form:input});assert.equal(response.status(),409);
 const second=await browser.newContext({viewport:{width:390,height:844}}),reader=await second.newPage();await reader.goto(detail+'&actor=8');assert.equal(await reader.locator('#template-name').inputValue(),label);assert(await reader.locator('#template-name').getAttribute('readonly')!==null);assert.equal(await reader.getByRole('button',{name:'Vorlage speichern',exact:true}).count(),0);
 response=await second.request.post(detail,{form:input});assert.equal(response.status(),403);
 await reader.screenshot({path:path.join(output,'template-readonly-mobile.png'),fullPage:true});
 await page.setViewportSize({width:390,height:844});await page.goto(detail);assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth),390);assert.equal(await page.locator('.wc-page-header__back').count(),1);
 await page.locator('details').filter({has:page.getByText('Feldregeln',{exact:true})}).locator('summary').click();
 await page.screenshot({path:path.join(output,'template-edit-mobile.png'),fullPage:true});
 await page.setViewportSize({width:1440,height:1000});await page.goto(detail);
 const bounds=await page.locator('.freight-template-grid input:not([type="hidden"])').evaluateAll(els=>els.map(e=>({y:e.getBoundingClientRect().y,h:e.getBoundingClientRect().height})));assert.equal(bounds[0].y,bounds[1].y);assert.equal(bounds[0].h,bounds[1].h);
 assert((await page.locator('.wc-accordion__heading').first().boundingBox()).width>200,'Accordion heading must occupy the content column');
 await page.screenshot({path:path.join(output,'template-edit-desktop.png'),fullPage:true});
 await page.goto(base+'/templates?id=pengg-abholung');assert.equal(await page.locator('#template-signatur').inputValue(),'');assert.equal(await page.locator('#template-signatur').getAttribute('required'),null);await page.getByRole('button',{name:'Vorlage speichern',exact:true}).click();await page.waitForURL('**&saved=1');
 await page.setViewportSize({width:900,height:1000});const pair=await page.locator('.freight-template-grid input:not([type="hidden"])').evaluateAll(els=>els.map(e=>e.getBoundingClientRect().y));assert.equal(pair[0],pair[1]);await page.screenshot({path:path.join(output,'template-pengg-tablet.png'),fullPage:true});
 await page.setViewportSize({width:1440,height:1000});
 // A freshly opened converter uses the stored recognition and constant in the actual PDF pipeline.
 await page.goto(base);await page.waitForFunction(()=>document.querySelector('[data-freight-converter]').dataset.databaseReady==='true');
 await page.locator('#file').setInputFiles({name:'synthetic-template.pdf',mimeType:'application/pdf',buffer:pdf(['SYNTHETIC PULP','Transportauftrag 123456789','Ladetermin 27.10.2026','Ankunftsdatum 28.10.2026','Gesamt 1000 kg','Frachtkosten 100,00'])});
 await page.waitForFunction(()=>document.querySelector('#rowcount').textContent==='1');assert.match(await page.locator('#files .tplname').innerText(),/Synthetische Vorlage/);assert.equal(await page.locator('#preview td[data-of="a12"]').innerText(),'888888');
 await page.setViewportSize({width:390,height:844});await page.screenshot({path:path.join(output,'actions-mobile.png'),fullPage:true});assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth),390);
 await page.goto(detail);await page.getByRole('button',{name:'Ausgangswerte wiederherstellen',exact:true}).click();await page.waitForURL('**&saved=1');assert.equal(await page.locator('#template-name').inputValue(),'Zellstoff Pöls AG (Transportauftrag)');
 assert.deepEqual(errors,[]);await browser.close();console.log('Template browser: OK — action surface, 23 templates, fields/alignment, validation/focus, save/reload, conflict, CSRF/binding, read-only, PDF consumes edited template, reset, mobile/desktop');
})().catch(e=>{console.error(e);process.exit(1)});
