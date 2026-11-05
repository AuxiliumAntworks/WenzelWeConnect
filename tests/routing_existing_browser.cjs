const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const assert = require('node:assert/strict'), fs = require('node:fs'), path = require('node:path'), crypto = require('node:crypto');
(async () => {
 const out = path.resolve('_manual/nachweise/mautrechner-entfernung-20261105');fs.mkdirSync(out,{recursive:true});
 const browser=await chromium.launch({channel:'chrome',headless:true});const page=await browser.newPage({viewport:{width:1440,height:1000}});const errors=[];page.on('pageerror',e=>errors.push(e.message));
 let requests=0;
 await page.route('**/route-distance/calculate',async r=>{requests++;assert(!r.request().postData().includes('truck['));await r.fulfill({json:{ok:true,distance_m:12340,distance_km:12.3,duration_s:1200,provider:'Synthetischer OSRM-Test',cached:true,warnings:[]}});});
 await page.goto('http://127.0.0.1:8125/system/tools/route-distance');
 assert.equal(await page.locator('h1').textContent(),'Entfernungsberechnung');assert.equal(await page.locator('[data-truck-profile]').count(),0);assert.equal(await page.locator('.wc-page-header__back').count(),1);
 for(const scope of ['.wc-nav-panel--tools','details[data-mobile-nav-group="tools"]']){const links=page.locator(scope+' a[href="/system/tools/route-distance"]');assert.equal(await links.count(),2);assert.equal((await links.first().textContent()).trim(),'Entfernungsberechnung');}
 const hash=crypto.createHash('sha256').update(fs.readFileSync('public/assets/admin/route-distance.js')).digest('hex').slice(0,16);
 assert.equal(await page.locator('script[src*="route-distance.js"]').getAttribute('src'),'/assets/admin/route-distance.js?v='+hash);
 await page.locator('[data-route-calculate]').click();await page.locator('[data-route-result].is-visible').waitFor();assert.equal(requests,1);assert.match(await page.locator('[data-result-distance]').textContent(),/12,3/);for(const sel of ['[data-route-breakdown]','[data-toll-network]','[data-toll-estimate]','[data-vehicle-field]'])assert.equal(await page.locator(sel).count(),0);assert.equal(await page.locator('[data-route-save]').isDisabled(),true);
 await page.evaluate(()=>window.scrollTo(0,0));await page.screenshot({path:path.join(out,'desktop.png'),fullPage:true});
 await page.setViewportSize({width:390,height:844});await page.evaluate(()=>window.scrollTo(0,0));await page.screenshot({path:path.join(out,'mobile.png'),fullPage:true});assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth),390);
 await page.locator('[data-route-swap]').click();assert.equal(await page.locator('[data-route-result]').isVisible(),false);
 await page.locator('#routeAddRelation').click();assert.equal(await page.locator('[data-route-relation]').count(),2);await page.locator('[data-route-remove]').last().click();assert.equal(await page.locator('[data-route-relation]').count(),1);
 assert.deepEqual(errors,[]);await browser.close();console.log('OK: existing workflow without truck router, Tools link, hashed script, desktop/mobile, swap, relation add/remove, save condition.');
})().catch(e=>{console.error(e);process.exit(1)});
