'use strict';
const assert = require('node:assert/strict');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
(async () => {
  const html = execFileSync('php', ['tests/price_request_mail_format_test.php', '--preview'], {cwd: path.resolve(__dirname, '..'), encoding: 'utf8'});
  const browser = await chromium.launch({headless: true, channel: process.env.PLAYWRIGHT_CHANNEL || 'chrome'});
  try {
    const page = await browser.newPage();
    await page.route('**/*', route => route.abort());
    for (const width of [800, 390]) {
      await page.setViewportSize({width, height: 1100});
      await page.setContent(html);
      assert.equal(await page.locator('a').count(), 2);
      const overview = await page.getByText('Anfrageübersicht', {exact: true}).boundingBox();
      const relation = await page.getByText('Relation 1', {exact: true}).boundingBox();
      const sender = await page.getByText('Absender / Abholstellen', {exact: true}).boundingBox();
      const hours = await page.getByText('Ladezeiten', {exact: true}).boundingBox();
      const recipient = await page.getByText('Empfänger / Zustellstellen', {exact: true}).boundingBox();
      assert.ok(overview.y < relation.y && relation.y < sender.y && sender.y < hours.y && hours.y < recipient.y);
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
      await page.screenshot({path: `/private/tmp/price-request-mail-${width}.png`, fullPage: true});
    }
    console.log('Price request mail preview passed at 800/390px.');
  } finally { await browser.close(); }
})().catch(error => {console.error(error); process.exitCode = 1;});
