const { chromium } = require('playwright');
(async () => {
  const out = process.argv[2];
  const browser = await chromium.launch();
  const results = {};
  for (const [name, vp] of [['desktop', {width: 1440, height: 1000}], ['mobile', {width: 390, height: 844}]]) {
    const page = await browser.newPage({viewport: vp});
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    await page.goto('http://127.0.0.1:8473/_scale_check.html');
    const acc = page.locator('details[data-service-source-id="7"]');
    await acc.locator('summary').click();
    const scale = acc.locator('[data-transit-scale="7"]');
    await scale.scrollIntoViewIfNeeded();
    await acc.screenshot({path: `${out}/editor-${name}.png`});
    const before = await scale.locator('[data-transit-scale-row]').count();
    await scale.locator('[data-transit-scale-add]').click();
    const focusedName = await page.evaluate(() => document.activeElement && document.activeElement.name);
    await page.fill(`[name="additional_transit_scale_rows[7][2][label]"]`, 'Zone 7');
    await scale.locator('[data-transit-scale-remove]').first().click();
    const status = await scale.locator('[data-transit-scale-status]').textContent();
    // Zweite weitere Laufzeit: eigene Staffel, unabhängig.
    const acc12 = page.locator('details[data-service-source-id="12"]');
    await acc12.locator('summary').click();
    await acc12.locator('[data-transit-scale-add]').click();
    const fd = await page.evaluate(() => [...new FormData(document.getElementById('f')).entries()].filter(([k]) => k.startsWith('additional_transit_scale')).map(([k, v]) => k + '=' + v));
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    const summary = await acc.locator('[data-service-summary-title]').textContent();
    // Entfernen einer ganzen weiteren Laufzeit funktioniert weiterhin.
    await acc12.locator('[data-service-remove]').click();
    const removedIds = await page.evaluate(() => [...document.querySelectorAll('[name="transit_removed_ids[]"]')].map(e => e.value));
    results[name] = {errors, before, after: await scale.locator('[data-transit-scale-row]').count(), focusedName, status, fd, overflow, summary, removedIds};
    await acc.screenshot({path: `${out}/editor-${name}-after.png`});
    await page.close();
  }
  console.log(JSON.stringify(results, null, 1));
  await browser.close();
})();
