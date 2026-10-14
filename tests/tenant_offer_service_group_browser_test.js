const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true});
 const out=process.env.GROUP_FORM_VISUAL_DIR;assert.ok(out);fs.mkdirSync(out,{recursive:true});
 try{
  const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',async route=>{
   const u=new URL(route.request().url());
   if(u.pathname==='/system/offers/service-groups'){
    const html=execFileSync('php',[path.join(__dirname,'support/tenant_offer_service_group_preview.php'),JSON.stringify(Object.fromEntries(u.searchParams))],{encoding:'utf8'});
    assert.ok(!/Warning:|Fatal error:/.test(html),html);return route.fulfill({contentType:'text/html',body:html});
   }
   const file=path.join(__dirname,'../public',u.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  const checks=[];
  for(const width of [1440,390])for(const state of [
   {action:'create'},{action:'create',empty:'1'},{action:'create',long:'1',filled:'1'},
   {action:'assign'},{action:'assign',long:'1'},{action:'move_group'},{action:'delete'},
   {action:'delete',empty:'1'},{action:'create',error:'1'},{error_page:'1',error:'1'}
  ]){
   await page.setViewportSize({width,height:900});let before;
   for(const baseline of [true,false]){
    const q=new URLSearchParams({...state,...(baseline?{baseline:'1'}:{})});
    await page.goto('http://groups.test/system/offers/service-groups?'+q);await page.waitForLoadState('networkidle');await page.addStyleTag({content:'*,*::before,*::after{transition:none!important;animation:none!important;caret-color:transparent!important}'});await page.mouse.move(0,0);
    if(state.filled){await page.locator('#service-title').fill('Individuelle Seefracht mit langer Bezeichnung');await page.locator('#service-title').blur();}
    assert.equal(await page.locator('header .wc-page-header__back').count(),1);
    const href=await page.locator('header .wc-page-header__back').getAttribute('href');assert.equal(href,baseline?'/system/offers/show?id=9#offer-blocks':'/system/offers/show?tenant=1&id=9#offer-blocks');
    assert.equal(await page.locator('form .wc-page-header__back').count(),0);
    const geometry=await page.locator('header, h1, h2, main > form, label, select, input:not([type=hidden]), button, [role=alert], main > p').evaluateAll(es=>es.map(e=>{const r=e.getBoundingClientRect();return {tag:e.tagName,text:e.textContent.replace(/\s+/g,' ').trim(),box:[r.x,r.y,r.width,r.height]};}));
    if(baseline)before=geometry;else assert.deepEqual(geometry,before,'Visible layout changed: '+JSON.stringify({width,state}));
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Horizontal page overflow');
    if(!state.error_page){
     assert.equal(await page.locator('[name=tenant_context]').count(),baseline?0:1);
     if(!baseline){const data=await page.locator('form').evaluate(f=>Object.fromEntries(new FormData(f)));assert.ok(data.tenant_context&&data.tenant_signature);assert.equal(data.offer_id,'9');}
     const pair=await page.locator('#service-kind,#service-title,#group-target,#block-before').evaluateAll(es=>es.map(e=>{const r=e.getBoundingClientRect();return {x:r.x,y:r.y,h:r.height};}));
     if(pair.length===2){if(width===1440){assert.equal(pair[0].y,pair[1].y);assert.equal(pair[0].h,pair[1].h);}else assert.ok(pair[1].y>=pair[0].y+pair[0].h);}
    }
    const name=[width,...Object.entries(state).flat()].join('-');await page.screenshot({path:path.join(out,(baseline?'before-':'after-')+name+'.png'),fullPage:true,animations:'disabled',caret:'hide'});
    if(state.action==='assign'){
     await page.locator('#group-target').selectOption('21');
     const option=page.locator('#block-before option[value="31"]');assert.equal(await option.evaluate(e=>e.hidden),false);
     await page.locator('#group-target').selectOption('20');assert.equal(await option.evaluate(e=>e.hidden),true);
    }
   }
   checks.push({width,state,unchanged:true});
  }
  assert.deepEqual(errors,[]);fs.writeFileSync(path.join(out,'checks.json'),JSON.stringify(checks,null,2));
  console.log('20 desktop/mobile states: exact visible geometry, full-page screenshots, single shared header return, hidden signature payload, field alignment, dependent selections and no JS errors passed.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
