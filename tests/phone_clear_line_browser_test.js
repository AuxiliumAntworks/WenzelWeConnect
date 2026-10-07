const {chromium}=require('playwright');
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch({headless:true});
 try{
 const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.goto('http://127.0.0.1:8947/phone-fixture?cl=1');await page.waitForSelector('.jodit-container');
 const cases=JSON.parse(fs.readFileSync(path.join(__dirname,'support/phone_clear_line_cases.json'),'utf8'));
 for(const [input,expected]of cases){
  const result=await page.evaluate(({input,expected})=>{
   input=input.replaceAll('\\n','\n');expected=expected.replaceAll('\\n','\n');
   const actual=WenzelPhoneClearLine.prepare(input,{'{user.phone}':'','{user.mobile}':'+43 664 123'});
   if(/<[a-z]/i.test(expected)||/<[a-z]/i.test(actual)){
    const a=document.createElement('div'),b=document.createElement('div');a.innerHTML=actual;b.innerHTML=expected;return [a.innerHTML,b.innerHTML];
   }return [actual,expected];
  },{input,expected});assert.equal(result[0],result[1],input);
 }
 for(const width of [1280,390])for(const view of ['user','settings','newsletter']){
  await page.setViewportSize({width,height:900});await page.goto(`http://127.0.0.1:8947/phone-fixture?cl=1&view=${view}`);await page.waitForSelector('.jodit-container');
  if(view==='user'){
   const text=await page.locator('#signatureLivePreview').innerText();assert.ok(text.includes('Telefon: +43 316 000 123-45'));assert.ok(text.includes('Ende'));assert.ok(!text.includes('Mobil:'));assert.ok(!text.includes('.cl}'));
   await page.locator('[data-editor-variable-button]').first().click();await page.getByRole('searchbox').fill('user.mobile.cl');assert.equal(await page.getByRole('button',{name:'Mobil – leere Zeile entfernen {user.mobile.cl}',exact:true}).count(),1);
   await page.screenshot({path:`/private/tmp/weconnect-phone-cl-20261006/clear-picker-${width}.png`});await page.getByRole('button',{name:'Schließen',exact:true}).click();await page.locator('dialog').waitFor({state:'detached'});
   await page.locator('#signature-layout').screenshot({path:`/private/tmp/weconnect-phone-cl-20261006/clear-editor-${width}.png`});
   await page.locator('#signatureLivePreview').screenshot({path:`/private/tmp/weconnect-phone-cl-20261006/clear-preview-${width}.png`});
  }else if(view==='newsletter'){
   const frame=page.frameLocator('[data-newsletter-preview-frame]');await frame.locator('body').filter({hasText:'Ende'}).waitFor();const text=await frame.locator('body').innerText();assert.ok(!text.includes('Mobil:'));assert.ok(text.includes('Telefon: +43 316 000 123-45'));assert.ok(!text.includes('.cl}'));
   await page.locator('.wc-newsletter-preview').screenshot({path:`/private/tmp/weconnect-phone-cl-20261006/clear-newsletter-${width}.png`});
  }else{assert.ok(!(await page.locator('h3').filter({hasText:'Vorschau'}).locator('..').innerText()).includes('Mobil:'));}
 }
 await page.goto('http://127.0.0.1:8947/phone-fixture?cl=1&empty=1');await page.waitForSelector('.jodit-container');const empty=await page.locator('#signatureLivePreview').innerText();assert.ok(!empty.includes('Telefon:')&&!empty.includes('Mobil:')&&empty.includes('Ende'));
 for(const width of [1280,390]){
  await page.setViewportSize({width,height:900});await page.goto('http://127.0.0.1:8947/phone-fixture?view=newsletter-template&cl=1');await page.waitForSelector('.jodit-container');
  const preview=page.frameLocator('[data-newsletter-preview-frame]').locator('body');await preview.filter({hasText:'Ende'}).waitFor();const text=await preview.innerText();assert.ok(!text.includes('Telefon:')&&!text.includes('Mobil:')&&!text.includes('.cl}'));
  await page.locator('.wc-newsletter-preview').screenshot({path:`/private/tmp/weconnect-phone-cl-20261006/clear-template-${width}.png`});
 }
 assert.deepEqual(errors,[]);console.log('Clear-line PHP/JS contract, picker, signature and newsletter previews 1280/390: passed');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
