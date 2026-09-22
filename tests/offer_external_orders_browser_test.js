'use strict';
const assert = require('node:assert/strict'), fs = require('node:fs'), path = require('node:path'), os = require('node:os');
const {execFileSync} = require('node:child_process'), {chromium} = require('playwright');
(async () => {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'offer-orders-'));
  const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    const page = await browser.newPage();
    await page.route('**/*', route => {
      const url = new URL(route.request().url());
      if (url.pathname.startsWith('/system/offers/')) return route.fulfill({contentType:'text/html; charset=utf-8', body:execFileSync('php', [path.join(__dirname,'support/offer_external_orders_page.php'), path.join(dir,'orders.sqlite'), route.request().postData() || '', url.searchParams.has('readonly') ? 'readonly' : ''])});
      const file = path.join(__dirname,'../public',url.pathname);
      return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path:file}) : route.abort();
    });
    await page.goto('http://orders.test/system/offers/show?id=1');
    assert.match(await page.locator('.w-external-orders').innerText(), /SN-ALT/);
    for (const [system, number] of [['translogica','TL-456'], ['shippingnet','SN-789']]) {
      await page.getByLabel('System',{exact:true}).selectOption(system);
      await page.getByLabel('Auftragsnummer',{exact:true}).fill(number);
      await Promise.all([page.waitForNavigation(), page.getByRole('button',{name:'Hinzufügen'}).click()]);
    }
    assert.equal(await page.locator('.w-external-orders li').count(), 3);
    await Promise.all([page.waitForNavigation(), page.getByRole('button',{name:'Shipping.net SN-ALT entfernen',exact:true}).click()]);
    assert.equal(await page.locator('.w-external-orders li').count(), 2);
    assert.match(await page.locator('.w-external-orders').innerText(), /TL-456/);
    for (const width of [1440,390,320]) {
      await page.setViewportSize({width,height:844});
      assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
      const boxes = await page.locator('.w-external-orders-add').evaluate(form => [...form.querySelectorAll('select,input:not([type=hidden]),button')].map(el => el.getBoundingClientRect().toJSON()));
      assert.ok(boxes.every(box => Math.abs(box.y-boxes[0].y)<=2),'Add controls stay in one row');
      assert.ok((await page.locator('#offer-operational-data').boundingBox()).height < 240, 'Two orders remain compact');
    }
    await page.setViewportSize({width:390,height:844});
    await page.screenshot({path:'/tmp/weconnect-external-orders-mobile.png'});
    await page.goto('http://orders.test/system/offers/show?id=1&readonly=1');
    assert.equal(await page.locator('form').count(),0);
    assert.equal(await page.locator('.w-external-orders li').count(),2);
    console.log('External orders browser: legacy display, mixed-system additions, individual removal, mobile and read-only passed.');
  } finally { await browser.close(); fs.rmSync(dir,{recursive:true,force:true}); }
})().catch(e=>{console.error(e);process.exitCode=1;});
