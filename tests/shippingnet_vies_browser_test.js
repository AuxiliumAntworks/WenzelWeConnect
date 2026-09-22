'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
 try {
  const page=await browser.newPage();let calls=0;
  await page.route('**/system/settings/shippingnet-companies/vies',async route=>{
   calls++;const body=new URLSearchParams(route.request().postData());assert.equal(body.get('line'),'2');assert.equal(body.get('csrf'),'token');
   await route.fulfill({json:calls===1?{ok:true,valid:true,uid:'ATU12345678',name:'<script>registry</script>',address:'Auer-Welsbach-Gasse 36 AT-8055 Graz',address_display:'Auer-Welsbach-Gasse 36\n8055 Graz,\nÖsterreich',address_country:'AT',address_fields:{street:'Auer-Welsbach-Gasse 36',zip:'8055',city:'Graz',country_code:'AT'},message:'Gültig'}:{ok:false,valid:false,message:'VIES nicht erreichbar'}});
  });
  await page.route('http://sn.test/',route=>route.fulfill({body:`<div class="sn-comparison" data-source-job="abc" data-source-run="0" data-source-line="2"><div class="sn-adopt-token"><input name="csrf" value="token"></div><section class="sn-vies-live"><p class="sn-vies-status"></p><span data-vies-result="uid_number"></span><table><tr><td class="sn-local-value" data-vies-local="legal_name">Andere Firma</td><td data-vies-result="legal_name"></td></tr></table><span data-vies-result="address"></span><span data-vies-result="country_code"></span><span data-vies-local="name"></span><span data-vies-local="address"></span><button class="sn-vies-retry">Prüfen</button></section></div>`}));
  await page.goto('http://sn.test/');await page.addScriptTag({content:fs.readFileSync('public/assets/admin/shippingnet-normalize.js','utf8')});await page.addScriptTag({content:fs.readFileSync('public/assets/admin/shippingnet-vies.js','utf8')});
  await page.waitForFunction(()=>document.querySelector('.sn-vies-status').textContent.includes('UID gültig'));
  assert.equal(await page.locator('[data-vies-result="legal_name"]').textContent(),'<script>registry</script>');
  assert.equal(await page.locator('[data-vies-result="legal_name"] script').count(),0);
  assert.equal(await page.locator('[data-vies-result="address"]').textContent(),'Auer-Welsbach-Gasse 36\n8055 Graz,\nÖsterreich');
  assert.equal(await page.locator('[data-vies-result="country_code"]').textContent(),'Österreich');
  assert.equal(await page.locator('[data-vies-result="legal_name"]').evaluate(node=>node.classList.contains('sn-vies-different')),true);
  await page.evaluate(()=>document.querySelector('.sn-comparison').dispatchEvent(new CustomEvent('sn:comparison-changed',{detail:{target:{fields:{name:'Neues Ziel',street:'Straße 3',zip:'1010',city:'Wien',country_code:'AT'}}}})));
  assert.equal(await page.locator('[data-vies-local="name"]').textContent(),'Neues Ziel');
  assert.equal(await page.locator('[data-vies-result="legal_name"]').evaluate(node=>node.classList.contains('sn-vies-different')),false,'Target change refreshes legal-name discrepancy');
  await page.locator('.sn-vies-retry').click();
  await page.waitForFunction(()=>document.querySelector('.sn-vies-status').textContent.includes('nicht erreichbar'));
  assert.equal(await page.locator('[data-vies-result="legal_name"]').textContent(),'Nicht verfügbar');
  assert.equal(calls,2);console.log('shippingnet VIES browser tests passed');
 } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exit(1);});
