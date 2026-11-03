'use strict';
// Local synthetic web instance only (tools/local-test/web.sh). Screenshots go to EVIDENCE_DIR when set.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright');
const base = 'http://127.0.0.1:8088';
const runtime = '/private/tmp/weconnect-web-' + process.getuid();
const evidence = process.env.EVIDENCE_DIR || '';
(async () => {
  assert.equal(fs.readFileSync(runtime + '/instance-marker', 'utf8').trim(), 'weconnect-local-web-synthetic-only-v1');
  const password = fs.readFileSync(runtime + '/ACCESS.txt', 'utf8').match(/^Passwort: (.+)$/m)[1];
  const browser = await chromium.launch({headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    for (const [label, viewport] of [['desktop', {width: 1440, height: 900}], ['mobile', {width: 390, height: 844}]]) {
      const page = await browser.newPage({viewport});
      const shot = async name => { if (evidence) await page.screenshot({path: path.join(evidence, `${label}-${name}.png`), fullPage: true}); };
      const noOverflow = async () => assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), 'Horizontal page overflow');
      const login = await page.request.get(base + '/system/login/');
      const csrf = (await login.text()).match(/name="_csrf"[^>]*value="([^"]+)"/)[1];
      await page.request.post(base + '/system/login/', {form: {_csrf: csrf, login: 'local-admin', password}});

      // Wenzel (legacy owner): header, single back action, tenant tabs, statuses.
      let response = await page.goto(base + '/system/settings/tenant-releases?tenant=1');
      assert.equal(response.status(), 200);
      assert.equal(await page.locator('h1').count(), 1);
      assert.equal(await page.locator('h1').innerText(), 'Mandantenfreigaben');
      const back = page.locator('.wc-page-header .wc-page-header__back');
      assert.equal(await back.count(), 1, 'Exactly one header back action');
      assert.equal(await back.getAttribute('href'), '/system/settings/offers');
      assert.equal(await page.locator('.wc-tenant-switcher [aria-current="page"]').innerText(), 'Wenzel Logistics GmbH');
      assert.ok((await page.locator('body').innerText()).includes('Bestandsmandant'));
      assert.ok((await page.locator('body').innerText()).includes('Bisheriger Weg'));
      await noOverflow(); await shot('01-wenzel');

      // Global Mind: workspace release with reason validation.
      if (label === 'desktop') {
        await page.goto(base + '/system/settings/tenant-releases?tenant=2');
        await page.locator('a:has-text("Freischalten")').first().click();
        await page.waitForSelector('#tenant-release-confirm');
        await page.evaluate(() => { const f = document.querySelector('#wc-reason'); f.removeAttribute('required'); f.removeAttribute('minlength'); f.value = 'ab'; });
        await Promise.all([page.waitForLoadState('load'), page.locator('#tenant-release-confirm button[type="submit"]').click()]);
        assert.equal(await page.locator('#wc-reason').getAttribute('aria-invalid'), 'true', 'Server-side reason error at the field');
        assert.ok((await page.locator('.wc-field__error').innerText()).includes('5 bis 255'));
        await shot('02-globalmind-begruendung-fehler');
        await page.fill('#wc-reason', 'Lokaler Test Arbeitsbereich Global Mind');
        await Promise.all([page.waitForURL(/saved=1/), page.locator('#tenant-release-confirm button[type="submit"]').click()]);
        const body = await page.locator('body').innerText();
        assert.ok(body.includes('Freigeschaltet') && body.includes('Lokaler Test Arbeitsbereich Global Mind'), 'Saved state and history');
        await noOverflow(); await shot('03-globalmind-freigeschaltet');
      } else {
        await page.goto(base + '/system/settings/tenant-releases?tenant=2');
        await noOverflow(); await shot('03-globalmind-freigeschaltet');
        await page.goto(base + '/system/settings/tenant-releases?tenant=2&confirm=workspace&action=block#tenant-release-confirm');
        await noOverflow(); await shot('04-globalmind-sperren-bestaetigung');
      }

      // Settings overview contains the card.
      await page.goto(base + '/system/settings/offers');
      assert.equal(await page.locator('a[href="/system/settings/tenant-releases"]').count() >= 1, true, 'Card in settings overview');
      await shot('05-einstellungen');

      // Switch to Global Mind: everything outside released areas shows the hint page.
      await page.goto(base + '/system/tenant-home');
      const gmForm = page.locator('form[data-tenant-switch-form]:has(button:has-text("GlobalMind"))');
      await Promise.all([page.waitForNavigation({waitUntil: 'load'}), gmForm.first().evaluate(form => form.requestSubmit())]);
      response = await page.goto(base + '/system/leads');
      assert.equal(response.status(), 403);
      assert.ok((await page.locator('body').innerText()).includes('für GlobalMind noch nicht freigegeben'));
      assert.equal(await page.locator('.wc-page-header .wc-page-header__back').getAttribute('href'), '/system/tenant-home');
      await noOverflow(); await shot('06-hinweis-gesperrt');
      response = await page.goto(base + '/system');
      assert.ok(page.url().endsWith('/system/tenant-home'), 'Dashboard leads to tenant start page');
      assert.equal((await page.goto(base + '/system/profile')).status(), 200, 'Profile stays reachable');
      // Back to Wenzel: unchanged.
      await page.goto(base + '/system/tenant-home');
      const wzForm = page.locator('form[data-tenant-switch-form]:has(button:has-text("Wenzel"))');
      await Promise.all([page.waitForNavigation({waitUntil: 'load'}), wzForm.first().evaluate(form => form.requestSubmit())]);
      assert.notEqual((await page.goto(base + '/system/customers')).status(), 403, 'Legacy owner keeps legacy areas');
      await page.close();
    }
    console.log('PASS: tenant releases page desktop/mobile (header, single back action, tabs, reason error at field, save + history, no overflow), settings card, hint page for other tenant (403, back to start), dashboard redirect, profile reachable, legacy owner unchanged.');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exit(1); });
