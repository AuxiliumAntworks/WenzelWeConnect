'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});try{
 const page=await browser.newPage();const requests=[],errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.route('**/*',route=>{
  const url=new URL(route.request().url());
  if(url.pathname==='/system/leads/address-map'){
   assert.equal(route.request().method(),'POST');const data=new URLSearchParams(route.request().postData());assert.equal(data.get('lead_id'),'7');assert.equal(data.get('map_id'),'41');assert.ok([...data.keys()].some(k=>!['lead_id','map_id','action'].includes(k)),'CSRF submitted');requests.push(data.get('action')||'assign');
   return route.fulfill({contentType:'text/html; charset=utf-8',body:'<p role="status">Die Kartenzuordnung wurde gespeichert.</p>'});
  }
  if(url.pathname==='/lead')return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[path.join(__dirname,'support/lead_address_maps_page.php'),url.searchParams.get('mode')||'edit'])});
  const file=path.join(__dirname,'../public',url.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
 });
 await page.goto('http://maps.test/lead');await page.getByRole('button',{name:'Karte zuordnen'}).click();assert.equal(requests.length,0,'Selection required');
 await page.getByLabel('Gespeicherte Kundenkarte').selectOption('41');await page.getByRole('button',{name:'Karte zuordnen'}).click();await page.getByRole('status').waitFor();
 await page.goto('http://maps.test/lead?mode=assigned');assert.equal(await page.getByRole('link',{name:'Karte öffnen'}).getAttribute('target'),'_blank');assert.equal(await page.getByRole('button',{name:'PDF',exact:true}).count(),1);await page.getByRole('button',{name:'Zuordnung entfernen'}).click();await page.getByRole('status').waitFor();assert.deepEqual(requests,['assign','remove']);
 await page.goto('http://maps.test/lead?mode=view');assert.equal(await page.locator('form[action="/system/leads/address-map"]').count(),0);assert.deepEqual(errors,[]);
 console.log('Lead map selection, required field, assignment/removal POST, PDF and readonly browser tests passed');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});
