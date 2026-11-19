'use strict';
// Firmendaten: Abschnitt „Grafiken am Bausteinende“ (Nutzerauftrag 12.11.2026) auf Desktop, Tablet und Mobil.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
const shots=process.env.COMPANY_GRAPHICS_SCREENSHOTS||'';
(async()=>{
 const executablePath=process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE;
 const browser=await chromium.launch(executablePath?{headless:true,executablePath}:{headless:true,channel:'chrome'});
 try {
  const page=await browser.newPage();
  let variant={};
  await page.route('**/*',route=>{
   const url=new URL(route.request().url());
   if(url.pathname==='/preview')return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/tenant_company_graphics_page.php')],{env:{...process.env,...variant}})});
   const file=path.join(__dirname,'../public',url.pathname);
   return fs.existsSync(file)?route.fulfill({path:file}):route.abort();
  });
  for(const [name,env] of [['filled',{}],['empty',{GRAPHICS_EMPTY:'1'}]]){
   variant=env;
   for(const width of [1440,768,390]){
    await page.setViewportSize({width,height:950});await page.goto('http://contacts.test/preview');
    await page.waitForSelector('.wc-file-picker');
    assert.equal(await page.locator('form').getAttribute('enctype'),'multipart/form-data');
    const section=page.locator('#tenant-company-graphics');
    assert.equal(await section.locator('h3').textContent(),'Grafiken am Bausteinende');
    assert.equal(await page.locator('button').filter({hasText:'Firmendaten speichern'}).count(),1);
    const input=page.locator('input[type=file][name="graphic_files[]"]');
    assert.equal(await input.getAttribute('accept'),'.svg,.pdf,image/svg+xml,application/pdf');
    assert.equal(await input.evaluate(el=>el.multiple),true);
    // Abschnitt steht nach den Niederlassungen und vor dem Speichern.
    const order=await page.evaluate(()=>{const titles=[...document.querySelectorAll('.w-section-title')].map(el=>el.textContent);return titles.slice(-2);});
    assert.deepEqual(order,['Weitere Niederlassungen','Grafiken am Bausteinende']);
    if(name==='filled'){
     assert.equal(await section.locator('.w-card').count(),2);
     assert.equal(await page.locator('input[name="graphics[7][width]"]').inputValue(),'40');
     assert.equal(await page.locator('input[name="graphics[8][remove]"]').isChecked(),false);
     // Feldpaar fluchtet: Label- und Steuerelementoberkanten gleich (Desktop/Tablet nebeneinander).
     const card=section.locator('.w-card').nth(1);
     const label=await card.locator('.wc-field').nth(0).locator('label').boundingBox();
     const sideLabel=await card.locator('.wc-field').nth(1).locator('.wc-field__label').boundingBox();
     const control=await card.locator('input[type=number]').boundingBox();
     const check=await card.locator('.wc-check').boundingBox();
     if(width>=800){assert(Math.abs(label.y-sideLabel.y)<1.5,'Labels not aligned at '+width);assert(Math.abs(control.y-check.y)<1.5,'Controls not aligned at '+width);}
     else assert(check.y>control.y,'Mobile fields not stacked');
     assert(check.height>=44||control.height>=36,'Control too small');
     // Langer Dateiname bricht um, ohne den Container zu sprengen.
     const nameBox=await card.locator('strong').boundingBox();const cardBox=await card.boundingBox();
     assert(nameBox.x+nameBox.width<=cardBox.x+cardBox.width+0.5,'Long file name overflows at '+width);
    } else {
     assert.equal(await section.locator('.w-card').count(),0);
     assert.equal(await section.getByText('Noch keine Grafiken hinterlegt.').count(),1);
    }
    assert(!(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1)),'Horizontal overflow at '+width);
    if(shots){fs.mkdirSync(shots,{recursive:true});await section.screenshot({path:path.join(shots,`graphics-${name}-${width}.png`)});}
   }
  }
  console.log('Tenant company graphics browser: multipart form, section order, existing graphics, aligned fields, long names, empty state and responsive layout passed.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
