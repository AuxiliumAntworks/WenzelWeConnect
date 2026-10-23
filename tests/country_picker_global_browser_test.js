'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '..');
(async () => {
  const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    for (const width of [1280,375]) {
      const context = await browser.newContext({viewport:{width,height:900},hasTouch:width===375});
      const requests = [];
      await context.route('**/*', route => {
        const url = new URL(route.request().url());
        if (url.pathname === '/company') return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/country_picker_company_page.php'),...(process.env.COUNTRY_COMPANY_VIEW?[process.env.COUNTRY_COMPANY_VIEW]:[])])});
        if (url.pathname.endsWith('country-select.js')) requests.push(url.pathname + url.search);
        const file = path.join(root,'public',url.pathname);
        return fs.existsSync(file) ? route.fulfill({path:file}) : route.abort();
      });
      const page = await context.newPage();
      page.setDefaultTimeout(5000);
      const errors=[]; page.on('pageerror',e=>errors.push(e.message));
      await page.goto('http://country.test/company');
      assert.equal(await page.locator('.w-country-combobox-input').count(),3);
      assert.equal(requests.length,process.env.COUNTRY_COMPANY_VIEW?2:1,'One shared versioned script load');
      for (const field of await page.locator('.w-country-combobox-input').all()) {
        if(width===375) await field.tap(); else await field.click();
        const list=page.locator('#'+await field.getAttribute('aria-controls'));
        await list.getByRole('option',{name:'Schweiz',exact:true}).click();
        if(width===375) await field.tap(); else await field.click();
        assert.equal(await list.isVisible(),true);
        await field.press('Escape');
      }
      if(process.env.COUNTRY_VISUAL_DIR) {
        fs.mkdirSync(process.env.COUNTRY_VISUAL_DIR,{recursive:true});
        await page.getByRole('heading',{level:1}).click();
        await page.waitForTimeout(200);
        await page.screenshot({path:path.join(process.env.COUNTRY_VISUAL_DIR,`company-${width}.png`),fullPage:true});
      }
      // Cover both explicit markers and automatic field-name/ID recognition used across pages.
      await page.evaluate(() => {
        document.querySelector('form').insertAdjacentHTML('beforeend', '<section id="dynamic">'+[
          '<select name="country">','<select name="destination_country">',
          '<select name="stops[0][country_code]">','<select name="unrelated" id="sender_country">',
          '<select name="region" data-country-select="1">','<select name="region2" class="js-country-select">'
        ].map(tag=>tag+'<option value="AT">Österreich</option><option value="DE">Deutschland</option></select>').join('')+'</section>');
      });
      const dynamic=page.locator('#dynamic');
      await dynamic.locator('.w-country-combobox-input').last().waitFor();
      assert.equal(await dynamic.locator('.w-country-combobox-input').count(),6);
      for(const field of await dynamic.locator('.w-country-combobox-input').all()) {
        await field.click();
        const list=page.locator('#'+await field.getAttribute('aria-controls'));
        await list.getByRole('option',{name:'Deutschland',exact:true}).click();
        await field.click(); assert.equal(await list.isVisible(),true);
        await field.press('Escape');
      }
      assert.deepEqual(await dynamic.locator('select').evaluateAll(nodes=>nodes.map(n=>n.value)),Array(6).fill('DE'));
      assert.deepEqual(errors,[]);
      await context.close();
    }
    console.log('Global country picker tests passed: real company view, expected script count, six dynamic recognition variants, desktop/touch.');
  } finally { await browser.close(); }
})().catch(e=>{console.error(e);process.exitCode=1;});
