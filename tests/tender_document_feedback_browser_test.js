'use strict';
const assert=require('node:assert/strict');const fs=require('node:fs');const path=require('node:path');const {execFileSync}=require('node:child_process');const {chromium}=require('playwright');
(async()=>{
 const root=path.resolve(__dirname,'..');const output='/private/tmp/weconnect-document-hash-followup-20261001/visual';fs.mkdirSync(output,{recursive:true});
 const browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL||'chrome'});
 try{
  const page=await browser.newPage();let mode='duplicate',posted='',posts=0,dialogs=0;
  page.on('dialog',async d=>{dialogs++;await d.dismiss();});
  await page.route('**/*',async route=>{
   const u=new URL(route.request().url());
   if(u.pathname==='/system/tenders/document-upload'){
    posted=route.request().postData()||'';posts++;
    assert.equal(route.request().headers().accept,'application/json');
    if(mode==='success')return route.fulfill({status:200,contentType:'application/json',body:JSON.stringify({redirect:'/?guided=1&step=2&saved=1'})});
    if(mode==='unexpected')return route.fulfill({status:503,contentType:'text/html',body:'<h1>Temporary unavailable</h1>'});
    return route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({error:'Originaldokument und Ergebnisdokument dürfen nicht denselben Dateiinhalt haben. Bitte laden Sie das bearbeitete Ergebnis hoch; ein anderer Dateiname genügt nicht. <test>'})});
   }
   if(u.pathname==='/')return route.fulfill({contentType:'text/html',body:execFileSync('php',[root+'/tests/support/tender_detail_page.php',u.search.slice(1)],{encoding:'utf8'})});
   const asset=path.resolve(root+'/public',u.pathname.slice(1));if(asset.startsWith(root+'/public/')&&fs.existsSync(asset)&&fs.statSync(asset).isFile())return route.fulfill({path:asset});return route.fulfill({status:404,body:''});
  });
  for(const width of [1440,390]){
   await page.setViewportSize({width,height:900});await page.goto('http://feedback.test/?guided=1&removed=1&step=2');const originalUrl=page.url();const form=page.locator('form[data-tender-document-upload]');
   await form.locator('input[type=file]').setInputFiles({name:'Umbenanntes_Original.txt',mimeType:'text/plain',buffer:Buffer.from('same bytes')});await form.locator('[name=note]').fill('Notiz mit Umlauten bleibt unverändert');
   mode='duplicate';const before=posts;await form.getByRole('button',{name:'Hochladen',exact:true}).click();await form.locator('[data-tender-upload-error]').waitFor({state:'visible'});
   assert.equal(page.url(),originalUrl);assert.equal(posts,before+1);assert.equal(await form.locator('[name=note]').inputValue(),'Notiz mit Umlauten bleibt unverändert');assert.equal(await form.locator('input[type=file]').evaluate(e=>e.files[0].name),'Umbenanntes_Original.txt');
   assert.equal(await form.locator('[data-tender-upload-error] test').count(),0);assert.ok(await form.getByRole('button',{name:'Hochladen',exact:true}).isEnabled());assert.ok(posted.includes('Umbenanntes_Original.txt'));assert.equal(dialogs,0);
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
   await form.screenshot({path:output+'/inline-error-'+width+'.png'});
   // Recoverable response failures must also leave the user on the form.
   mode='unexpected';await form.getByRole('button',{name:'Hochladen',exact:true}).click();await page.waitForFunction(()=>document.querySelector('[data-tender-upload-error]').textContent.includes('nicht bestätigt'));
   assert.equal(page.url(),originalUrl);assert.equal(await form.locator('input[type=file]').evaluate(e=>e.files.length),1);
   mode='success';await form.getByRole('button',{name:'Hochladen',exact:true}).click();await page.waitForURL('**/?guided=1&step=2&saved=1');assert.equal(dialogs,0,'Successful upload prompts about unsaved changes');
   await page.goto('http://feedback.test/?guided=1&step=5&collision=1');
   const nav=page.locator('[data-tender-guide]');for(const label of ['6. Freigabe','7. Abgabe']){const link=nav.getByRole('link',{name:new RegExp(label.replace('.','\\.'))});assert.equal(await link.getAttribute('aria-disabled'),'true');assert.equal(await link.getAttribute('href'),null);}
   assert.ok((await page.locator('[data-tender-content-warning]').innerText()).includes('Umbenanntes Ergebnis.pdf'));
   assert.equal(await page.locator('[data-tender-content-warning] test').count(),0);
   for(const action of ['Neue Version','Entfernen']){const control=page.locator('[title="'+action+'"]').first();assert.equal(await control.getAttribute('aria-label'),action);assert.equal((await control.innerText()).trim(),'');assert.equal(await control.getAttribute('uk-tooltip'),action);}
   await page.screenshot({path:output+'/collision-icons-'+width+'.png',fullPage:true});
  }
  console.log('Upload feedback: same URL, preserved file/note, escaped inline alert, retry/error/success, no leave prompt; collision step gates and result icons at 1440/390 px passed.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
