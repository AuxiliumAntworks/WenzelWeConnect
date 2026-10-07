const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const assetHash=require('node:crypto').createHash('sha256').update(require('node:fs').readFileSync(__dirname+'/../public/assets/admin/newsletters.js')).digest('hex').slice(0,16);
(async()=>{
 const browser=await chromium.launch({headless:true});
 try{
 const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
 for(const width of [1280,390])for(const view of ['user','settings']){
  await page.setViewportSize({width,height:900});
  await page.goto((process.env.WECONNECT_PHONE_TEST_URL||'http://127.0.0.1:8946')+'/phone-fixture?view='+view);
  await page.waitForSelector('.jodit-container');
  const prefix=view==='user'?'.js-signature-layout-token':'.js-signature-token';
  assert.equal(await page.locator(prefix+'[data-token="{user.phone}"]').count(),1);
  assert.equal(await page.locator(prefix+'[data-token="{user.mobile}"]').count(),1);
  assert.equal(await page.locator(prefix+'[data-token="{phone}"]').count(),0);
  if(view==='settings'){assert.equal(await page.locator('table code').filter({hasText:'{user.phone}'}).count(),1);assert.equal(await page.locator('table code').filter({hasText:'{name}'}).count(),1);}
  if(view==='user'){
   await page.waitForFunction(()=>document.querySelector('#signatureLivePreview').textContent.includes('+43 316 000 123-45'));
   assert.ok((await page.locator('#signatureLivePreview').innerText()).includes('+43 664 000 1234'));
   await page.locator(prefix+'[data-token="{user.mobile}"]').click();
   await page.waitForFunction(()=>document.querySelector('#signatureLayoutHtml').value.includes('{user.mobile}'));
   assert.ok(!(await page.locator('#signatureLivePreview').innerText()).includes('{user.'));
  }
  await page.locator('[data-editor-variable-button]').first().click();
  await page.getByRole('searchbox').fill('user.mobile');
  assert.equal(await page.getByRole('button',{name:'Mobil {user.mobile}',exact:true}).count(),1);
  await page.screenshot({path:`/private/tmp/weconnect-user-phone-20261006/${view}-${width}-picker.png`});
  await page.getByRole('button',{name:'Schließen',exact:true}).click();
  await page.locator('dialog').waitFor({state:'detached'});
  await page.screenshot({path:`/private/tmp/weconnect-user-phone-20261006/${view}-${width}.png`,fullPage:true});
 }
 await page.goto((process.env.WECONNECT_PHONE_TEST_URL||'http://127.0.0.1:8946')+'/phone-fixture?empty=1');await page.waitForSelector('.jodit-container');
 assert.ok(!(await page.locator('#signatureLivePreview').innerText()).includes('{user.'));
 for(const width of [1280,390]){
  await page.setViewportSize({width,height:900});await page.goto((process.env.WECONNECT_PHONE_TEST_URL||'http://127.0.0.1:8946')+'/phone-fixture?view=newsletter');await page.waitForSelector('.jodit-container');
  const frame=page.frameLocator('[data-newsletter-preview-frame]');
  await frame.locator('body').filter({hasText:'+43 316 000 123-45'}).waitFor();
  assert.ok((await frame.locator('body').innerText()).includes('+43 664 000 1234'));
  assert.ok(!(await frame.locator('body').innerText()).includes('{user.'));
  assert.equal(await page.locator('script[src*="newsletters.js?v='+assetHash+'"]').count(),1);
 }
 assert.deepEqual(errors,[]);console.log('Phone variable insertion, live preview, empty fields, desktop/mobile: passed');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1});
