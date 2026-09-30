'use strict';
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
(async () => {
  const html = execFileSync('php', ['tests/support/price_package_page.php'], {cwd:require('node:path').resolve(__dirname,'..'),encoding:'utf8'});
  const browser = await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL || 'chrome'});
  try {
    const page = await browser.newPage();
    await page.route('**/*', route => route.abort());
    for (const width of [1000,390]) {
      await page.setViewportSize({width,height:1200});
      await page.setContent(html);
      const text = await page.locator('body').innerText();
      assert.equal((text.match(/850,00 EUR/g)||[]).length,1);
      assert.equal(text.includes('Einzelpreis'),false);
      assert.equal(text.includes('Gesamtpreis der Relation'),false);
      assert.ok(text.includes('Berlin') && text.includes('München') && text.includes('keine Einzelbeauftragung'));
      assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
      await page.screenshot({path:`/private/tmp/spot-price-package-${width}.png`,fullPage:true});
    }
    console.log('Package offer output: two routes, one total, no partial prices at 1000/390px.');
  } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
