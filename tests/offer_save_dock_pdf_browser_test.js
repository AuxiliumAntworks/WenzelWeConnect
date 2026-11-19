'use strict';
// Nutzerauftrag 12.11.2026: PDF-Icon in der Bausteinleiste – speichert, danach PDF im benannten Tab.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');

const fixture = (saved) => execFileSync('php', [path.join(__dirname, 'support/intermodal_fixed_page.php'), 'block'], {env: {...process.env, WC_FIXTURE_PDF: '1', WC_FIXTURE_SAVED: saved ? '1' : '0'}});
const freightFixture = (query) => execFileSync('php', [path.join(__dirname, 'support/offer_freight_save_dock_page.php'), query]);

// Wie editorjs-init.js (global im Layout): Absenden anhalten, Editoren sichern, dann nativ ohne submit-Ereignis absenden.
const editorJsLikeSubmit = () => document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('form').forEach(form => form.addEventListener('submit', ev => {
    if (form.dataset.editorjsSubmitting === '1' || ev.defaultPrevented) return;
    ev.preventDefault();
    const submitter = ev.submitter;
    setTimeout(() => {
      form.dataset.editorjsSubmitting = '1';
      if (submitter && submitter.name) { const f = document.createElement('input'); f.type = 'hidden'; f.name = submitter.name; f.value = submitter.value; form.appendChild(f); }
      HTMLFormElement.prototype.submit.call(form);
    }, 150);
  }));
});

(async () => {
  const browser = await chromium.launch({headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    const context = await browser.newContext({viewport: {width: 1440, height: 1000}});
    await context.addInitScript(editorJsLikeSubmit);
    const posts = [];
    const pdfRequests = [];
    await context.route('**/*', route => {
      const request = route.request(), url = new URL(request.url());
      if (url.hostname !== 'layout.test') return route.abort();
      if (request.method() === 'POST') {
        posts.push(new URLSearchParams(request.postData()));
        // Stands for the PRG redirect after a successful save (saved marker in the page).
        const isFreight = (request.postData() || '').includes('matrix_submit_action');
        return route.fulfill({contentType: 'text/html', body: isFreight ? freightFixture('status=open&pdf=1&customer_matrix_saved=1') : fixture(true)});
      }
      if (url.pathname === '/fixture') return route.fulfill({contentType: 'text/html', body: fixture(url.searchParams.has('saved'))});
      if (url.pathname === '/freight') return route.fulfill({contentType: 'text/html', body: freightFixture(url.search.slice(1) || 'pdf=1')});
      if (url.pathname === '/system/offers/pdf') { pdfRequests.push(url.search); return route.fulfill({contentType: 'text/plain', body: 'PDF ' + url.search}); }
      if (url.pathname === '/system/intermodal/road-route') return route.fulfill({json: {ok: false}});
      const asset = path.join(__dirname, '../public', url.pathname);
      return fs.existsSync(asset) && fs.statSync(asset).isFile() ? route.fulfill({path: asset}) : route.abort();
    });
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    const pdfButton = page.locator('.w-block-action--pdf');
    const saved = () => page.waitForSelector('[data-offer-pdf-saved="1"]', {state: 'attached'});

    // Bausteinbearbeitung mit Editor-Absendeweg: speichert (save_action=save), danach PDF im benannten Tab.
    await page.goto('http://layout.test/fixture');
    assert.equal(await pdfButton.count(), 1);
    const [popup] = await Promise.all([context.waitForEvent('page'), saved(), pdfButton.click()]);
    assert.equal(posts.length, 1, 'Exactly one save request');
    assert.equal(posts[0].get('save_action'), 'save', 'Saves like the save button');
    await popup.waitForURL('**/system/offers/pdf?id=486');
    assert.deepEqual(pdfRequests, ['?id=486'], 'PDF loaded once after save');
    assert.equal(await page.locator('[data-offer-pdf-fallback]').count(), 0);

    // Erneutes Laden der gespeicherten Seite öffnet kein weiteres PDF.
    await page.goto('http://layout.test/fixture?saved=1');
    await page.waitForTimeout(300);
    assert.deepEqual(pdfRequests, ['?id=486'], 'No PDF on plain reload');

    // Normales Speichern öffnet kein PDF.
    await Promise.all([page.waitForNavigation(), page.locator('.w-block-action--save').click()]);
    await page.waitForTimeout(300);
    assert.deepEqual(pdfRequests, ['?id=486'], 'Plain save does not open PDF');

    // Abgebrochenes Absenden (z. B. Pflichtfeldprüfung) und danach normales Speichern: kein PDF.
    await page.goto('http://layout.test/fixture');
    await page.evaluate(() => document.getElementById('offerBlockEditForm').addEventListener('submit', e => e.preventDefault(), {once: true, capture: true}));
    await pdfButton.click();
    await page.waitForTimeout(400);
    await Promise.all([page.waitForNavigation(), page.locator('.w-block-action--save').click()]);
    await page.waitForTimeout(300);
    assert.deepEqual(pdfRequests, ['?id=486'], 'Cancelled PDF request does not open on a later plain save');

    // Frachtkosten-Seite: gleicher Ablauf über matrix_submit_action=save_offer_matrix.
    await page.goto('http://layout.test/freight?status=open&pdf=1');
    const [freightPopup] = await Promise.all([context.waitForEvent('page').catch(() => null), saved(), pdfButton.click()]);
    assert.equal(posts.at(-1).get('matrix_submit_action'), 'save_offer_matrix', 'Freight saves like the save button');
    await (freightPopup || popup).waitForURL('**/system/offers/pdf?id=10');

    // Darstellung: ab 701 px ganz links vor „Bearbeitungsstatus“, bis 700 px rechts neben der Auswahl.
    for (const url of ['/fixture', '/freight?status=open&pdf=1']) {
      await page.goto('http://layout.test' + url);
      for (const width of [1440, 1024, 800, 768, 701, 700, 390, 360, 320]) {
        await page.setViewportSize({width, height: 1000});
        const box = await pdfButton.boundingBox();
        const dock = await page.locator('.w-block-save-dock').boundingBox();
        const label = await page.locator('.w-block-save-dock__info label').boundingBox();
        const select = await page.locator('#blockEditStatus').boundingBox();
        const firstAction = await page.locator('.w-block-save-dock__actions > :is(a,button)').first().boundingBox();
        assert.ok(box && box.width >= 44 && box.height >= 44 && box.x >= dock.x && box.x + box.width <= dock.x + dock.width, `${url} ${width}: PDF inside dock, 44 px`);
        if (width > 700) {
          assert.ok(box.x + box.width <= label.x && label.x - (box.x + box.width) <= 24 && box.x - dock.x < 40, `${url} ${width}: PDF leftmost, directly before the status label`);
          assert.ok(Math.abs((box.y + box.height / 2) - (select.y + select.height / 2)) < 2, `${url} ${width}: vertically centred with status`);
          assert.ok(firstAction.x > select.x + select.width, `${url} ${width}: icon bar stays right`);
        } else {
          assert.ok(box.x >= select.x + select.width && Math.abs((box.y + box.height / 2) - (select.y + select.height / 2)) < 2, `${url} ${width}: PDF right of status`);
        }
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, `${url} ${width}: no horizontal overflow`);
      }
    }
    await page.setViewportSize({width: 1440, height: 1000});
    const style = await pdfButton.evaluate(el => { const s = getComputedStyle(el); return {bg: s.backgroundColor, border: s.borderTopColor}; });
    assert.equal(style.bg, 'rgb(255, 255, 255)', 'Neutral light background');
    assert.notEqual(style.border, style.bg, 'Visible border');
    assert.deepEqual(errors, []);
    console.log('PASS save dock PDF browser: Editor.js-style submit, save then named PDF tab (block + freight), no PDF on reload/plain save/cancelled submit, leftmost position 1440–701, beside status 700–320.');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exit(1); });
