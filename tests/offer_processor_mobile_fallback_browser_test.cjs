'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {chromium}=require('playwright');
(async()=>{
 const catalog=JSON.parse(fs.readFileSync(process.env.PROCESSOR_MOBILE_CATALOG,'utf8'));
 const browser=await chromium.launch({headless:true,...(process.env.CHROME_BIN?{executablePath:process.env.CHROME_BIN}:{})});
 try{
  const page=await browser.newPage(); const errors=[];page.on('pageerror',e=>errors.push(e.message));
  for(const width of [1280,390]){
   await page.setViewportSize({width,height:850});
   await page.setContent('<main class="uk-container"><h1>Angebotstext</h1><textarea id="text"></textarea></main>');
   for(const file of ['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css','vendor/jodit/jodit.min.css','assets/admin/editor-variables.css'])await page.addStyleTag({path:path.join(__dirname,'../public',file)});
   for(const file of ['vendor/jodit/jodit.min.js','assets/admin/editor-variables.js'])await page.addScriptTag({path:path.join(__dirname,'../public',file)});
   await page.evaluate(catalog=>{
    document.body.classList.add('wc-design-system');const textarea=document.querySelector('#text');textarea.dataset.editorVariables=JSON.stringify(catalog);textarea.dataset.editorjs='off';
    window.editor=Jodit.make(textarea,{height:180,toolbarAdaptive:false,buttons:['bold','link','undo','redo']});editor.value='<p>Mobil: </p>';WenzelEditorVariables.jodit(editor,textarea);
   },catalog);
   await page.getByRole('button',{name:'{ } Variablen',exact:true}).click();
   await page.getByRole('searchbox').fill('mandant_innendienst_mobil');
   const item=page.getByRole('button',{name:/Innendienst – Mobiltelefon/});assert.equal(await item.count(),1);
   const bounds=await page.locator('dialog').boundingBox();assert.ok(bounds.x>=0&&bounds.x+bounds.width<=width+1);
   if(process.env.PROCESSOR_MOBILE_SCREENSHOTS)await page.screenshot({path:path.join(process.env.PROCESSOR_MOBILE_SCREENSHOTS,'picker-'+width+'.png'),fullPage:true});
   await item.click();await page.waitForFunction(()=>document.querySelector('#text').value.includes('{mandant_innendienst_mobil}'));
   assert.ok((await page.locator('#text').inputValue()).includes('{mandant_innendienst_mobil}'));
   if(process.env.PROCESSOR_MOBILE_SCREENSHOTS)await page.screenshot({path:path.join(process.env.PROCESSOR_MOBILE_SCREENSHOTS,'inserted-'+width+'.png'),fullPage:true});
  }
  assert.deepEqual(errors,[]);console.log('Shared Jodit variable picker: mobile lookup/insertion at 1280/390 px passed');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
