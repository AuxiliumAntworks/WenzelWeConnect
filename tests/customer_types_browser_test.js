'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
const root=path.resolve(__dirname,'..');
(async()=>{
 const browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL||'chrome'});
 try {
  const page=await browser.newPage();
  const errors=[];page.on('pageerror',error=>errors.push(error.message));
  await page.route('**/*',route=>{
   const url=new URL(route.request().url());
   if(url.pathname.startsWith('/settings/'))return route.fulfill({contentType:'text/html',body:execFileSync('php',['tests/support/customer_types_page.php',url.pathname.split('/').pop()],{cwd:root})});
   if(url.pathname.startsWith('/form/'))return route.fulfill({contentType:'text/html',body:execFileSync('php',['-r','$_GET["scenario"]=$argv[1]; $_GET["uid"]=$argv[2]; require "tests/support/customer_form_sections_page.php";',url.pathname.split('/').pop(),url.searchParams.get('uid')||''],{cwd:root})});
   const file=path.join(root,'public',url.pathname);
   return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  for(const width of [1440,800,390,320]){
   await page.setViewportSize({width,height:1000});
   for(const scenario of ['edit','readonly','missing','empty','invalid']){
    await page.goto('http://customer-types.test/settings/'+scenario);
    assert.equal(await page.locator('h1').count(),1);
    assert.equal(await page.getByRole('link',{name:'Zurück zu den Einstellungen',exact:true}).count(),1);
    assert.equal(await page.locator('header a').getAttribute('href'),'/system/settings/offers');
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true,`settings ${scenario}/${width}`);
    const disabled=['readonly','missing'].includes(scenario);
    assert.equal(await page.locator('#customer-type-name-new').isEnabled(),!disabled);
    if(scenario==='edit'){
     const field=page.getByRole('textbox',{name:'Bezeichnung: Unternehmen',exact:true});
     await field.fill('Firma & Betrieb');
     const data=await field.evaluate(el=>Object.fromEntries(new FormData(el.form)));
     assert.equal(data.code,'company');assert.equal(data.name,'Firma & Betrieb');assert.equal(data.is_active,'1');
     assert.equal(data.sort_order,'10');
     await field.press('Tab');
     assert.equal(await page.locator(':focus').getAttribute('name'),'sort_order');
     if([1440,390].includes(width))await page.screenshot({path:`/private/tmp/customer-types-settings-${width}.png`,fullPage:true});
    }
    if(scenario==='invalid')assert.equal(await page.locator('#customer-type-name-new').inputValue(),'Unternehmen');
   }
   for(const scenario of ['edit','new','empty','restricted']){
    await page.goto('http://customer-types.test/form/'+scenario);
    const field=page.getByRole('combobox',{name:'Kundenart',exact:true});
    assert.equal(await field.isVisible(),true);
    assert.equal(await field.evaluate(el=>el.required),true);
    assert.equal(await field.inputValue(),['new','empty'].includes(scenario)?'':'company');
    assert.deepEqual(await field.locator('option').allTextContents(),['Bitte auswählen','Unternehmen','Verein','Privatperson']);
    await field.selectOption('private_person');
    assert.equal(await field.evaluate(el=>new FormData(el.form).get('customer_type_code')),'private_person');
    assert.equal(await field.evaluate(el=>el.closest('[data-customer-edit-section]').dataset.customerEditSection),'master');
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true,`form ${scenario}/${width}`);
    if(scenario==='edit'&&[1440,390].includes(width))await page.screenshot({path:`/private/tmp/customer-types-form-${width}.png`,fullPage:true});
   }
   await page.goto('http://customer-types.test/form/new');
   const type=page.getByRole('combobox',{name:'Kundenart',exact:true});
   const uid=page.locator('[name=uid_number]');
   assert.equal(await type.evaluate(el=>el.validity.valueMissing),true);
   await uid.fill('ATU12345678');
   assert.equal(await type.inputValue(),'company','Typing a UID assigns company');
   assert.equal(await type.evaluate(el=>el.validity.valueMissing),false);
   if([1440,390].includes(width)) await page.screenshot({path:`/private/tmp/customer-required-type-${width}.png`,fullPage:true});
   await type.selectOption('');
   assert.equal(await type.inputValue(),'company','An active UID keeps company selected');
   await uid.fill('');
   await type.selectOption('');
   assert.equal(await type.evaluate(el=>el.validity.valueMissing),true,'No UID does not supply an automatic type');
   await uid.evaluate(el=>{el.value='ATU87654321';el.dispatchEvent(new Event('change',{bubbles:true}));});
   assert.equal(await type.inputValue(),'company','Programmatic UID changes also assign company');
   await page.locator('[name=uid_absence_reason]').selectOption('association');
   await type.selectOption('association');
   assert.equal(await type.inputValue(),'association','Unused disabled UID does not force company');
   assert.equal(await uid.evaluate(el=>new FormData(el.form).has('uid_number')),false);
   await page.goto('http://customer-types.test/form/new?uid=ATU12345678');
   assert.equal(await type.inputValue(),'company','Restored UID assigns company on initial render');
   await page.goto('http://customer-types.test/form/new');
   await type.locator('option[value=company]').evaluate(el=>el.remove());
   await uid.fill('ATU12345678');
   assert.equal(await type.evaluate(el=>el.validity.customError),true,'Unavailable company blocks inconsistent creation');
  }
  assert.deepEqual(errors,[]);
  console.log('Customer types browser: 4 widths, settings states, form values, keyboard and overflow passed.');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
