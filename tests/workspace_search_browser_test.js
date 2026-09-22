'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {execFileSync}=require('node:child_process');const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
 try {
  const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
  const requested=[];
  await page.route('**/*',async route=>{
   const u=new URL(route.request().url());
   if(u.pathname.startsWith('/system/workspace/')){
    if(u.pathname.endsWith('/pins'))return route.fulfill({json:{ok:true,items:[],revision:'0'}});
    if(u.pathname.endsWith('/today'))return route.fulfill({json:{ok:true,items:[],unavailable:[],date:'22.09.2026'}});
    const type=u.searchParams.get('type'),q=u.searchParams.get('q');requested.push(type);
    const types=type==='all'?['customer','contact','lead','offer','tender']:[type];
    const results=q==='leer'?[]:types.flatMap(t=>Array.from({length:6},(_,i)=>({type:t,id:i+1,label:t,title:t+' Muster '+i,meta:'Muster GmbH',url:'/system/test-workspace'})));
    return route.fulfill({json:{ok:true,results,unavailable:[]}});
   }
   if(u.pathname==='/system/test-workspace')return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/workspace_page.php')])});
   const file=path.join(__dirname,'../public',u.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  for(const width of [2560,1920,1440,1024,768,390]){
   await page.setViewportSize({width,height:900});await page.goto('http://workspace.test/system/test-workspace');
   await page.waitForFunction(() => document.querySelector('#lead-row').draggable);
   assert.equal(await page.locator('[data-workspace-toggle], [data-workspace-search]').count(),0);
   if(width===1920){
    await page.locator('#lead-row').dispatchEvent('dragstart', { dataTransfer: await page.evaluateHandle(() => new DataTransfer()) });
    await page.locator('#lead-row').dispatchEvent('dragend');
    await page.locator('main > header').evaluate(el=>el.style.paddingTop='32px');
    await page.waitForFunction(()=>Math.abs(document.querySelector('main > header').getBoundingClientRect().top-document.querySelector('.wc-workspace-pins').getBoundingClientRect().top)<1);
    await page.screenshot({path:'/tmp/weconnect-workspace-header.png'});
   }
   await page.locator('nav [data-nav-search]').click();
   const dialog=page.locator('dialog'),input=page.locator('#wc-workspace-query');
   const initial=await dialog.boundingBox(),inputTop=(await input.boundingBox()).y;
   assert.ok((await page.locator('[data-search-type="all"]').boundingBox()).width<100,'Mobile filters remain compact');
   assert.ok((await page.locator('[data-search-close]').boundingBox()).width<=45,'Close control remains compact');
   assert.ok(initial.y<70,'Search anchored near viewport top');
   const content = await page.locator('main.w-container').evaluate(el => {
    const box=el.getBoundingClientRect(),style=getComputedStyle(el);
    return {left:box.left+parseFloat(style.paddingLeft),width:box.width-parseFloat(style.paddingLeft)-parseFloat(style.paddingRight)};
   });
   assert.ok(Math.abs(initial.x-content.left)<1,'Search aligns with content left edge');
   assert.ok(Math.abs(initial.width-content.width)<1,'Search spans full content width');
   await input.fill('Muster');await page.waitForFunction(()=>document.querySelectorAll('[data-search-results] .wc-workspace-item').length===30);
   assert.ok(Math.abs((await dialog.boundingBox()).y-initial.y)<1);assert.ok(Math.abs((await input.boundingBox()).y-inputTop)<1,'Input does not move when results arrive');
   await page.locator('.wc-workspace-search-body').evaluate(el=>el.scrollTop=300);
   assert.ok(Math.abs((await input.boundingBox()).y-inputTop)<1,'Input stays fixed while results scroll');
   for(const type of ['contact','lead','offer','tender','customer']){
    await page.locator(`[data-search-type="${type}"]`).click();
    await page.waitForFunction(t=>document.querySelectorAll('[data-search-results] .wc-workspace-item').length===6&&document.querySelector('[data-search-results] strong').textContent.startsWith(t),type);
    assert.equal(requested.at(-1),type);assert.equal(await page.locator('[data-search-type][aria-pressed="true"]').count(),1);
    assert.ok(Math.abs((await input.boundingBox()).y-inputTop)<1,'Filtering keeps search field in place');
   }
   await page.locator('[data-search-type="all"]').click();await page.waitForFunction(()=>document.querySelectorAll('[data-search-results] .wc-workspace-item').length===30);
   await page.screenshot({path:`/tmp/weconnect-search-${width}.png`});
   await input.fill('leer');await page.waitForFunction(()=>document.querySelector('[data-search-status]').textContent==='Keine Treffer.');
   assert.ok(Math.abs((await dialog.boundingBox()).y-initial.y)<1,'Empty results do not recenter modal');
   assert.ok((await dialog.boundingBox()).x+(await dialog.boundingBox()).width<=width);
   await page.keyboard.press('Escape');assert.equal(await dialog.isVisible(),false);
  }
  assert.deepEqual(errors,[]);console.log('Search type filters and stable top placement passed on desktop and mobile');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
