'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL||undefined});
 const output='/private/tmp/weconnect-tender-document-upload';fs.mkdirSync(output,{recursive:true});
 try{
  const page=await browser.newPage();let posted='';
  await page.route('**/*',async route=>{
   const url=new URL(route.request().url());
   if(url.pathname==='/system/tenders/document-upload'){
    assert.equal(url.searchParams.get('id'),'125');assert.equal(url.searchParams.get('tenant'),'1');
    posted=route.request().postData()||'';return route.fulfill({contentType:'application/json',body:JSON.stringify({redirect:'/?tab=documents&saved=1'})});
   }
   if(url.pathname==='/')return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/tender_detail_page.php'),url.search.slice(1)],{encoding:'utf8'})});
   const asset=path.resolve(__dirname,'../public',url.pathname.slice(1));
   if(asset.startsWith(path.resolve(__dirname,'../public')+path.sep)&&fs.existsSync(asset)&&fs.statSync(asset).isFile())return route.fulfill({path:asset});
   return route.fulfill({status:404,body:''});
  });
  for(const width of [1440,390]){
   await page.setViewportSize({width,height:1000});await page.goto('http://upload.test/?tab=documents');
   const form=page.locator('form[data-tender-document-upload]');await form.waitFor({state:'visible'});
   const labels=await form.locator('label:not(.wc-file-picker__button)').allTextContents();
   assert.deepEqual(labels,['Bereich','Dokumente','Notiz']);
   await form.locator('input[type=file]').setInputFiles([{name:'Ausschreibungsunterlagen_mit_langem_Dateinamen.txt',mimeType:'text/plain',buffer:Buffer.from('First file')},{name:'Konditionen.txt',mimeType:'text/plain',buffer:Buffer.from('Second file')}]);
   await form.locator('[name=note]').fill('Unterlagen vom Kunden');
   await page.waitForFunction(()=>document.querySelector('[data-tender-document-upload] .wc-file-picker__name').textContent==='2 Dateien ausgewählt');
   // Exercise the global drag-and-drop picker as well as native selection.
   await form.locator('[data-wc-file-picker]').evaluate(el=>{const data=new DataTransfer();data.items.add(new File(['First file'],'Ausschreibungsunterlagen.txt',{type:'text/plain'}));data.items.add(new File(['Second file'],'Konditionen.txt',{type:'text/plain'}));el.dispatchEvent(new DragEvent('drop',{bubbles:true,dataTransfer:data}));});
   assert.equal(await form.locator('input[type=file]').evaluate(e=>e.files.length),2);
   const box=await form.evaluate(e=>({width:e.clientWidth,scroll:e.scrollWidth}));assert.ok(box.scroll<=box.width+1,'Upload overflow at '+width);
   await page.locator('[data-tender-tab-panel=documents]').screenshot({path:output+'/documents-'+width+'.png'});
   await form.locator('button').filter({hasText:'Hochladen'}).click();
   await page.waitForURL('**/?tab=documents&saved=1');
   for(const value of ['synthetic-document-context','synthetic-document-signature','name="tender_files[]"','Ausschreibungsunterlagen.txt','Konditionen.txt','Unterlagen vom Kunden','name="document_group"'])assert.ok(posted.includes(value),'Multipart missing '+value);
   for(const state of ['reader=1','document_reader=1','no_documents=1','locked=1']){
    await page.goto('http://upload.test/?tab=documents&'+state);assert.equal(await page.locator('form[data-tender-document-upload]').count(),0,'Upload visible for '+state);
   }
  }
  console.log('Tender inline upload: original field order, multiple selection/drop, signed multipart with note, rights/locked states, 1440/390 px passed. Screenshots: '+output);
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
