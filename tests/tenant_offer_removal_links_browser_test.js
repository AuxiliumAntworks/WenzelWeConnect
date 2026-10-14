const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{
 const out=process.env.REMOVAL_LINK_VISUAL_DIR;assert.ok(out);const browser=await chromium.launch({headless:true});
 try{
  const page=await browser.newPage(),errors=[],checks=[],transitions=[];page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',route=>{
   const u=new URL(route.request().url());
   if(u.pathname==='/system/offers/show'){
    const html=execFileSync('php',[path.join(__dirname,'support/tenant_offer_removal_links_preview.php'),JSON.stringify(Object.fromEntries(u.searchParams))],{encoding:'utf8'});
    assert.ok(!/Warning:|Fatal error:/.test(html),html);return route.fulfill({contentType:'text/html',body:html});
   }
   if(u.pathname==='/system/offers/remove-block'){const result=JSON.parse(execFileSync('php',[path.join(__dirname,'tenant_offer_removal_controller_test.php'),'browser',JSON.stringify(Object.fromEntries(u.searchParams))],{encoding:'utf8'}));if(result.refreshed){transitions.push(result);assert.equal(result.saved,false);assert.equal(result.called,null);assert.equal(result.status,303);return route.fulfill({contentType:'application/json',body:JSON.stringify(result)});}return route.fulfill({contentType:'application/json',body:JSON.stringify(result)});}
   const file=path.join(__dirname,'../public',u.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  for(const width of [1440,390])for(const name of ['normal','long','empty','locked','intermodal']){
   await page.setViewportSize({width,height:1000});let expected;
   for(const variant of ['before','after']){
    await page.goto('http://removal.test/system/offers/show?'+new URLSearchParams({...(name==='normal'?{}:{[name]:'1'}),...(variant==='before'?{baseline:'1'}:{signed:'1'})}));await page.waitForLoadState('networkidle');
    await page.addStyleTag({content:'*,*::before,*::after{animation:none!important;transition:none!important;caret-color:transparent!important}'});await page.mouse.move(0,0);await page.evaluate(()=>document.activeElement.blur());
    assert.equal(await page.locator('header .wc-page-header__back').count(),1);
    assert.equal(await page.locator('header .wc-page-header__back').getAttribute('href'),'/system/offers/');
    const geometry=await page.locator('header,h1,h2,h3,td,label,select,input:not([type=hidden]),button,a').evaluateAll(es=>es.map(e=>{const r=e.getBoundingClientRect();return {tag:e.tagName,text:e.textContent.trim(),box:[r.x,r.y,r.width,r.height]};}));
    if(variant==='before')expected=geometry;else assert.deepEqual(geometry,expected,`${name}/${width} changed visible layout`);
    if(name!=='empty')assert.ok(await page.locator('#offer-blocks td').count()>0);
    if(variant==='after'){for(const link of await page.locator('a[href^="/system/offers/remove-block?"]').all()){const u=new URL(await link.getAttribute('href'),'http://removal.test');assert.ok(u.searchParams.get('tenant_context')&&u.searchParams.get('tenant_signature'));assert.equal(u.searchParams.get('tenant'),'1');}}
    await page.screenshot({path:path.join(out,`${variant}-${width}-${name}.png`),fullPage:true,animations:'disabled'});
    if(width===390&&name!=='empty'){const card=page.locator('#offer-blocks .w-table-card').first();await card.evaluate(e=>e.scrollLeft=e.scrollWidth);const box=await card.boundingBox(),last=await card.locator('td').last().boundingBox();assert.ok(last.x+last.width<=box.x+box.width+2);}
   }
   checks.push({width,case:name,geometry_equal:true});
  }
  for(const keyboard of [false,true]){
   await page.setViewportSize({width:1440,height:1000});await page.goto('http://removal.test/system/offers/show?signed=1&intermodal=1');await page.waitForLoadState('networkidle');
   const link=page.locator('a[href^="/system/offers/remove-block?"]').first();
   const response=page.waitForResponse(r=>new URL(r.url()).pathname==='/system/offers/remove-block');
   if(keyboard){await link.focus();await link.press('Enter');}else await link.click();
   const payload=await (await response).json();assert.equal(payload.saved,true);assert.equal(payload.called[0],1);assert.equal(payload.called[1],1);assert.equal(payload.called[2],9);assert.equal(payload.called[4],31);assert.equal(payload.redirect,'/system/offers/show?tenant=1&id=9&saved=1#offer-blocks');
  }
  for(const width of [1440,390]){await page.setViewportSize({width,height:1000});await page.goto('http://removal.test/system/offers/show?error=1');await page.waitForLoadState('networkidle');assert.equal(await page.locator('header .wc-page-header__back').count(),1);assert.equal(await page.locator('[role=alert]').count(),1);assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));await page.screenshot({path:path.join(out,'error-'+width+'.png'),fullPage:true,animations:'disabled'});}
  for(const width of [1440,390]){
   await page.setViewportSize({width,height:1000});
   // Capture the actual controller redirect, then render its target in the isolated fixture.
   await page.goto('http://removal.test/system/offers/show?intermodal=1');await page.waitForLoadState('networkidle');
   const old=page.locator('a[href^="/system/offers/remove-block?"]').first();
   const firstResponse=page.waitForResponse(r=>new URL(r.url()).pathname==='/system/offers/remove-block');
   if(width===390){await old.focus();await old.press('Enter');}else await old.click();
   const first=await (await firstResponse).json();assert.equal(first.status,303);assert.equal(first.called,null);assert.equal(first.saved,false);
   await page.goto('http://removal.test'+first.redirect.replace('#offer-blocks','&signed=1#offer-blocks'));await page.waitForLoadState('networkidle');
   assert.equal(await page.locator('#offer-blocks [role=status]').count(),1);
   assert.match(await page.locator('#offer-blocks [role=status]').innerText(),/Es wurde kein Baustein entfernt/);
   assert.equal(await page.locator('header .wc-page-header__back').count(),1);
   assert.equal(await page.locator('header .wc-page-header__back').getAttribute('href'),'/system/offers/');
   const notice=await page.locator('#offer-blocks [role=status]').boundingBox();assert.ok(notice.x>=0&&notice.x+notice.width<=width+1);
   await page.screenshot({path:path.join(out,'refresh-'+width+'.png'),fullPage:true,animations:'disabled'});
   const renewed=page.locator('a[href^="/system/offers/remove-block?"]').first();
   const response=page.waitForResponse(r=>new URL(r.url()).pathname==='/system/offers/remove-block');
   await renewed.click();const result=await (await response).json();assert.equal(result.saved,true);assert.equal(result.refreshed,null);
   for(const state of ['empty','locked','long']){
    await page.goto('http://removal.test/system/offers/show?'+new URLSearchParams({[state]:'1',remove_link_refreshed:'1',signed:'1'}));await page.waitForLoadState('networkidle');
    assert.equal(await page.locator('#offer-blocks [role=status]').count(),1);
    await page.screenshot({path:path.join(out,`refresh-${width}-${state}.png`),fullPage:true,animations:'disabled'});
   }
  }
  assert.equal(transitions.length,2);assert.ok(transitions.every(r=>r.refreshed.join(',')==='1,1,9,31'&&!r.saved&&r.called===null));
  fs.writeFileSync(path.join(out,'transition-checks.json'),JSON.stringify(transitions.map(r=>({status:r.status,refreshed:r.refreshed,saved:r.saved,called:r.called,redirect:r.redirect})),null,2));
  assert.deepEqual(errors,[]);fs.writeFileSync(path.join(out,'browser-checks.json'),JSON.stringify(checks,null,2));console.log('Removal links: ten original/signed desktop/mobile pairs, visible order and numbering, unchanged shared back action and mobile action reachability passed.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
