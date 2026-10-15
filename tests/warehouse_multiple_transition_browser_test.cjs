// Run with baseline warehouse views and the final services/assets on the local synthetic fixture.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch({headless:true,channel:'chrome'});
 try{
  const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
  const base='http://127.0.0.1:8097';await page.request.get(base+'/reset?baseline=1');
  await page.goto(base+'/offer');assert.equal(await page.locator('#warehouseLocationSelect').count(),1);
  await page.locator('#warehouseLocationSelect').selectOption({index:2});
  assert.equal(await page.locator('#warehouseOrderEmailPreview').inputValue(),'stmichael@example.invalid');
  await page.getByRole('button',{name:'Speichern',exact:true}).click();await page.waitForURL('**/offer?saved=1');
  let state=await (await page.request.get(base+'/state')).json();assert.match(state.offer.warehouse_location,/St. Michael/);
  await page.goto(base+'/settings');await page.locator('[data-add-location]').click();
  const card=page.locator('[data-location-card]').last();
  await card.locator('[data-location-field="name"]').fill('Übergangslager');
  await card.locator('[data-location-field="order_email"]').fill('transition@example.invalid');
  await card.locator('[data-delivery-day="mon"] [data-day-status]').selectOption('open');
  await card.locator('[data-time-from]').fill('07:00');await card.locator('[data-time-to]').fill('15:00');
  await page.locator('[data-save-settings]').click();await page.waitForURL('**/settings?saved=1');
  state=await (await page.request.get(base+'/state')).json();
  assert.equal(JSON.parse(state.catalog.locations_json)[2].delivery_hours.mon[0].to,'15:00');
  assert.deepEqual(errors,[]);console.log('PASS rolling upload: old views with new services and assets, old location change and settings save.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
