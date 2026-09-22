'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});try{
 const page=await browser.newPage(),errors=[];let requests=0,accept=false;page.on('pageerror',e=>errors.push(e.message));
 page.on('dialog',async dialog=>{assert.match(dialog.message(),/dauerhaft löschen/);if(accept)await dialog.accept();else await dialog.dismiss();});
 await page.route('**/*',route=>{
  const url=new URL(route.request().url());
  if(url.pathname==='/system/tools/address-map/delete'){
   const data=new URLSearchParams(route.request().postData());assert.equal(route.request().method(),'POST');assert.equal(data.get('customer_id'),'1');assert.equal(data.get('map_id'),'41');assert.ok([...data.keys()].some(k=>k!=='customer_id'&&k!=='map_id'),'CSRF submitted');requests++;
   return route.fulfill({contentType:'text/html; charset=utf-8',body:'<p role="status">Die Karte und ihre Rohdaten wurden gelöscht.</p>'});
  }
  if(url.pathname==='/customer')return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[path.join(__dirname,'support/customer_address_maps_page.php'),url.searchParams.get('mode')||'edit'])});
  const file=path.join(__dirname,'../public',url.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
 });
 await page.goto('http://maps.test/customer');await page.getByRole('button',{name:'Karte löschen'}).click();assert.equal(requests,0);assert.equal(await page.locator('#customer-address-map-41').count(),1,'Cancel preserves card');
 accept=true;await page.getByRole('button',{name:'Karte löschen'}).click();await page.getByRole('status').waitFor();assert.equal(requests,1);assert.match(await page.getByRole('status').innerText(),/gelöscht/);
 await page.goto('http://maps.test/customer?mode=view');assert.equal(await page.getByRole('button',{name:'Karte löschen'}).count(),0);assert.equal(await page.getByRole('button',{name:'PDF',exact:true}).count(),1);assert.deepEqual(errors,[]);
 console.log('customer map deletion confirmation, cancellation, customer scope and read-only browser tests passed');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});
