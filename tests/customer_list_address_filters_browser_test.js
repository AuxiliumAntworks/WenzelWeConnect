'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.join(__dirname, '..');
(async () => {
  const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    const context = await browser.newContext({viewport:{width:1440,height:1000}});
    await context.route('**/*', async route => {
      const url = new URL(route.request().url());
      if (url.pathname.startsWith('/assets/') || url.pathname.startsWith('/vendor/')) {
        const file = path.join(root, 'public', url.pathname);
        return route.fulfill({contentType:file.endsWith('.css') ? 'text/css' : 'text/javascript', body:fs.readFileSync(file)});
      }
      if (url.pathname.endsWith('/export')) return route.fulfill({body:'Export intercepted'});
      return route.fulfill({contentType:'text/html; charset=utf-8', body:execFileSync('php', [path.join(__dirname, 'support/customer_list_page.php'), url.search.slice(1), 'addresses'], {encoding:'utf8'})});
    });
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const waitTotal = count => page.waitForFunction(count => document.querySelector('#customerLiveSearchFeedback').textContent.includes('von '+count+' Unternehmen'), count);
    await page.goto('https://fixture.invalid/system/customers');
    assert.equal(await page.locator('#customerLiveSearchInput').isVisible(), true);
    assert.equal(await page.locator('#customerAddress-zip').isVisible(), false);
    assert.equal(await page.locator('[data-customer-export]').isVisible(), false);
    await page.locator('#customerSearchFilters > summary').click();
    await page.locator('#customerAddress-zip').fill('80');
    await waitTotal(4);
    await page.locator('#customerAddress-city').fill('Graz');
    await waitTotal(2);
    await page.locator('#customerCountryFilter-search').fill('Öster');
    await page.locator('.w-country-combobox-list button').filter({hasText:'Österreich'}).click();
    await page.locator('#customerRegionFilter').selectOption('1');
    await page.waitForFunction(() => new URL(location.href).searchParams.get('region_id') === '1');
    for (const selector of ['thead a', '.w-customer-alpha a']) {
      const target = new URL(await page.locator(selector).first().getAttribute('href'), page.url());
      for (const [key,value] of Object.entries({zip:'80',city:'Graz',country_code:'AT',region_id:'1'})) assert.equal(target.searchParams.get(key), value, selector+' retains '+key);
    }
    for (const [key,value] of Object.entries({zip:'80',city:'Graz',country_code:'AT',region_id:'1'})) {
      assert.equal(await page.locator('[data-customer-pagination] input[name="'+key+'"]').first().inputValue(), value);
    }
    await page.locator('#customerSalesFilter-search').fill('');
    await page.locator('#customerSalesFilter-search').click();
    await page.locator('.wc-company-picker__result').filter({hasText:'Müller'}).first().click();
    await waitTotal(1);
    await page.locator('#customerSalesFilter').evaluate(select => {
      select.value = '';
      select.dispatchEvent(new Event('change', {bubbles:true}));
    });
    await waitTotal(2);
    await page.screenshot({path:require('node:os').tmpdir()+'/weconnect-address-filters-desktop.png',fullPage:true});
    const requested = context.waitForEvent('request', request => new URL(request.url()).pathname.endsWith('/export'));
    await page.locator('#customerAddress-zip').fill('8010');
    await page.locator('[data-customer-export]').click();
    const exportUrl = new URL((await requested).url());
    for (const [key,value] of Object.entries({zip:'8010',city:'Graz',country_code:'AT',region_id:'1'})) assert.equal(exportUrl.searchParams.get(key), value, 'Export retains '+key);
    await page.locator('#customerAddress-zip').fill('');
    await page.locator('#customerAddress-city').fill('');
    await page.locator('#customerCountryFilter-search').fill('Deutschland');
    await page.locator('.w-country-combobox-list button').filter({hasText:'Deutschland'}).click();
    await waitTotal(1);
    assert.equal(await page.locator('#customerRegionFilter').inputValue(), '', 'Country change clears incompatible region');
    assert.equal(await page.locator('#customerRegionFilter option[value="1"]').isDisabled(), true);
    await page.locator('#customerRegionFilter').selectOption('3');
    await page.waitForFunction(() => new URL(location.href).searchParams.get('region_id') === '3');
    await page.reload();
    assert.equal(await page.locator('#customerRegionFilter').inputValue(), '3', 'Reload restores region');
    await page.setViewportSize({width:390,height:900});
    assert.equal(await page.locator('#customerSearchFilters').getAttribute('open'), '', 'Active address filters open filters');
    for (const selector of ['#customerAddress-zip','#customerAddress-city','#customerCountryFilter-search','#customerRegionFilter']) assert.equal(await page.locator(selector).isVisible(), true);
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Mobile fits viewport');
    await page.screenshot({path:require('node:os').tmpdir()+'/weconnect-address-filters-mobile.png',fullPage:true});
    await page.locator('#customerLiveSearchReset').click();
    assert.equal(await page.locator('#customerLiveSearchResults tr').count(), 6, 'Reset clears all filters');
    assert.deepEqual(errors, []);
    console.log('customer list address filter browser tests passed');
  } finally { await browser.close(); }
})().catch(error => {console.error(error); process.exitCode=1;});
