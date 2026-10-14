const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true}),out=process.env.GROUP_OVERVIEW_VISUAL_DIR;assert.ok(out);fs.mkdirSync(out,{recursive:true});
 try{
  const page=await browser.newPage(),errors=[],checks=[];page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',async route=>{
   const u=new URL(route.request().url());
   if(u.pathname==='/system/offers/show'){
    const html=execFileSync('php',[path.join(__dirname,'support/tenant_offer_group_overview_preview.php'),JSON.stringify(Object.fromEntries(u.searchParams))],{encoding:'utf8'});
    assert.ok(!/Warning:|Fatal error:/.test(html),html);return route.fulfill({contentType:'text/html',body:html});
   }
   const file=path.join(__dirname,'../public',u.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  for(const width of [1440,390])for(const [name,state] of Object.entries({normal:{},long:{long:'1'},empty:{empty:'1'},locked:{locked:'1'}})){
   await page.setViewportSize({width,height:1000});let before;
   for(const variant of ['before','legacy','after']){
    const q=new URLSearchParams({...state,...(variant==='before'?{baseline:'1'}:variant==='after'?{tenant:'1'}:{})});
    await page.goto('http://groups.test/system/offers/show?'+q);await page.waitForLoadState('networkidle');
    assert.equal(await page.locator('header .wc-page-header__back').count(),1);assert.equal(await page.locator('header .wc-page-header__back').getAttribute('href'),'/system/offers/');
    const geometry=await page.locator('header,h1,h2,h3,td,label,select,input:not([type=hidden]),button,a').evaluateAll(es=>es.map(e=>{const r=e.getBoundingClientRect();return {tag:e.tagName,text:e.textContent.trim(),box:[r.x,r.y,r.width,r.height]};}));
    if(variant==='before')before=geometry;else assert.deepEqual(geometry,before,`Visible area changed ${width}/${name}/${variant}`);
    const forms=page.locator('form[action="/system/offers/service-groups"]');assert.equal(await forms.count(),name==='locked'?0:name==='empty'?3:16);
    if(variant==='after'&&name!=='locked'){
     for(const form of await forms.all()){assert.equal(await form.locator('[name=tenant_context]').count(),1);assert.equal(await form.locator('[name=tenant_signature]').count(),1);}
     for(const link of await page.locator('a[href^="/system/offers/service-groups"],[data-assign-url]').all()){
      const url=await link.getAttribute('href')||await link.getAttribute('data-assign-url');assert.equal(new URL(url,'http://groups.test').searchParams.get('tenant'),'1');
     }
    }else assert.equal(await page.locator('[name=tenant_context]').count(),0);
    if(variant!=='legacy')await page.screenshot({path:path.join(out,`${variant}-${width}-${name}.png`),fullPage:true,animations:'disabled',caret:'hide'});
    if(width===390 && name!=='empty'){
     const card=page.locator('#offer-blocks .w-table-card').first();
     await card.evaluate(e=>e.scrollLeft=e.scrollWidth);
     const last=await card.locator('td').last().boundingBox(),box=await card.boundingBox();assert.ok(last.x+last.width<=box.x+box.width+2,'Mobile actions cannot be reached by horizontal scrolling');
     if(variant!=='legacy')await card.screenshot({path:path.join(out,`${variant}-${width}-${name}-actions.png`),animations:'disabled',caret:'hide'});
     await card.evaluate(e=>e.scrollLeft=0);
    }
   }
   checks.push({width,state:name,geometry_equal:true,document_width:await page.evaluate(()=>document.documentElement.scrollWidth)});
  }
  // Exercise the real pointer/keyboard code and button submission, retaining hidden binding fields.
  await page.setViewportSize({width:1440,height:1000});await page.goto('http://groups.test/system/offers/show?tenant=1');await page.waitForLoadState('networkidle');
  await page.evaluate(()=>{window.captured=[];document.querySelectorAll('form').forEach(f=>{f.onsubmit=null;f.addEventListener('submit',e=>{e.preventDefault();window.captured.push(Object.fromEntries(new FormData(f,e.submitter)));});});});
  const assertPayload=async action=>{const p=await page.evaluate(()=>window.captured.at(-1));assert.equal(p.action,action);assert.equal(p.offer_id,'9');assert.ok(p._csrf&&p.tenant_context&&p.tenant_signature&&p.revision);return p;};
  await page.locator('form:has([name=action][value=restore]) button').click();await assertPayload('restore');
  await page.locator('form:has([name=action][value=move_arrow]) button:enabled').first().click();const arrow=await assertPayload('move_arrow');assert.ok(['up','down'].includes(arrow.direction));
  await page.locator('form:has([name=action][value=template]) button[type=submit]').click();await assertPayload('template');
  await page.locator('#offerBlockPickerSelect').selectOption('102');await page.locator('#offerBlockPickerSubmit').click();const block=await assertPayload('load_block');assert.equal(block.block_id,'102');
  const source=page.locator('[data-service-row="30"] [data-service-handle]'),target=page.locator('[data-service-row="21"]');
  await source.scrollIntoViewIfNeeded();const a=await source.boundingBox(),b=await target.boundingBox();await page.mouse.move(a.x+a.width/2,a.y+a.height/2);await page.mouse.down();await page.mouse.move(b.x+120,b.y+b.height/2,{steps:12});await page.mouse.up();const moved=await assertPayload('assign');assert.equal(moved.block_id,'30');assert.equal(moved.group_id,'21');
  const count=await page.evaluate(()=>window.captured.length);await page.mouse.move(a.x+a.width/2,a.y+a.height/2);await page.mouse.down();await page.keyboard.press('Escape');await page.mouse.up();assert.equal(await page.evaluate(()=>window.captured.length),count);
  // Keyboard alternative navigates to the existing dialog URL with its explicit tenant.
  const keyboardUrl=await source.getAttribute('data-assign-url');await source.focus();const request=page.waitForRequest(r=>r.url().includes('/system/offers/service-groups?'));await page.keyboard.press('Enter');const navigation=await request;assert.equal(new URL(navigation.url()).search,new URL(keyboardUrl,'http://groups.test').search);
  assert.deepEqual(errors,[]);fs.writeFileSync(path.join(out,'checks.json'),JSON.stringify(checks,null,2));
  console.log('Eight desktop/mobile states: identical original/legacy/tenant geometry, all hidden contexts and links, shared back action, actual restore/arrow/template/block/drag payloads, Escape and keyboard URL passed.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
