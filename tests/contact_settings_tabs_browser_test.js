'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
 try{
  const page=await browser.newPage({viewport:{width:1400,height:1100}}); const errors=[];let posted='';
  page.on('pageerror',error=>errors.push(error.message));
  const fixture=path.join(__dirname,'support/contact_settings_page.php');
  async function routePage(route){
   const req=route.request(),url=new URL(req.url());
   if(req.method()==='POST'){posted=req.postData();return route.fulfill({contentType:'text/html',body:'Gespeichert'});}
   if(url.pathname.replace(/\/$/,'')==='/system/settings/contacts')return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[fixture,url.search.slice(1)])});
   const file=path.join(__dirname,'../public',url.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  }
  await page.route('**/*',routePage);
  const url='http://contacts.test/system/settings/contacts/?edit=contact&id=4#contact-editor';
  await page.goto(url);
  assert.equal(await page.getByRole('tab').count(),4);
  const form=page.locator('.wc-contact-editor-form');
  assert.equal(await form.isVisible(),true);
  assert.equal(await page.locator('[data-contact-panel]:visible').count(),1);
  assert.equal(await page.locator('#contact-list').evaluate(e=>e.open),false);
  await form.locator('[name="first_name"]').fill('Geändert');
  await page.getByRole('tab',{name:'Abteilungen & Auftragsmail',exact:true}).click();
  assert.equal(await page.locator('#departments').isVisible(),true);
  await page.getByRole('tab',{name:'Verantwortlichkeiten',exact:true}).click();
  assert.equal(await page.locator('.w-responsibility-matrix').isVisible(),true);
  await page.goBack();assert.equal(await page.locator('#departments').isVisible(),true);
  await page.goBack();assert.equal(await form.locator('[name="first_name"]').inputValue(),'Geändert');
  await page.getByRole('tab',{name:'Ansprechpartner',exact:true}).focus();
  await page.keyboard.press('End');assert.equal(await page.getByRole('tab',{name:'Rollen',exact:true}).getAttribute('aria-selected'),'true');
  await page.keyboard.press('Home');assert.equal(await form.isVisible(),true);
  await page.locator('#contact-pdf-settings > summary').click();
  await form.locator('[name="signature_height_mm"]').fill('60');
  await page.locator('#contact-pdf-settings > summary').click();
  await form.getByRole('button',{name:'Ansprechpartner speichern',exact:true}).click();
  assert.equal(await page.locator('#contact-pdf-settings').evaluate(e=>e.open),true,'Invalid folded field is revealed');
  await form.locator('[name="signature_height_mm"]').fill('12');
  for(const width of [1400,390]){
   await page.setViewportSize({width,height:1100});
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'No page overflow '+width);
   if(width===1400){
    for(const names of [['salutation','first_name','last_name'],['email','phone','mobile'],['area_id','department_id','role_id']]){
     const boxes=await Promise.all(names.map(name=>form.locator(`[name="${name}"]`).boundingBox()));
     assert.ok(boxes.every(box=>Math.abs(box.y-boxes[0].y)<2),'Aligned '+names.join('/'));
    }
   }
   for(const key of ['departments','areas','roles','contacts']){
    await page.locator(`[data-contact-tab="${key}"]`).click();
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,key+' fits '+width);
   }
  }
  await page.setViewportSize({width:1400,height:1100});
  await page.locator('#contact-pdf-settings > summary').click();
  await page.screenshot({path:'/private/tmp/contact-settings-tabs.png',fullPage:true});
  const data=await form.evaluate(f=>Array.from(new FormData(f).entries()).filter(([,v])=>typeof v==='string'));
  const fields=Object.fromEntries(data);
  for(const key of ['id','name','role_title','first_name','last_name','salutation','area_id','department_id','role_id','function_title','email','phone','mobile','sort_order','signature_text','existing_photo_path','existing_signature_svg_path','signature_height_mm','signature_offset_y_mm'])assert.ok(key in fields,'Form preserves '+key);
  assert.equal(fields.id,'4');assert.equal(fields.signature_height_mm,'12');assert.equal(fields.first_name,'Geändert');
  await Promise.all([page.waitForNavigation(),form.getByRole('button',{name:'Ansprechpartner speichern',exact:true}).click()]);
  assert.ok(posted.includes('Geändert'),'Changed data submitted');
  for(const [suffix,selector] of [['?edit=area&id=1','#areas'],['?edit=role&id=1','#roles'],['?edit=contact&id=4#contact-responsibilities','#contact-responsibilities'],['#departments','#departments']]){
   await page.goto('http://contacts.test/system/settings/contacts/'+suffix);assert.equal(await page.locator(selector).isVisible(),true,'Deep link '+suffix);
  }
  await page.goto(url);
  await page.locator('#contact-list > summary').click();
  await page.getByRole('link',{name:'Mitarbeiter anlegen',exact:true}).click();
  assert.equal(await form.locator('[name="id"]').inputValue(),'0','New contact never reuses edited ID');
  assert.equal(await form.locator('[name="first_name"]').inputValue(),'');
  await page.goto('http://contacts.test/system/settings/contacts/?edit=contact&id=4&linked=1');
  await page.locator('#contact-pdf-settings > summary').click();
  assert.equal(await page.locator('#contactUserSignature').getAttribute('readonly'),'');
  assert.equal(await form.locator('[name="signature_text"]').count(),1);
  await page.goto('http://contacts.test/system/settings/contacts/?edit=contact&id=4&hierarchy=1#contact-editor');
  assert.equal(await page.locator('#contactAreaDerived').inputValue(),'Lagerlogistik','Department area displayed instead of old employee area');
  assert.equal(await form.locator('[name="area_id"]').inputValue(),'1','Legacy field preserved for compatibility');
  await page.locator('#contactDepartment').selectOption('');
  assert.equal(await page.locator('#contactAreaDerived').inputValue(),'Noch nicht zugeordnet','Changing department updates derived display');
  await page.locator('#contact-responsibilities > summary').click();
  assert.equal(await page.locator('#contact-responsibilities [name="responsibility_dispatchers[]"]').count(),0,'No conflicting person area editor with new hierarchy');
  assert.equal(await page.locator('#contact-responsibilities').getByRole('link',{name:'Abteilungszuordnung bearbeiten'}).count(),1);
  assert.deepEqual(errors,[]);
  const noJs=await browser.newContext({javaScriptEnabled:false});const fallback=await noJs.newPage();await fallback.route('**/*',routePage);await fallback.goto(url);
  assert.equal(await fallback.locator('[data-contact-panel]:visible').count(),4,'No-JS sections remain accessible');await noJs.close();
  console.log('Contact settings tabs, direct links, keyboard/history, retained values, validation, creation, signatures and responsive layout passed');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
