'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true});
 try {
  const page=await browser.newPage();
  await page.route('**/*',route=>{
   const url=new URL(route.request().url());
   if(url.pathname==='/preview')return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/submenu_navigation_page.php'),'menu_preview=1'])});
   if(url.pathname==='/review')return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/tenant_menu_page.php'),'preview'])});
   if(url.pathname==='/editor')return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/tenant_menu_page.php')])});
   const file=path.join(__dirname,'../public',url.pathname);
   return fs.existsSync(file)?route.fulfill({path:file}):route.abort();
  });
  for(const width of [1440,390]){
   await page.setViewportSize({width,height:1000});await page.goto('http://menu.test/preview');
   assert.equal(await page.locator('a[href="/system/customer-contacts"]').count(),0,'Hidden item remains');
   assert.equal(await page.locator('a.w-submenu-link').filter({hasText:'Mandantenangebote'}).count(),2,'Desktop/mobile differ');
   assert.equal(await page.getByText('Meine Arbeit',{exact:true}).count(),2,'Group not shown on both layouts');
   assert.equal(await page.locator('a.w-submenu-link[href="/system/offers?scope=mine"]').count(),2,'Target changed');
  }
  for(const width of [1440,390]) {
   await page.setViewportSize({width,height:1000});await page.goto('http://menu.test/editor');
   await page.getByRole('textbox',{name:'Bezeichnung: Treibstofftabelle',exact:true}).fill('Meine Preise');
   await page.getByRole('spinbutton',{name:'Reihenfolge: Treibstofftabelle',exact:true}).fill('2');
   await page.getByRole('checkbox',{name:'Ausblenden'}).first().check();
   assert.equal(await page.getByRole('button',{name:'Menüstruktur speichern',exact:true}).count(),0);
   assert.equal(await page.locator('a[aria-current="page"]').textContent(),'Zwei');
   assert(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),'Editor overflows');
   await page.screenshot({path:require('node:os').tmpdir()+`/weconnect-tenant-menu-${width}.png`,fullPage:true});
  }
  await page.goto('http://menu.test/review');
  assert.equal(await page.getByRole('button',{name:'Menüstruktur speichern',exact:true}).count(),1);
  assert.equal(await page.locator('[data-menu-editor]').count(),0,'Reviewed draft must not remain editable');
  console.log('Tenant menu browser: saved preferences render consistently on desktop and mobile.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
