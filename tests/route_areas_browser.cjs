const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),cp=require('node:child_process');
(async()=>{
 const baseline=process.env.ROUTE_AREAS_BASELINE_DIR||path.resolve('before');
 const out='_manual/nachweise/maut-routen-20261028';fs.mkdirSync(out,{recursive:true});
 const php=String.raw`spl_autoload_register(function($c){if(str_starts_with($c,'App\\'))require 'app/'.str_replace('\\','/',substr($c,4)).'.php';});$route=json_decode(file_get_contents($argv[1]),true)['routes'][0];echo json_encode(['ok'=>true,'distance_m'=>(int)round($route['distance']),'distance_km'=>round($route['distance']/1000,1),'duration_s'=>(int)round($route['duration']),'provider'=>'OSRM-Testfixture','warnings'=>[],'breakdown'=>App\Services\RouteAreas\OsrmRouteBreakdown::safe($route)]);`;
 const fixture=name=>JSON.parse(cp.execFileSync('php',['-r',php,'tests/fixtures/route-areas/'+name+'.json'],{encoding:'utf8'}));
 let response=fixture('brussels-city'),pending=null,hold=false;const errors=[];
 const browser=await chromium.launch({channel:'chrome',headless:true});
 const page=await browser.newPage({viewport:{width:1440,height:1000}});page.on('pageerror',e=>errors.push(e.message));
 await page.route('**/route-distance/calculate',async r=>{if(hold)await new Promise(resolve=>pending=resolve);await r.fulfill({json:response});});
 await page.route('**/address-search?*',r=>r.fulfill({json:{ok:true,items:[{display:'Ausgewählte Testfirma',subline:'Testadresse',customer_id:42,city:'Ausgewähltes Ziel',country_code:'BE'}]}}));
 const url='http://127.0.0.1:8125/system/tools/route-distance';
 const positions=async()=>page.locator('[data-route-side] [data-field="city"]').evaluateAll(els=>els.map(e=>{const r=e.getBoundingClientRect();return {x:r.x,y:r.y,width:r.width,height:r.height}}));
 let before=null;
 if(fs.existsSync(path.join(baseline,'app/Views/tools/route-distance.php'))){
 await page.goto(url+'?baseline=1');
 await page.route('**/assets/admin/route-distance.js?*',r=>r.fulfill({contentType:'application/javascript',body:fs.readFileSync(path.join(baseline,'public/assets/admin/route-distance.js'),'utf8')}));
 await page.reload();await page.screenshot({path:out+'/before-desktop.png',fullPage:true});

 before=await positions();
 await page.setViewportSize({width:390,height:844});await page.screenshot({path:out+'/before-mobile.png',fullPage:true});
 await page.unroute('**/assets/admin/route-distance.js?*');}
 await page.setViewportSize({width:1440,height:1000});await page.goto(url);
 if(before)assert.deepEqual(await positions(),before,'Unchanged address field positions');assert.equal(await page.locator('.wc-page-header__back').count(),1);
 await page.screenshot({path:out+'/empty-desktop.png',fullPage:true});
 const calculate=async()=>{await page.locator('[data-route-calculate]').click();await page.locator('[data-route-calculate]').waitFor({state:'visible'});await page.waitForFunction(()=>!document.querySelector('[data-route-calculate]').disabled);};
 await calculate();assert.match(await page.locator('[data-route-breakdown]').textContent(),/Brüssel · Stadtstraßen/);assert.equal(await page.locator('[data-route-breakdown-rows] tr').count(),2);
 await page.screenshot({path:out+'/complete-desktop.png',fullPage:true});
 await page.setViewportSize({width:390,height:844});await page.screenshot({path:out+'/complete-mobile.png',fullPage:true});assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth),390);
 await page.locator('[data-route-side="recipient"] [data-route-search]').fill('Test');await page.locator('.w-route-live-item').click();assert.equal(await page.locator('[data-route-result]').isVisible(),false);
 response=fixture('de-be-fr');await calculate();assert.match(await page.locator('[data-route-breakdown]').textContent(),/Land nicht zugeordnet5 m/);assert.match(await page.locator('[data-route-breakdown]').textContent(),/Wallonien/);assert.match(await page.locator('[data-route-breakdown]').textContent(),/nicht als mautfrei/);await page.evaluate(()=>window.scrollTo(0,0));await page.waitForTimeout(200);await page.screenshot({path:out+'/partial-mobile.png',fullPage:true});
 response={...response,breakdown:{status:'unavailable',countries:[],belgium:[],message:'Die Länder-/Mautgebietsaufteilung ist nicht verfügbar.'}};await calculate();assert.equal(await page.locator('[data-route-result]').isVisible(),true);assert.equal(await page.locator('[data-route-breakdown] table').isVisible(),false);assert.match(await page.locator('[data-result-distance]').textContent(),/485,6/);
 hold=true;await page.locator('[data-route-calculate]').click();await page.locator('[data-route-side="recipient"] [data-field="city"]').fill('Geändertes Ziel');await page.waitForFunction(()=>document.querySelector('[data-route-calculate]').disabled);while(!pending)await new Promise(r=>setTimeout(r,10));pending();await page.waitForFunction(()=>!document.querySelector('[data-route-calculate]').disabled);assert.equal(await page.locator('[data-route-result]').isVisible(),false);assert.match(await page.locator('[data-route-status]').textContent(),/Bitte neu berechnen/);
 assert.deepEqual(errors,[]);fs.writeFileSync(out+'/browser.json',JSON.stringify({address_fields_unchanged:before,desktop:1440,mobile:390,states:['empty','complete','partial_5m','unavailable_preserves_total','changed_during_request'],javascript_errors:errors,production:false},null,2));await browser.close();console.log('OK: country/Belgian rows, 5 m unknown, failure preserves total, stale response rejected, unchanged field positions, desktop/mobile.');
})().catch(e=>{console.error(e);process.exit(1)});
