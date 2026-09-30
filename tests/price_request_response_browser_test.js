'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '..');
(async () => {
  const response = execFileSync('php', ['tests/support/price_response_page.php'], {cwd:root,encoding:'utf8'});
  const create = execFileSync('php', ['tests/support/mail_offer_page.php','price'], {cwd:root,encoding:'utf8'});
  const browser = await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL || 'chrome'});
  try {
    const page=await browser.newPage(), errors=[];
    page.on('pageerror',error=>errors.push(error.message));
    let address={name:'Lager A',street:'Straße 1',country:'AT',zip:'1010',city:'Wien',loading_schedule_hint:'Montag: 08:00–12:00 Uhr\nTor 2'};
    await page.route('**/*',route=>{
      const url=new URL(route.request().url());
      if (url.pathname==='/') return route.fulfill({contentType:'text/html',body:response});
      if (url.pathname==='/create') return route.fulfill({contentType:'text/html',body:create});
      if (url.pathname.endsWith('/customer-master-address')) return route.fulfill({json:{ok:true,addresses:[address]}});
      const file=path.join(root,'public',url.pathname);
      return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
    });
    for (const width of [1440,390]) {
      await page.setViewportSize({width,height:1000}); await page.goto('http://price-response.test/');
      const mode=page.locator('[name=response_price_mode]'), total=page.locator('[name=response_price]'), prices=page.locator('[data-response-position]');
      assert.equal(await mode.inputValue(),'positions');
      await prices.nth(0).fill('10,50'); await prices.nth(1).fill('20,00');
      assert.equal(await total.inputValue(),'81,00 EUR');
      await mode.selectOption('total'); assert.equal(await total.inputValue(),'81,00 EUR');
      assert.equal(await total.evaluate(el=>el.readOnly),true);
      await prices.nth(0).fill(''); await prices.nth(1).fill('');
      assert.equal(await total.evaluate(el=>el.readOnly),false);
      await total.fill('850,00 EUR'); await mode.selectOption('positions'); await mode.selectOption('total');
      assert.equal(await total.inputValue(),'850,00 EUR');
      await prices.nth(0).fill('10 USD'); await prices.nth(1).fill('20 EUR');
      assert.equal(await prices.nth(1).evaluate(el=>el.checkValidity()),false);
      await prices.nth(1).fill('20 USD'); assert.equal(await total.inputValue(),'80,00 USD');
      const posted=await page.locator('form').evaluate(form=>Object.fromEntries(new FormData(form)));
      assert.equal(posted['response_position_prices[0.0]'],'10 USD'); assert.equal(posted.response_price_mode,'total');
      await page.screenshot({path:`/private/tmp/price-response-${width}.png`,fullPage:true});
      assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
      await page.goto('http://price-response.test/create');
      const wanted=page.getByLabel('Gewünschte Preisart *');
      assert.equal(await wanted.evaluate(el=>el.checkValidity()),false); await wanted.selectOption('total');
      const sender=page.locator('.js-spot-request-ltl .w-spot-stop-editor[data-stop-side=sender]').first();
      const recipient=page.locator('.js-spot-request-ltl .w-spot-stop-editor[data-stop-side=recipient]').first();
      await sender.locator('.js-spot-load-customer-address').click();
      await sender.locator('[data-spot-address-hours]:visible').waitFor();
      assert.match(await sender.innerText(),/Ladezeiten[\s\S]*08:00–12:00 Uhr/);
      await recipient.locator('.js-spot-load-customer-address').click();
      await recipient.locator('[data-spot-address-hours]:visible').waitFor();
      assert.match(await recipient.innerText(),/Entladezeiten[\s\S]*Tor 2/);
      const stopPrices=await page.locator('form').evaluate(form=>Object.fromEntries(new FormData(form)));
      assert.match(stopPrices['spot_request_ltl_relations[0][sender_stops][0][loading_schedule_hint]'],/08:00/);
      await sender.locator('input[name$="[street]"]').first().fill('Neue Straße');
      assert.equal(await sender.locator('[data-spot-address-hours]').first().isVisible(),false);
      address={...address,loading_schedule_hint:''};
      await recipient.locator('.js-spot-load-customer-address').click();
      await page.waitForFunction(()=>!document.querySelector('.js-spot-request-ltl [data-stop-side=recipient] [data-spot-address-hours] input').value);
      assert.equal(await recipient.locator('[data-spot-address-hours]').first().isVisible(),false);
      address.loading_schedule_hint='Montag: 08:00–12:00 Uhr\nTor 2';
    }
    assert.deepEqual(errors,[]); console.log('Price response, required request mode and address hours passed at 1440/390px.');
  } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
