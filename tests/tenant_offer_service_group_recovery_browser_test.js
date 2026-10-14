const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true}),out=process.env.GROUP_RECOVERY_VISUAL_DIR;assert.ok(out);fs.mkdirSync(out,{recursive:true});
 try{
  const page=await browser.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',async route=>{
   const u=new URL(route.request().url());
   if(u.pathname==='/system/offers/service-groups'||u.pathname==='/system/offers/show'){
    const fixture=u.pathname.endsWith('/show')?'tenant_offer_group_overview_preview.php':'tenant_offer_service_group_preview.php';
    const html=execFileSync('php',[path.join(__dirname,'support',fixture),JSON.stringify(Object.fromEntries(u.searchParams))],{encoding:'utf8'});
    assert.ok(!/Warning:|Fatal error:/.test(html));return route.fulfill({contentType:'text/html',body:html});
   }
   const f=path.join(__dirname,'../public',u.pathname);return fs.existsSync(f)&&fs.statSync(f).isFile()?route.fulfill({path:f}):route.abort();
  });
  const checks=[];
  for(const width of [1440,390])for(const action of ['create','assign','move_group','template','load_block']){
   await page.setViewportSize({width,height:900});let expected;
   for(const baseline of [true,false]){
    const overview=['template','load_block'].includes(action),query=overview?{tenant:'1',recovery:action}:{action,error:'1',...(baseline?{}:{recovery:'1'})};
    if(baseline)query.baseline='1';
    await page.goto('http://recovery.test/system/offers/'+(overview?'show':'service-groups')+'?'+new URLSearchParams(query));await page.waitForLoadState('networkidle');await page.addStyleTag({content:'*,*::before,*::after{transition:none!important;animation:none!important;caret-color:transparent!important}'});await page.mouse.move(0,0);
    if(baseline){
     if(action==='create'){await page.selectOption('#service-kind','sea');await page.fill('#service-title','Individuelle Seefracht & <lange Bezeichnung>');await page.selectOption('#existing-group','22');}
     if(action==='assign'){await page.selectOption('#group-target','21');await page.selectOption('#block-before','31');}
     if(action==='move_group')await page.selectOption('#group-before','21');
     if(action==='template')await page.selectOption('[name=template_id]','202');
     if(action==='load_block'){await page.selectOption('#block-target-group','21');await page.fill('#offerBlockPickerFilter','1 · Lagerleistungen (Lager)');await page.selectOption('#offerBlockPickerSelect','102');}
     await page.evaluate(()=>document.activeElement?.blur());
    }
    const selector=overview?(action==='template'?'form:has([name=template_id])':'#offerBlockPickerForm'):'main > form';
    const values=await page.locator(selector).evaluate(f=>{const v=Object.fromEntries(new FormData(f));for(const key of ['tenant_context','tenant_signature','group_draft'])delete v[key];return v;});
    if(baseline)expected=values;else assert.deepEqual(values,expected,action+' input loss');
    if(action==='load_block')assert.equal(await page.locator('#offerBlockPickerSubmit').isDisabled(),false);
    assert.equal(await page.locator('header .wc-page-header__back').count(),1);
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
    await page.screenshot({path:path.join(out,(baseline?'before-':'after-')+width+'-'+action+'.png'),fullPage:true,animations:'disabled',caret:'hide'});
   }
   checks.push({width,action,recovered:true});
  }
  // A removed selection stays explicit; it must never silently become a different valid target.
  for(const action of ['create','assign','move_group']){
   await page.goto('http://recovery.test/system/offers/service-groups?'+new URLSearchParams({action,recovery:'1',empty:'1'}));await page.waitForLoadState('networkidle');await page.addStyleTag({content:'*,*::before,*::after{transition:none!important;animation:none!important;caret-color:transparent!important}'});await page.mouse.move(0,0);
   if(action==='create')assert.equal(await page.inputValue('#existing-group'),'22');
   if(action==='assign'){assert.equal(await page.inputValue('#group-target'),'21');assert.equal(await page.inputValue('#block-before'),'31');}
   if(action==='move_group')assert.equal(await page.inputValue('#group-before'),'21');
   assert.ok(await page.locator('option:checked').filter({hasText:'Nicht mehr verfügbar'}).count()>0);
  }
  await page.goto('http://recovery.test/system/offers/service-groups?action=assign&recovery=1&moved_target=1');await page.waitForLoadState('networkidle');assert.equal(await page.inputValue('#block-before'),'31');assert.match(await page.locator('#block-before option:checked').textContent(),/Nicht mehr verfügbar/);
  assert.deepEqual(errors,[]);fs.writeFileSync(path.join(out,'checks.json'),JSON.stringify(checks,null,2));
  console.log('10 desktop/mobile recovery states: form values retained, authorized template/block/group selection restored, removed choices explicit, header return and overflow checked.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
