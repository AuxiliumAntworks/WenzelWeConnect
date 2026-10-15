'use strict';
const {chromium}=require('playwright'),assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'});
 const page=await browser.newPage();const origin=process.env.LABEL_TEST_ORIGIN||'http://127.0.0.1:8857';const out=process.env.LABEL_TEST_OUTPUT;
 try{
  for(const state of ['','?empty=1','?long=1']){
   await page.goto(origin+'/'+state);
   const field=page.getByLabel('Innendienst-Bezeichnung im Ansprechpartner-Baustein',{exact:true});
   assert.equal(await field.count(),1);
   if(!state)assert.equal(await field.inputValue(),'Zuständige Kontaktperson für dieses Angebot');
   await field.scrollIntoViewIfNeeded();
   for(const width of [1440,390]){
    await page.setViewportSize({width,height:1000});
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Horizontal overflow');
    assert.equal(await page.locator('.wc-page-header__back').count(),1);
    const grid=field.locator('../..');
    const first=await grid.locator('.wc-field').nth(0).boundingBox(),second=await grid.locator('.wc-field').nth(1).boundingBox();
    if(width>800)assert.ok(Math.abs(first.y-second.y)<1 && second.x>first.x,'Desktop fields not aligned');
    else assert.ok(second.y>first.y && Math.abs(second.x-first.x)<1,'Mobile fields not stacked');
    assert.ok((await field.boundingBox()).height>=44);
    if(out)await grid.screenshot({path:out+'/label-settings-'+width+state.replace(/\W/g,'')+'.png'});
   }
   await field.fill('Eigene Kontaktperson');
   assert.equal(await field.evaluate(el=>new FormData(el.form).get('contact_defaults[processor_label]')),'Eigene Kontaktperson');
  }
  console.log('PASS: real settings view, existing header return, two desktop columns/one mobile column, field height, empty/long values, form serialization.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
