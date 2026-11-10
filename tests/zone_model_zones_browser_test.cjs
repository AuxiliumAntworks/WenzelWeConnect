'use strict';
// Nutzerauftrag 09.11.2026: zone model zones/PLZ editing – isolated browser check (synthetic data, no server writes).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
let playwright; try { playwright = require('playwright'); } catch { playwright = require('playwright-core'); }
const root = path.join(__dirname, '..');
const out = process.env.ZONE_MODEL_VISUAL_DIR;
if (out) fs.mkdirSync(out, {recursive: true});
(async () => {
 const browser = await playwright.chromium.launch({headless: true, channel: 'chrome'});
 try {
  const page = await browser.newPage();
  const errors = []; page.on('pageerror', e => errors.push(e.message));
  const posts = [];
  await page.route('**/*', route => {
   const request = route.request(); const url = new URL(request.url());
   if (request.method() === 'POST') { posts.push(request.postData() || ''); return route.fulfill({contentType: 'text/plain', body: 'posted'}); }
   if (url.pathname === '/system/settings/zone-models') {
    const html = execFileSync('php', ['-r', 'parse_str(' + JSON.stringify(url.search.slice(1)).replace(/"/g, "'") + ',$_GET);require ' + JSON.stringify(path.join(__dirname, 'support/zone_models_page.php')).replace(/"/g, "'") + ';'], {encoding: 'utf8'});
    assert.ok(!/Fatal error|Warning:|Notice:/.test(html), html.slice(0, 400));
    return route.fulfill({contentType: 'text/html; charset=utf-8', body: html});
   }
   const file = path.join(root, 'public', url.pathname);
   return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path: file}) : route.abort();
  });
  page.on('dialog', dialog => dialog.accept());
  const shot = async name => out && page.screenshot({path: path.join(out, name + '.png'), fullPage: true});
  for (const width of [1440, 800, 390, 320]) {
   await page.setViewportSize({width, height: 1000});
   await page.goto('http://zones.test/system/settings/zone-models?edit=23&zone=118&state=long');
   assert.equal(await page.locator('header .wc-page-header__back').count(), 1, 'one header back action');
   assert.match(await page.locator('script[src*="zone-model-zones.js"]').getAttribute('src'), /\?v=[a-f0-9]{64}$/);
   const accordions = page.locator('#zones details.wc-accordion');
   assert.equal(await accordions.count(), 7, 'six zones plus new zone');
   assert.equal(await page.locator('#zone-118').getAttribute('open'), '', 'linked zone opened');
   assert.equal(await page.locator('#zone-117').getAttribute('open'), null);
   assert.match(await page.locator('#zone-118 .wc-accordion__subtitle').innerText(), /74-75, 0089-8056/);
   assert.equal(await page.locator('#zone-118 [data-range-row]').count(), 3, 'two stored rows plus one empty row');
   assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'no horizontal overflow at ' + width);
   for (const id of ['#zone-118-zone_number', '#zone-118-zone_name']) assert.equal(await page.locator(`label[for="${id.slice(1)}"]`).count(), 1, 'label for ' + id);
   await page.locator('#zone-118').scrollIntoViewIfNeeded();
   await shot(`zone-offen-${width}`);
   // Field pairs aligned on desktop.
   if (width >= 1440) {
    const a = await page.locator('#zone-118-zone_number').boundingBox(); const b = await page.locator('#zone-118-zone_name').boundingBox();
    assert.ok(Math.abs(a.y - b.y) < 1, 'field pair aligned');
   }
   // Add a range row, leave "bis" empty -> error at field, focus, stays on page.
   const zone = page.locator('#zone-118');
   await zone.locator('[data-range-add]').click();
   assert.equal(await zone.locator('[data-range-row]').count(), 4);
   const added = zone.locator('[data-range-row]').last();
   await added.locator('[data-range-field="plz_from"]').fill('1010');
   await zone.getByRole('button', {name: 'Zone speichern'}).click();
   const to = added.locator('[data-range-field="plz_to"]');
   assert.equal(await to.getAttribute('aria-invalid'), 'true');
   assert.equal(await to.evaluate(e => document.activeElement === e), true, 'focus on first error');
   assert.equal(posts.length, 0, 'invalid form not submitted');
   await to.fill('1239');
   assert.equal(await to.getAttribute('aria-invalid'), null, 'error cleared after correction');
   // Remove a stored range (confirmed) -> deletion marker; submit posts edits.
   await zone.locator('[data-range-row][data-range-id]:not([data-range-id="0"])').first().locator('[data-range-remove]').click();
   assert.equal(await zone.locator('input[name="deleted_range_ids[]"]').count(), 1);
   await zone.getByRole('button', {name: 'Zone speichern'}).click();
   await page.waitForLoadState();
   const body = decodeURIComponent((posts.pop() || '').replace(/\+/g, ' '));
   assert.match(body, /action=save_zone/); assert.match(body, /deleted_range_ids\[\]=\d+/); assert.match(body, /\[plz_to\]=1239/);
   // Server-side error state: zone opened, fields marked, first error focused.
   await page.goto('http://zones.test/system/settings/zone-models?edit=23&state=error');
   assert.equal(await page.locator('#zone-119').getAttribute('open'), '');
   const name = page.locator('#zone-119-zone_name');
   assert.equal(await name.getAttribute('aria-invalid'), 'true');
   assert.equal(await name.evaluate(e => document.activeElement === e), true);
   assert.match(await page.locator('#zone-119-zone_name-message').innerText(), /Zonennamen/);
   await shot(`zone-fehler-${width}`);
   // New zone via header action; delete asks for confirmation.
   await page.goto('http://zones.test/system/settings/zone-models?edit=23');
   await page.locator('[data-zone-add]').click();
   assert.equal(await page.locator('#zone-new').getAttribute('open'), '');
   assert.equal(await page.locator('#zone-new-zone_number').inputValue(), '7');
   await page.locator('#zone-117 summary').click();
   await page.locator('#zone-117').getByRole('button', {name: 'Zone löschen'}).click();
   await page.waitForLoadState();
   assert.match(decodeURIComponent(posts.pop() || ''), /action=delete_zone.*zone_id=117/s);
  }
  assert.deepEqual(errors, []);
  console.log('Zone model zones browser passed: 1440/800/390/320, header back once, accordions, long names, add/remove rows, required marking/focus/clear, server error state, new zone, confirmed delete, versioned asset, no overflow.');
 } finally { await browser.close(); }
})().catch(e => { console.error(e); process.exitCode = 1; });
