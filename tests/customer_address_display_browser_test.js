'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const {chromium} = require('playwright');

(async () => {
  const runtime = '/private/tmp/weconnect-web-' + process.getuid();
  assert.equal(fs.readFileSync(runtime + '/instance-marker', 'utf8').trim(), 'weconnect-local-web-synthetic-only-v1');
  const password = fs.readFileSync(runtime + '/ACCESS.txt', 'utf8').match(/^Passwort: (.+)$/m)[1];
  const browser = await chromium.launch({headless:true, channel:process.env.PLAYWRIGHT_CHANNEL || undefined});
  try {
    const page = await browser.newPage();
    const base = 'http://127.0.0.1:8088';
    const login = await page.request.get(base + '/system/login/');
    const csrf = (await login.text()).match(/name="_csrf"[^>]*value="([^"]+)"/)[1];
    const response = await page.request.post(base + '/system/login/', {form:{_csrf:csrf, login:'local-admin', password}});
    assert.ok(!response.url().includes('/system/login'), 'Local login failed');
    for (const width of [1440, 390]) {
      await page.setViewportSize({width, height:1000});
      for (const id of [1, 2]) {
        await page.goto(base + '/system/customers/show?id=' + id + '#customer-tab-addresses');
        const panel = page.locator('#customer-tab-panel-addresses');
        await panel.waitFor({state:'visible'});
        const rows = panel.locator('tbody tr').filter({has:page.locator('a[href*="/edit?"]')});
        const count = await rows.count();
        assert.ok(count >= 1);
        assert.equal(await page.locator('#customer-tab-button-addresses .w-tab-count').innerText(), String(count));
        assert.equal(await page.locator('.w-customer-overview-kpi[href="#customer-tab-addresses"] strong').textContent(), String(count));
        assert.equal(await panel.locator('thead th').count(), 5);
        assert.doesNotMatch(await page.locator('body').innerText(), /(?:SN|TL)[ -]Adressnummer/);
        for (const row of await rows.all()) assert.equal(await row.locator('td').count(), 5);
        await page.locator('#customerTabs').scrollIntoViewIfNeeded();
        await page.screenshot({path:runtime + '/customer-address-display-' + id + '-' + width + '.png'});
        await panel.screenshot({path:runtime + '/customer-address-table-' + id + '-' + width + '.png'});
        console.log('Address total:', id, width, count);
      }
      for (const [name, url] of [
        ['customer-form', '/system/customers/edit?id=1'],
        ['address-form', '/system/customer-address/edit?customer_id=1'],
        ['address-list', '/system/customer-addresses'],
      ]) {
        const response = await page.goto(base + url);
        assert.equal(response.status(), 200, name);
        assert.doesNotMatch(await page.locator('body').innerText(), /(?:SN|TL)[ -]Adressnummer/);
        if (name.endsWith('form')) {
          await page.locator('[name="shippingnet_customer_number"]').evaluate(el => {
            for (let parent = el.parentElement; parent; parent = parent.parentElement) {
              if (parent.tagName === 'DETAILS') parent.open = true;
            }
          });
          for (const field of ['shippingnet_address_number', 'translogica_address_number']) {
            const input = page.locator('[name="' + field + '"]');
            assert.equal(await input.count(), 1);
            assert.equal(await input.getAttribute('type'), 'hidden');
            assert.equal(await input.evaluate(el => new FormData(el.form).get(el.name)), await input.inputValue(), 'Existing value must remain in submitted form data');
          }
          await page.locator('[name="shippingnet_customer_number"]').scrollIntoViewIfNeeded();
        }
        await page.screenshot({path:runtime + '/' + name + '-hidden-address-numbers-' + width + '.png'});
      }
    }
    console.log('Address counts, table columns, hidden SN/TL fields and preserved form values passed at 1440/390px.');
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
