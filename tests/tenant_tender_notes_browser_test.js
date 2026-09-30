'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL||undefined});
 const output='/private/tmp/weconnect-tender-notes-visual';fs.mkdirSync(output,{recursive:true});
 try{
  const page=await browser.newPage();let uploadBody='';
  await page.route('**/*',async route=>{
   const url=new URL(route.request().url());
   if(url.pathname==='/system/tenders/note-image-upload'){
    uploadBody=route.request().postData()||'';
    return route.fulfill({contentType:'application/json',body:JSON.stringify({ok:true,id:88,url:'/system/tenders/note-image?id=88'})});
   }
   if(url.pathname==='/system/tenders/note-image')return route.fulfill({contentType:'image/png',body:Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl6FuoAAAAASUVORK5CYII=','base64')});
   if(url.pathname==='/'){
    const html=execFileSync('php',[path.join(__dirname,'support/tender_detail_page.php'),url.search.slice(1)],{encoding:'utf8'});
    return route.fulfill({contentType:'text/html',body:html});
   }
   const asset=path.resolve(__dirname,'../public',url.pathname.slice(1));
   if(asset.startsWith(path.resolve(__dirname,'../public')+path.sep)&&fs.existsSync(asset)&&fs.statSync(asset).isFile())return route.fulfill({path:asset});
   return route.fulfill({status:404,body:''});
  });
  for(const width of [1440,390]){
   await page.setViewportSize({width,height:1000});await page.goto('http://notes.test/?tab=notes');
   const form=page.locator('form[data-tender-note-editor]');await page.locator('.jodit-wysiwyg').waitFor();
   assert.equal(await form.locator('[name=context]').inputValue(),'synthetic-context');
   assert.equal(await form.locator('[name=signature]').inputValue(),'synthetic-signature');
   await form.locator('input[type=file]').setInputFiles({name:'test.png',mimeType:'image/png',buffer:Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl6FuoAAAAASUVORK5CYII=','base64')});
   await form.locator('input[name="image_ids[]"]').waitFor({state:'attached'});
   assert.ok(uploadBody.includes('name="context"')&&uploadBody.includes('synthetic-context')&&uploadBody.includes('name="signature"'),'Upload lost signed context');
   assert.equal(await form.locator('.jodit-wysiwyg img[data-tender-note-image-id="88"]').count(),1);
   await page.locator('#tender-notes').screenshot({path:output+'/notes-'+width+'.png'});
   const region=await page.locator('#tender-notes').evaluate(e=>({width:e.clientWidth,scroll:e.scrollWidth}));
   assert.ok(region.scroll<=region.width+1,'Notes overflow '+width+': '+JSON.stringify(region));
   await page.goto('http://notes.test/?note_edit=1&long=1');
   await page.locator('.jodit-wysiwyg').waitFor();
   assert.equal(await page.locator('form[action="/system/tenders/note-update"] [name=context]').inputValue(),'synthetic-context');
   assert.ok((await page.locator('.jodit-wysiwyg').innerText()).includes('Rücksprache'));
   await page.screenshot({path:output+'/edit-'+width+'.png',fullPage:true});
   await page.goto('http://notes.test/?tab=notes&reader=1&no_documents=1');
   assert.equal(await page.locator('form[data-tender-note-editor]').count(),0);
   assert.equal(await page.locator('a[href*="note-edit"],form[action*="note-delete"]').count(),0);
  }
  console.log('Tender notes browser: existing editor at 1440/390 px, signed image upload, image insertion and read-only state passed. Screenshots: '+output);
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
