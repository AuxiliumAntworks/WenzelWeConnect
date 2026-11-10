'use strict';
// Nutzerauftrag 09.11.2026: settings fields of the optional cover arrangement (annual template only).
// Runs against tests/support/cover_position_http_router.php with a synthetic database only.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
 const base=process.env.WECONNECT_COVER_HTTP||'http://127.0.0.1:8841';
 assert.ok(base.startsWith('http://127.0.0.1:'));
 const out=process.env.WECONNECT_COVER_EVIDENCE;
 try{
  const page=await (await browser.newContext({viewport:{width:1440,height:1050}})).newPage();
  await page.goto(base+'/fixture-login?actor=1');
  const url=base+'/system/offers/blocks/?edit=1&cover=1&pdf_template=11';
  await page.goto(url);await page.locator('#cover-heading_position-11').waitFor();
  const panel=page.locator('#block-pdf-panel-11');
  const ids=['heading_position','customer_logo_position','heading_custom_left_mm','heading_custom_top_mm','heading_custom_label','heading_custom_font_size_pt','parties_layout','parties_company_left_mm','parties_customer_label','parties_company_label'].map(k=>'#cover-'+k+'-11');
  // Defaults keep the previous cover.
  assert.equal(await page.locator(ids[0]).inputValue(),'top_left');
  assert.equal(await page.locator(ids[1]).inputValue(),'below_address');
  assert.equal(await page.locator(ids[6]).inputValue(),'customer');assert.equal(await page.locator(ids[4]).inputValue(),'Angebot:');assert.equal(await page.locator(ids[5]).inputValue(),'7');
  assert.equal(await page.locator(ids[2]).inputValue(),'128');assert.equal(await page.locator(ids[3]).inputValue(),'55');
  assert.equal(await page.locator(ids[8]).inputValue(),'zwischen');assert.equal(await page.locator(ids[9]).inputValue(),'und');
  // Daily template does not offer the annual arrangement.
  await page.goto(base+'/system/offers/blocks/?edit=1&cover=1&pdf_template=12');
  assert.equal(await page.locator('#cover-heading_position-12').count(),0);
  await page.goto(url);await page.locator(ids[0]).waitFor();
  await page.locator(ids[0]).selectOption('custom');await page.locator(ids[1]).selectOption('top_left');await page.locator(ids[6]).selectOption('customer_and_company');
  await page.locator(ids[7]).fill('120');
  await panel.getByRole('button',{name:'Vorlageneinstellung speichern'}).click();await panel.locator('[role="status"]').filter({hasText:'gespeichert'}).waitFor();
  await page.reload();
  assert.equal(await page.locator(ids[0]).inputValue(),'custom');assert.equal(await page.locator(ids[1]).inputValue(),'top_left');assert.equal(await page.locator(ids[6]).inputValue(),'customer_and_company');assert.equal(await page.locator(ids[4]).inputValue(),'Angebot:');
  for(const width of [1440,390,320]){
   await page.setViewportSize({width,height:1050});
   await page.locator(ids[0]).scrollIntoViewIfNeeded();
   const boxes=await page.locator(ids.join(',')).evaluateAll(es=>es.map(e=>{const r=e.getBoundingClientRect();return {id:e.id,x:r.x,y:r.y,h:r.height}}));
   const byId=Object.fromEntries(boxes.map(b=>[b.id,b]));
   const pairs=[[0,1],[2,3],[4,5],[6,7],[8,9]].map(([a,b])=>[byId[ids[a].slice(1)],byId[ids[b].slice(1)]]);
   for(const [a,b] of pairs){
    if(width===1440){assert.ok(Math.abs(a.y-b.y)<1,'pair aligned '+a.id);assert.ok(b.x>a.x);}
    else assert.ok(b.y>a.y,'single column '+a.id);
   }
   assert.ok(boxes.every(b=>b.h>=44),'44 px controls');
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'no horizontal scroll');
   assert.equal(await page.locator('.wc-page-header__back').count(),1);
   if(out){await panel.screenshot({path:out+'/settings-fields-'+width+'.png'});}
  }
  console.log('PASS: cover arrangement fields default to the previous cover, annual only, save/reload, aligned pairs on desktop, one column on mobile, 44 px, no overflow.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
