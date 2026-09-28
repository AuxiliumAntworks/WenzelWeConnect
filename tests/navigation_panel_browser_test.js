'use strict';
const assert=require('node:assert/strict'),path=require('node:path'),fs=require('node:fs');
const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
 try {
  const page=await browser.newPage({reducedMotion:'reduce'});const errors=[];page.on('pageerror',e=>errors.push(e.message));
  const posts=[];let fail=false;
  await page.route('**/*',route=>{
   const u=new URL(route.request().url());
   if(u.pathname==='/system/navigation/leads'){
    assert.equal(u.searchParams.get('workspace'),'test-workspace');assert.equal(u.searchParams.get('tenant'),'5');
    return route.fulfill({json:{ok:true,items:{lead:[1,2,3].map(id=>({title:'Aktueller Lead '+id,meta:'Muster GmbH',url:'/system/leads/show?id='+id+'&tenant=5'}))}}});
   }
   if(u.pathname==='/system/navigation/recent'){
    assert.equal(u.searchParams.get('workspace'),'test-workspace');assert.equal(u.searchParams.get('tenant'),'5');
    if(route.request().method()==='POST'){const body=new URLSearchParams(route.request().postData());assert.equal(body.get('_csrf'),'test-token');posts.push({type:body.get('type'),id:body.get('id')});}
    const items={customer:[1,2,3].map(id=>({title:id===1?'Muster & <Partner> GmbH':'Unternehmen '+id,meta:'Wien · AT',url:'/system/customers/show?id='+id+'&tenant=5'})),contact:[1,2,3].map(id=>({title:'Anna Beispiel '+id,meta:'Muster GmbH',url:'/system/customers/show?id=1&tenant=5#customer-contact-'+id}))};
    return route.fulfill({status:fail?409:200,json:fail?{ok:false,error:'Arbeitsbereich wurde gewechselt. Bitte neu laden.'}:{ok:true,items}});
   }
   if(u.pathname==='/fixture'||u.pathname==='/system/customers/show'){
    let html=execFileSync('php',[path.join(__dirname,'support/submenu_navigation_page.php')]).toString();
    html=html.replace('class="wc-nav-recent"','class="wc-nav-recent" data-recent-navigation data-workspace="test-workspace" data-tenant="5" data-csrf="test-token"');
    html=html.replace('<div class="wc-nav-recent"><section', '<div class="wc-nav-recent" data-current-leads data-workspace="test-workspace" data-tenant="5"><section');
    // Exercise a configured content width different from the header width.
    html=html.replace('</head>','<style>main.w-container{width:min(100%,1200px)!important}</style></head>');
    return route.fulfill({contentType:'text/html',body:html});
   }
   const file=path.join(__dirname,'../public',u.pathname);
   return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  for(const width of [1920,1440,1180]){
   await page.setViewportSize({width,height:1000});await page.goto('http://nav.test/fixture');
   await page.waitForFunction(()=>document.querySelectorAll('.wc-nav-recent a').length===6);
   await page.waitForFunction(()=>Array.from(document.querySelectorAll('.uk-navbar-nav .wc-nav-panel')).every(panel=>panel.classList.contains('uk-drop')));
   for(const label of ['Kunden','Leads','Angebote','Tools']){
    await page.mouse.move(0,900);
    const trigger=page.locator('.uk-navbar-nav > li > a').filter({hasText:label});await trigger.hover();
    const menu=trigger.locator('..').locator('.wc-nav-panel');await menu.waitFor({state:'visible'});
    const box=await menu.evaluate(el=>{const r=el.getBoundingClientRect(),m=document.querySelector('main'),mr=m.getBoundingClientRect(),s=getComputedStyle(m);return {left:r.left,right:r.right,expectedLeft:mr.left+parseFloat(s.paddingLeft),expectedRight:mr.right-parseFloat(s.paddingRight),overflow:el.scrollWidth>el.clientWidth+1};});
    assert.ok(Math.abs(box.left-box.expectedLeft)<2&&Math.abs(box.right-box.expectedRight)<2,`${width} ${label}: ${JSON.stringify(box)}`);assert.equal(box.overflow,false,`${width} ${label} overflow`);
    if(['Kunden','Leads','Tools'].includes(label)){
     const geometry=await menu.evaluate(el=>{const title=el.querySelector(':scope > .w-dropdown-intro').getBoundingClientRect(),r=el.getBoundingClientRect(),s=getComputedStyle(el);return {left:title.left,right:title.right,expectedLeft:r.left+parseFloat(s.paddingLeft)+parseFloat(s.borderLeftWidth),expectedRight:r.right-parseFloat(s.paddingRight)-parseFloat(s.borderRightWidth),below:Array.from(el.children).filter(c=>!c.classList.contains('w-dropdown-intro')).every(c=>c.getBoundingClientRect().top>=title.bottom)};});
     assert.ok(Math.abs(geometry.left-geometry.expectedLeft)<2&&Math.abs(geometry.right-geometry.expectedRight)<2&&geometry.below,`${label}: title spans full row above columns`);
     if(label==='Tools'){
      const cols=await menu.locator('.wc-nav-tool-section').evaluateAll(els=>els.map(el=>el.getBoundingClientRect().left));assert.equal(cols.length,3);assert.ok(cols[0]<cols[1]&&cols[1]<cols[2]);
     }
     if(width===1440)await menu.screenshot({animations:'disabled',path:`/tmp/weconnect-submenu-${label}.png`});
    }
    if(label==='Leads'){
     await page.waitForFunction(()=>document.querySelectorAll('[data-current-leads] a').length===3);
     const columns=await menu.evaluate(el=>Array.from(el.children).filter(c=>!c.classList.contains('w-dropdown-intro')).map(c=>({left:c.getBoundingClientRect().left,top:c.getBoundingClientRect().top,text:c.textContent})));
     assert.equal(columns.length,3);assert.ok(columns[0].left<columns[1].left&&columns[1].left<columns[2].left);assert.ok(columns.every(c=>Math.abs(c.top-columns[0].top)<1));
     assert.ok(columns[1].text.includes('Dokumente'));assert.ok(!columns[0].text.includes('Dokumente'));assert.ok(!columns.some(c=>c.text.includes('Import & Eingang')||c.text.includes('Zuletzt aktualisierte offene Leads')));assert.ok(columns[2].text.includes('Aktuelle Leads'));
     if(width===1440)await page.screenshot({animations:'disabled',path:'/tmp/weconnect-leads-navigation.png'});
    }

   }
  }
  await page.setViewportSize({width:1440,height:1000});await page.goto('http://nav.test/system/customers/show?id=17&tenant=5#customer-contact-6');
  await page.waitForFunction(()=>document.querySelectorAll('.wc-nav-recent a').length===6);
  await page.waitForTimeout(100);
  assert.deepEqual(posts.slice(-2),[{type:'customer',id:'17'},{type:'contact',id:'6'}],'Company and direct contact visits recorded in order');
  const trigger=page.locator('.uk-navbar-nav > li > a[href="/system/customers"]');await page.mouse.move(0,900);await trigger.hover();
  assert.equal(await page.locator('.wc-nav-recent strong').first().textContent(),'Muster & <Partner> GmbH');assert.equal(await page.locator('.wc-nav-recent partner').count(),0);
  await page.locator('.wc-nav-panel--customers').waitFor({state:'visible'});
  await page.screenshot({animations:'disabled',path:'/tmp/weconnect-navigation-panel.png'});
  await page.mouse.move(0,900);await page.locator('.wc-nav-panel--customers').waitFor({state:'hidden'});fail=true;await trigger.hover();
  await page.waitForFunction(()=>document.querySelector('.wc-nav-recent').textContent.includes('Arbeitsbereich wurde gewechselt'));
  assert.equal(await page.locator('.wc-nav-recent a').count(),0,'Stale links cleared on scope conflict');
  for (const width of [2560,1920,1440]) {
   await page.setViewportSize({width,height:844});
   const actions=await page.locator('nav .wc-nav-actions').evaluate(el=>{
    const selectors=['[data-nav-search]','.wc-nav-mail','.wc-tenant-preview','.wc-nav-settings > button','.w-user-pill--initials'];
    const boxes=selectors.map(selector=>{const node=el.querySelector(selector),box=node.getBoundingClientRect(),style=getComputedStyle(node);return {x:box.x,right:box.right,y:box.y,height:box.height,radius:style.borderRadius};});
    const parent=el.closest('.uk-navbar-right').getBoundingClientRect();
    return {boxes,right:parent.right};
   });
   for(const box of actions.boxes){assert.equal(box.height,44);assert.equal(box.radius,'8px');assert.ok(box.x>=0&&box.right<=width);}
   for(let i=1;i<actions.boxes.length;i++){assert.ok(Math.abs(actions.boxes[i].x-actions.boxes[i-1].right-6)<1,'Action gap is 6px');assert.equal(actions.boxes[i].y,actions.boxes[0].y);}
   assert.ok(Math.abs(actions.boxes.at(-1).right-actions.right)<1,'Actions align with right navigation edge');
  }
  await page.setViewportSize({width:390,height:844});
  for (const selector of ['.wc-tenant-preview','.w-mobile-btn']) {
   const control=page.locator('nav '+selector);assert.ok(await control.isVisible());
   const box=await control.boundingBox();assert.ok(box.x>=0&&box.x+box.width<=390&&box.height>=44,'Header action fits mobile viewport');
  }
  assert.ok(await page.locator('.wc-tenant-preview').isDisabled());
  await page.screenshot({path:'/tmp/weconnect-header-mobile.png'});
  await page.locator('.w-mobile-btn').click();
  await page.locator('#w-offcanvas').waitFor({state:'visible'});
  for (const selector of ['[data-nav-search]','.wc-nav-mail']) {
   const control=page.locator('[data-mobile-nav-actions] '+selector);assert.ok(await control.isVisible());
   await control.scrollIntoViewIfNeeded();
   const box=await control.boundingBox();assert.ok(box.x>=0&&box.x+box.width<=390&&box.height>=44,'Moved action fits mobile menu');
  }
  assert.ok(await page.locator('.uk-offcanvas-bar').evaluate(el=>el.scrollWidth<=el.clientWidth+1));
  assert.deepEqual(errors,[]);console.log('Navigation panels: full content width for all five menus, recent entries, scope errors and mobile passed');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
