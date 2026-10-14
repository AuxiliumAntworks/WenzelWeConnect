'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {chromium}=require('playwright');
const base=path.join(__dirname,'../public');
(async()=>{
 const data=JSON.parse(fs.readFileSync(process.env.SIGNATURE_IMAGE_FIXTURE,'utf8'));
 const browser=await chromium.launch({headless:true,...(process.env.CHROME_BIN?{executablePath:process.env.CHROME_BIN}:{})});
 try{
  const page=await browser.newPage(); const errors=[]; page.on('pageerror',e=>errors.push(e.message));
  for(const width of [1280,390]){
   await page.setViewportSize({width,height:850});
   await page.setContent('<main class="uk-container"><h1>Unterschriftsvariable</h1><textarea id="text"></textarea><h2>Ausgabe</h2><div id="output"></div><h2>Ohne gespeicherte Unterschrift</h2><div id="empty"></div></main>');
   for(const css of ['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css','vendor/jodit/jodit.min.css','assets/admin/editor-variables.css'])await page.addStyleTag({path:path.join(base,css)});
   for(const js of ['vendor/jodit/jodit.min.js','assets/admin/editor-variables.js'])await page.addScriptTag({path:path.join(base,js)});
   await page.evaluate(data=>{
    document.body.classList.add('wc-design-system');const textarea=document.querySelector('#text');textarea.dataset.editorVariables=JSON.stringify(data.catalog);textarea.dataset.editorjs='off';
    window.editor=Jodit.make(textarea,{height:180,toolbarAdaptive:false,buttons:['bold','link','undo','redo']});editor.value='<p>Mit freundlichen Grüßen</p>';
    WenzelEditorVariables.jodit(editor,textarea);document.querySelector('#output').innerHTML=data.html;document.querySelector('#empty').innerHTML=data.emptyHtml;
   },data);
   await page.getByRole('button',{name:'{ } Variablen',exact:true}).click();
   await page.getByRole('searchbox').fill('Unterschrift');
   const item=page.getByRole('button',{name:/Kundenbetreuer – Unterschrift/});await item.waitFor();
   const bounds=await page.locator('dialog').boundingBox();assert.ok(bounds.x>=0&&bounds.x+bounds.width<=width+1);
   if(process.env.SIGNATURE_IMAGE_SCREENSHOTS)await page.screenshot({path:process.env.SIGNATURE_IMAGE_SCREENSHOTS+'/picker-'+width+'.png',fullPage:true});
   await item.click();await page.waitForFunction(()=>document.querySelector('#text').value.includes('{mandant_aussendienst_unterschrift:120}'));assert.ok((await page.locator('#text').inputValue()).includes('{mandant_aussendienst_unterschrift:120}'));
   assert.equal(await page.locator('#empty p').count(),2);assert.equal(await page.locator('#empty img').count(),0);
   const image=page.locator('#output img');await image.waitFor();
   const box=await image.boundingBox();assert.ok(box.width>0&&box.x+box.width<=width+1,'Image exceeds viewport');
   assert.ok(Math.abs(box.width/box.height-100/30)<0.1,'Image distorted');
   if(width===1280)assert.ok(Math.abs(box.width-120*96/25.4)<1,'mm width mismatch');
   if(process.env.SIGNATURE_IMAGE_SCREENSHOTS)await page.screenshot({path:process.env.SIGNATURE_IMAGE_SCREENSHOTS+'/output-'+width+'.png',fullPage:true});
  }
  assert.deepEqual(errors,[]);console.log('Signature variable picker/insertion and proportional graphic at 1280/390 px: passed');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
