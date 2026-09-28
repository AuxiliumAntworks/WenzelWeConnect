'use strict';
const assert=require('node:assert/strict'), fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
 try {for(const width of [1400,390]) {
  const page=await browser.newPage({viewport:{width,height:1100}});const errors=[];let posted='';
  page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',route=>{
   const request=route.request(),url=new URL(request.url());
   if(request.method()==='POST'){posted=request.postData();return route.fulfill({contentType:'text/html',body:'Gespeichert'});}
   const fixture=url.pathname==='/offer'?'offer_contact_departments_page.php':url.pathname==='/settings'?'contact_settings_page.php':null;
   if(fixture)return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[path.join(__dirname,'support',fixture),url.search.slice(1)])});
   const file=path.join(__dirname,'../public',url.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  await page.goto('http://departments.test/settings?edit=contact&departments=1');
  await page.locator('[name="contact_departments[dispatcher][]"][value="11"]').check();
  await page.locator('[name="contact_departments[processor][]"][value="10"]').check();
  let fields=await page.locator('.wc-contact-editor-form').evaluate(f=>[...new FormData(f)]);
  assert.ok(fields.some(([key,value])=>key==='contact_departments[dispatcher][]'&&value==='11'));
  assert.ok(fields.some(([key,value])=>key==='contact_departments[processor][]'&&value==='10'));
  assert.equal(await page.locator('#contactDepartment').inputValue(),'10','Main department retained');
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Settings fit viewport');
  if(process.env.DEPARTMENT_SCREENSHOTS)await page.screenshot({path:path.join(process.env.DEPARTMENT_SCREENSHOTS,'settings-'+width+'.png'),fullPage:true});
  await page.goto('http://departments.test/offer');
  const dispatcher=page.locator('#offer-department-dispatcher-3'),processor=page.locator('#offer-department-processor-1');
  assert.equal(await dispatcher.inputValue(),'10','Persisted department selected');
  await dispatcher.selectOption('11');await processor.selectOption('11');
  await page.getByText('Leitung B · Lagerlogistik',{exact:true}).waitFor();
  assert.match(await page.locator('[data-derived-order-mails]').textContent(),/Intermodal · contact6@example.test/);
  assert.doesNotMatch(await page.locator('[data-derived-order-mails]').textContent(),/contact5/);
  await dispatcher.selectOption('');
  assert.equal(await dispatcher.evaluate(e=>e.checkValidity()),false,'Ambiguous department must be chosen');
  await dispatcher.selectOption('11');
  const check=page.locator('[data-offer-dispatcher][value="3"]');
  await check.uncheck();assert.equal(await dispatcher.isDisabled(),true);
  await check.check();assert.equal(await dispatcher.inputValue(),'11','Toggle retains choice');
  const processorCard=processor.locator('xpath=ancestor::section');
  await processorCard.locator('[data-offer-contact-search]').fill('contact8@example.test');
  assert.ok(await processorCard.locator('[data-offer-contact-choice]:visible').count()>=2,'Search retains selected contact and matching candidate');
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Offer fits viewport');
  if(process.env.DEPARTMENT_SCREENSHOTS)await page.screenshot({path:path.join(process.env.DEPARTMENT_SCREENSHOTS,'offer-'+width+'.png'),fullPage:true});
  await page.getByRole('button',{name:'Speichern',exact:true}).click();
  await page.waitForURL('**/offer');
  assert.equal(new URLSearchParams(posted).get('wenzel_contact_departments[dispatcher][3]'),'11');
  assert.equal(new URLSearchParams(posted).get('wenzel_contact_departments[processor][1]'),'11');
  assert.deepEqual(errors,[]);await page.close();
 }
 console.log('Department settings and offer UI: desktop/mobile, independent roles, search, validation, live derivations and POST passed');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
