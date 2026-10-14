const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{
 const out=process.env.BLOCK_REMOVAL_VISUAL_DIR;assert.ok(out);const browser=await chromium.launch({headless:true});
 try{
  const page=await browser.newPage(),errors=[],checks=[];page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',route=>{
   const u=new URL(route.request().url());
   if(u.pathname==='/system/offers/show'){
    const html=execFileSync('php',[path.join(__dirname,'support/tenant_offer_block_removal_preview.php'),JSON.stringify(Object.fromEntries(u.searchParams))],{encoding:'utf8'});
    assert.ok(!/Warning:|Fatal error:/.test(html),html);return route.fulfill({contentType:'text/html',body:html});
   }
   const file=path.join(__dirname,'../public',u.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  for(const width of [1440,390])for(const name of ['legacy-empty','assigned-child','contact-persons','managed']){
   await page.setViewportSize({width,height:1000});let expected;
   for(const variant of ['before','after']){
    await page.goto('http://removal.test/system/offers/show?'+new URLSearchParams({case:name,variant}));await page.waitForLoadState('networkidle');
    await page.addStyleTag({content:'*,*::before,*::after{animation:none!important;transition:none!important;caret-color:transparent!important}'});await page.mouse.move(0,0);await page.evaluate(()=>document.activeElement.blur());
    assert.equal(await page.locator('header .wc-page-header__back').count(),1);
    assert.equal(await page.locator('header .wc-page-header__back').getAttribute('href'),'/system/offers/');
    const geometry=await page.locator('header,h1,h2,h3,td,label,select,input:not([type=hidden]),button,a').evaluateAll(es=>es.map(e=>{const r=e.getBoundingClientRect();return {tag:e.tagName,text:e.textContent.trim(),box:[r.x,r.y,r.width,r.height]};}));
    if(variant==='before')expected=geometry;else assert.deepEqual(geometry,expected,`${name}/${width} changed visible numbering, order or layout`);
    assert.ok(await page.locator('#offer-blocks td').count()>0);
    await page.screenshot({path:path.join(out,`${variant}-${width}-${name}.png`),fullPage:true,animations:'disabled'});
    if(width===390){const card=page.locator('#offer-blocks .w-table-card').first();await card.evaluate(e=>e.scrollLeft=e.scrollWidth);const box=await card.boundingBox(),last=await card.locator('td').last().boundingBox();assert.ok(last.x+last.width<=box.x+box.width+2);}
   }
   checks.push({width,case:name,geometry_equal:true});
  }
  assert.deepEqual(errors,[]);fs.writeFileSync(path.join(out,'browser-checks.json'),JSON.stringify(checks,null,2));console.log('Block removal: eight native reference/result desktop/mobile pairs, visible order and numbering, unchanged shared back action and mobile action reachability passed.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
