'use strict';
// Synthetic local form; never accesses production or saves operational data.
const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium } = require('playwright');

(async () => {
  const browser = await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    for (const width of [1280, 375]) {
      const page = await browser.newPage({viewport:{width,height:800}});
      page.setDefaultTimeout(5000);
      const errors = [];
      page.on('pageerror', error => errors.push(error.message));
      await page.setContent('<style>#outside{margin-top:350px}</style><form><label for="land">Land</label><select id="land" name="country" required><option value="AT">Österreich (AT)</option><option value="DE">Deutschland (DE)</option><option value="GB">Vereinigtes Königreich Großbritannien und Nordirland</option><option value="XX" disabled>Gesperrt</option></select><button type="button" id="outside">Außerhalb</button></form>');
      await page.addStyleTag({path:path.join(__dirname,'../public/assets/admin/admin-pro.css')});
      await page.addScriptTag({path:process.env.COUNTRY_PICKER_ASSET || path.join(__dirname,'../public/assets/admin/country-select.js')});
      await page.evaluate(() => {
        document.dispatchEvent(new Event('DOMContentLoaded'));
        window.changes = 0;
        document.querySelector('select').addEventListener('change', () => window.changes++);
        document.querySelector('form').addEventListener('submit', event => { event.preventDefault(); throw new Error('Unexpected form submission'); });
      });
      const input = page.getByRole('combobox', {name:'Land',exact:true});
      const list = page.getByRole('listbox');
      await input.click();
      await page.getByRole('option', {name:'Deutschland (DE)',exact:true}).click();
      assert.equal(await page.locator('select').inputValue(), 'DE');
      assert.equal(await input.evaluate(el => document.activeElement === el), true);
      assert.equal(await list.isVisible(), false);
      await input.click();
      assert.equal(await list.isVisible(), true, 'Click reopens after selecting while input retains focus');
      await input.press('Escape');
      await input.click();
      assert.equal(await list.isVisible(), true, 'Click reopens after Escape');
      await input.fill('oster');
      await input.press('Enter');
      assert.equal(await page.locator('select').inputValue(), 'AT');
      await input.click();
      assert.equal(await list.isVisible(), true, 'Click reopens after keyboard selection');
      // A real blur followed by immediate refocus must cancel its delayed close.
      await page.evaluate(() => {
        document.querySelector('#outside').focus();
        document.querySelector('.w-country-combobox-input').focus();
      });
      await page.waitForTimeout(200);
      assert.equal(await list.isVisible(), true, 'Old blur timer must not close a refocused picker');
      assert.equal(await page.evaluate(() => window.changes), 2, 'Opening and closing never changes the saved field');
      await page.getByRole('option', {name:'Vereinigtes Königreich Großbritannien und Nordirland',exact:true}).click();
      assert.equal(await page.locator('select').inputValue(), 'GB');
      await input.click();
      assert.equal(await page.getByRole('option', {name:'Gesperrt'}).count(), 0);
      await page.locator('#outside').click();
      await page.waitForTimeout(200);
      assert.equal(await list.isVisible(), false, 'Leaving the field still closes it');
      assert.deepEqual(errors, []);
      await page.close();
    }
    console.log('country picker reopen tests passed (desktop/mobile, mouse/keyboard, rapid refocus)');
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
