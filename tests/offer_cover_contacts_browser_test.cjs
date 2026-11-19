'use strict';
// Nutzerauftrag 12.11.2026: Deckblatt-Einstellung „Kunde und Ansprechpartner“ (nur Jahresofferte).
// Runs against tests/support/cover_position_http_router.php with a synthetic database only.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
 const base=process.env.WECONNECT_COVER_HTTP||'http://127.0.0.1:8857';
 assert.ok(base.startsWith('http://127.0.0.1:'));
 const out=process.env.WECONNECT_COVER_EVIDENCE;
 try{
  const page=await (await browser.newContext({viewport:{width:1440,height:1050}})).newPage();
  await page.goto(base+'/fixture-login?actor=1');
  const url=base+'/system/offers/blocks/?edit=1&cover=1&pdf_template=11';
  const id=k=>'#cover-'+k+'-11';
  await page.goto(url);await page.locator(id('parties_layout')).waitFor();
  const panel=page.locator('#block-pdf-panel-11');
  // New option and label pair with defaults; previous cover stays selected.
  assert.equal(await page.locator(id('parties_layout')).inputValue(),'customer');
  assert.equal(await page.locator(id('parties_layout')+' option[value="customer_and_contacts"]').textContent(),'Kunde und Ansprechpartner');
  assert.equal(await page.locator(id('parties_contacts_customer_label')).inputValue(),'Kunde');
  assert.equal(await page.locator(id('parties_contacts_label')).inputValue(),'Ansprechpartner');
  // Daily template does not offer it.
  await page.goto(base+'/system/offers/blocks/?edit=1&cover=1&pdf_template=12');
  assert.equal(await page.locator('#cover-parties_contacts_label-12').count(),0);
  await page.goto(url);await page.locator(id('parties_layout')).waitFor();
  await page.locator(id('parties_layout')).selectOption('customer_and_contacts');
  await panel.getByRole('button',{name:'Vorlageneinstellung speichern'}).click();await panel.locator('[role="status"]').filter({hasText:'gespeichert'}).waitFor();
  await page.reload();
  assert.equal(await page.locator(id('parties_layout')).inputValue(),'customer_and_contacts');
  assert.equal(await page.locator(id('parties_contacts_label')).inputValue(),'Ansprechpartner');
  // The following general fields keep their pairs (no shift by the new fields).
  const pairs=[['parties_layout','parties_company_left_mm'],['parties_customer_label','parties_company_label'],['parties_contacts_customer_label','parties_contacts_label'],['left_mm','top_mm'],['title_gap_mm','recipient_gap_mm']];
  for(const width of [1440,390,320]){
   await page.setViewportSize({width,height:1050});
   await page.locator(id('parties_layout')).scrollIntoViewIfNeeded();
   for(const [a,b] of pairs){
    const ra=await page.locator(id(a)).boundingBox(),rb=await page.locator(id(b)).boundingBox();
    if(width===1440){assert.ok(Math.abs(ra.y-rb.y)<1,'pair aligned '+a);assert.ok(rb.x>ra.x,'pair order '+a);}
    else assert.ok(rb.y>ra.y,'single column '+a);
    assert.ok(ra.height>=44 && rb.height>=44,'44 px controls '+a);
   }
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'no horizontal scroll');
   assert.equal(await page.locator('.wc-page-header__back').count(),1);
   if(out){await page.locator(id('parties_layout')).scrollIntoViewIfNeeded();await page.screenshot({path:out+'/einstellungen-'+width+'.png'});}
  }
  console.log('PASS: contacts column option and label pair, annual only, save/reload, aligned pairs incl. following fields on desktop, one column on mobile, 44 px, no overflow, one back link.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
