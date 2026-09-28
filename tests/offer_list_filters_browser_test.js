'use strict';
const assert=require('node:assert/strict');const path=require('node:path');const fs=require('node:fs');const {execFileSync}=require('node:child_process');const {chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});try{
 const page=await browser.newPage({viewport:{width:1440,height:1000}});const errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.route('**/*',route=>{const u=new URL(route.request().url());if(u.pathname==='/system/offers')return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/offer_list_filters_page.php'),u.search.slice(1)])});const file=path.join(__dirname,'../public',u.pathname);if(fs.existsSync(file)&&fs.statSync(file).isFile())return route.fulfill({path:file});return route.abort();});
 await page.goto('http://offers.test/system/offers?scope=mine&status=sent&q=Transport&sales_id=contact%3A2');
 const expectedStyleVersion=require('node:crypto').createHash('sha256').update(fs.readFileSync(path.join(__dirname,'../public/assets/admin/mobile-entity-lists.css'))).digest('hex').slice(0,16);
 assert.equal(await page.locator('link[href*="mobile-entity-lists.css"]').getAttribute('href'), '/assets/admin/mobile-entity-lists.css?v='+expectedStyleVersion, 'CSS URL follows actual file content to bypass stale CDN entries');
 const actionbar=page.locator('.w-offers-actionbar');
 for (const width of [1440,375]) {
  await page.setViewportSize({width,height:1000});
  const background=await actionbar.evaluate(el=>getComputedStyle(el).backgroundImage);
  assert.ok(background.startsWith('radial-gradient('),'Action surface retains its light accent at '+width);
  assert.ok(background.includes('145deg')&&background.includes('65%'),'Action surface retains the shared blue gradient');
 }
 await page.setViewportSize({width:1440,height:1000});
 await page.locator('#offersFilterForm [name=dispatcher_id]').selectOption('contact:1');
 await page.waitForURL(u=>u.searchParams.get('dispatcher_id')==='contact:1');
 assert.equal(new URL(page.url()).searchParams.get('sales_id'),'contact:2');assert.equal(new URL(page.url()).searchParams.get('q'),'Transport');assert.equal(new URL(page.url()).searchParams.get('scope'),'mine');assert.equal(new URL(page.url()).searchParams.get('page'),'1');
 await page.locator('#offersFilterForm [name=processor_id]').selectOption('contact:3');await page.waitForURL(u=>u.searchParams.get('processor_id')==='contact:3');
 assert.deepEqual(await page.locator('#offersFilterForm [name=sales_id] option').allTextContents(),['Alle','Außen, Anna','Müller, Jörg']);
 assert.equal(await page.locator('#offersFilterForm [name=dispatcher_id]').inputValue(),'contact:1');
 const heights=await page.locator('#offersFilterForm input:not([type=hidden]),#offersFilterForm select:not([hidden])').evaluateAll(els=>els.map(e=>e.getBoundingClientRect().height));assert.equal(new Set(heights).size,1,'Equal field heights');
 const people=page.locator('.w-offer-person-filters select');
 assert.deepEqual(await people.evaluateAll(els=>els.map(e=>e.name)),['processor_id','sales_id','dispatcher_id']);
 for(const width of [1440,1024,768]) {
  await page.setViewportSize({width,height:1000});
  const boxes=await people.evaluateAll(els=>els.map(e=>({top:e.getBoundingClientRect().top,width:e.getBoundingClientRect().width})));
  assert.ok(boxes.every(b=>Math.abs(b.top-boxes[0].top)<1),'Person filters share desktop row at '+width);
  assert.ok(boxes.every(b=>Math.abs(b.width-boxes[0].width)<1),'Equal person filter widths at '+width);
  const main=await page.locator('.w-offer-main-filters input:not([type=hidden]),.w-offer-main-filters select:not([hidden])').evaluateAll(els=>els.map(e=>({top:e.getBoundingClientRect().top,left:e.getBoundingClientRect().left,width:e.getBoundingClientRect().width})));
  const positions=await people.evaluateAll(els=>els.map(e=>({left:e.getBoundingClientRect().left,width:e.getBoundingClientRect().width})));
  assert.equal(main.length,3);
  assert.ok(main.every(b=>Math.abs(b.top-main[0].top)<1),'Main filters share desktop row at '+width);
  assert.ok(main.every((b,i)=>Math.abs(b.left-positions[i].left)<1&&Math.abs(b.width-positions[i].width)<1),'Both rows use aligned columns at '+width);
  assert.ok(main[0].top<boxes[0].top,'Main filters precede person filters');
  const actions=await page.locator('.w-offer-filter-actions .uk-button').evaluateAll(els=>els.map(e=>({top:e.getBoundingClientRect().top,width:e.getBoundingClientRect().width})));
  assert.ok(Math.abs(actions[0].top-actions[1].top)<1&&actions.every(a=>a.width<250),'Compact filter actions share one row at '+width);
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'No desktop overflow at '+width);
 }
 await page.setViewportSize({width:1440,height:1000});
 const admin=page.locator('.w-offer-list-admin-actions');
 assert.equal(await admin.locator('summary').innerText(),'Verwalten');
 assert.equal(await page.locator('.w-offer-list-footer a[href="/system/offers/trash"]').count(),0,'Trash removed from main action row');
 assert.equal(await admin.locator('a[href="/system/offers/trash"]').count(),1,'Trash appears exactly once in management');
 assert.equal(await admin.locator('a[href="/system/offers/trash"]').isVisible(),false,'Trash starts inside collapsed management');
 assert.equal(await page.locator('.w-offer-list-primary-actions a[href="/system/settings/offer-numbering"]').count(),0,'Settings moved out of primary actions');
 assert.equal(await admin.locator('a[href="/system/settings/offer-numbering"]').count(),1,'Settings is available in management');
 for (const width of [1440,768,375]) {
  await page.setViewportSize({width,height:1000});
  const position=await admin.evaluate(el=>{
   const button=el.querySelector('summary').getBoundingClientRect();
   const footer=el.closest('.w-offers-actionbar').querySelector('.w-offer-list-footer').getBoundingClientRect();
   const analysis=el.parentElement.querySelector('.w-offer-list-analysis').getBoundingClientRect();
   return {right:button.right,expectedRight:el.getBoundingClientRect().right,top:button.top,footerBottom:footer.bottom,analysisTop:analysis.top,analysisLeft:analysis.left,left:footer.left};
  });
  assert.ok(Math.abs(position.right-position.expectedRight)<1,'Management button aligned right at '+width+': '+JSON.stringify(position));
  assert.ok(position.top>=position.footerBottom,'Management button below other actions at '+width);
  assert.ok(Math.abs(position.analysisTop-position.top)<1 && Math.abs(position.analysisLeft-position.left)<1, 'Analysis aligns left on management row at '+width);
  await admin.locator('summary').focus();
  await page.keyboard.press('Enter');
  assert.equal(await admin.locator('a[href="/system/settings/offer-numbering"]').isVisible(),true);
  assert.equal(await admin.locator('a[href="/system/offers/trash"]').isVisible(),true,'Trash available in management on desktop and mobile');
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'Open management has no overflow at '+width);
  await page.keyboard.press('Enter');
 }
 await page.setViewportSize({width:1440,height:1000});
 assert.equal(await admin.getAttribute('open'),null,'Bulk actions initially collapsed');
 await admin.locator('summary').click();
 assert.equal(await admin.locator('form').getAttribute('method'),'post');
 assert.equal(await admin.locator('form').getAttribute('action'),'/system/offers/assign-default-sales');
 assert.equal(await admin.locator('input[name="_csrf"]').count(),1,'Bulk action retains CSRF protection');
 assert.equal(await admin.locator('a[href="/system/sales-assignment-requests"]').isVisible(),true);
 assert.equal(await page.locator('#offersFilterForm form').count(),0,'Bulk POST form is separate from GET filters');
 assert.equal(await admin.locator('button').isVisible(),true);
 await admin.locator('summary').click();
 await page.screenshot({path:'/tmp/weconnect-offer-person-filters-desktop.png'});
 await page.setViewportSize({width:375,height:1000});
 assert.equal(await page.locator('#offersFilterForm [name=processor_id]').isVisible(),true,'Active filters open on mobile');
 const tops=await people.evaluateAll(els=>els.map(e=>e.getBoundingClientRect().top));assert.ok(tops[0]<tops[1]&&tops[1]<tops[2],'Person filters stack on mobile');
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'No mobile overflow');
 await page.screenshot({path:'/tmp/weconnect-offer-person-filters-mobile.png'});
 await page.locator('[data-filter-reset]').click();await page.waitForURL(u=>u.searchParams.has('_filter_reset'));
 assert.equal(new URL(page.url()).searchParams.get('scope'),'mine');assert.equal(await page.locator('#offersFilterForm [name=dispatcher_id]').inputValue(),'');assert.equal(await page.locator('#offersFilterForm [name=sales_id]').inputValue(),'');assert.equal(await page.locator('#offersFilterForm [name=processor_id]').inputValue(),'');
 assert.equal(await page.locator('#offersFilterForm [name=processor_id]').isVisible(),false,'Reset leaves mobile filters collapsed');
 await page.locator('label[for=offersMobileFilterToggle]').click();
 assert.equal(await page.locator('#offersFilterForm [name=processor_id]').isVisible(),true,'Mobile toggle opens filters');
 await page.goto('http://offers.test/system/offers?no_manage=1');
 await page.locator('.w-offer-list-admin-actions summary').click();
 assert.equal(await page.locator('.w-offer-list-admin-actions form').count(),0,'Bulk action stays permission-gated');
 assert.equal(await admin.locator('a[href="/system/offers/trash"]').isVisible(),true,'Existing trash access does not require sales-management permission');
 assert.equal(await page.locator('.w-offer-list-admin-actions a[href="/system/sales-assignment-requests"]').count(),0,'Sales requests stay permission-gated');
 assert.equal(await page.locator('.w-offer-list-admin-actions a[href="/system/settings/offer-numbering"]').isVisible(),true,'Existing settings access remains available');
 for (const query of ['scope=mine', 'scope=all', 'scope=approvals', 'scope=mine&q=Transport', 'scope=mine&no_analytics=1', 'scope=mine&tenant=5', 'scope=mine&tenant=5&no_create=1']) {
  for (const width of [320,390,474,600,760]) {
   await page.setViewportSize({width,height:1000});
   await page.goto('http://offers.test/system/offers?'+query);
   await page.locator('label[for=offersMobileFilterToggle] [uk-icon="settings"] svg').waitFor();
   await page.evaluate(() => document.fonts.ready);
   const toggle = page.locator('label[for=offersMobileFilterToggle]');
   const alignment = await toggle.evaluate(el => {
    const rect = el.getBoundingClientRect();
    return {center:rect.y+rect.height/2, children:Array.from(el.children).map(child=>{const r=child.getBoundingClientRect();return r.y+r.height/2;})};
   });
   assert.ok(alignment.children.every(center=>Math.abs(center-alignment.center)<1), 'Filter label and chevron vertically centered at '+width);
   const buttons = await page.locator('.w-offer-list-footer .uk-button').evaluateAll(els=>els.map(el=>{const r=el.getBoundingClientRect();return {x:r.x,y:r.y,width:r.width,height:r.height,overflow:el.scrollWidth>el.clientWidth+1};}));
   const footer = await page.locator('.w-offer-list-footer').boundingBox();
   for (let i=0;i<buttons.length;i++) {
    const box=buttons[i];
    assert.ok(Math.abs(box.width-(footer.width-8)/2)<1, 'Mobile actions take half a row at '+width);
    assert.ok(box.height>=44 && !box.overflow, 'Button text fits full touch target at '+width+' ('+query+'): '+JSON.stringify(box));
    if(i%2) assert.ok(Math.abs(box.y-buttons[i-1].y)<1 && box.x>buttons[i-1].x, 'Buttons appear in two columns at '+width);
   }
   const analysis = page.locator('.w-offer-list-analysis');
   assert.equal(await analysis.count(), query.includes('no_analytics')||query.includes('tenant=') ? 0 : 1, 'Analytics permission and tenant gate preserved');
   if (await analysis.count()) {
    const a=await analysis.boundingBox(), m=await admin.locator('summary').boundingBox();
    assert.ok(Math.abs(a.y-m.y)<1 && Math.abs(a.x-footer.x)<1 && a.x+a.width<=m.x, 'Analysis left of management on same row');
   }
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'No toolbar overflow at '+width);
   if (query==='scope=mine' && [320,390,474].includes(width)) await page.screenshot({path:'/tmp/weconnect-offer-toolbar-'+width+'.png'});
  }
 }
 assert.deepEqual(errors,[]);console.log('offer list filters browser tests passed');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});
