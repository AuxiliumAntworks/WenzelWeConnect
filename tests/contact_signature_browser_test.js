'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '..');
const script = fs.readFileSync(path.join(root, 'public/assets/admin/offer-contact-signature-parser.js'), 'utf8');
const env = {...process.env, CONTACT_SIGNATURE_AI_ENABLED: '1', CONTACT_SIGNATURE_OPENAI_API_KEY: 'synthetic-browser-key'};
const direct = execFileSync('php', ['tests/support/customer_contact_create_page.php'], {cwd: root, env, encoding: 'utf8'});
const customerNew = execFileSync('php', ['tests/support/customer_contact_edit_page.php'], {cwd: root, env, encoding: 'utf8'});
const customerExisting = execFileSync('php', ['tests/support/customer_contact_edit_page.php', 'existing'], {cwd: root, env, encoding: 'utf8'});
const offer = execFileSync('php', ['-r', `ob_start(); require 'tests/support/customer_contact_list_page.php'; ob_end_clean(); $customer=['id'=>8,'name'=>'Testfirma']; $contactId=0; $input=[]; $error=''; $branches=[]; require 'app/Views/offers/customer-contact-create.php';`], {cwd: root, env, encoding: 'utf8'});
(async () => {
  const browser = await chromium.launch({headless: true, ...(process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE ? {executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE} : {})});
  try {
    for (const [html, endpoint] of [[direct, '/system/customer-contact/signature-extract'], [offer, '/system/offers/customer-contact/signature-extract'], [customerNew, '/system/customer-contact/signature-extract'], [customerExisting, '/system/customer-contact/signature-extract']]) {
      assert.ok(!html.includes('synthetic-browser-key'), 'API key leaked into HTML');
      const page = await browser.newPage();
      let requests = 0, fields = {first_name: 'Anna', last_name: 'Muster', email: 'anna@example.test', phone: '+43 1 123456', customer_id: '999'};
      let release, waiting = false, failed = false;
      await page.route('http://signature.test/**', async route => {
        const url = new URL(route.request().url());
        if (url.pathname === endpoint) {
          requests++;
          const data = new URLSearchParams(route.request().postData());
          assert.equal(route.request().method(), 'POST');
          assert.deepEqual([...data.keys()].sort(), ['_csrf', 'text']);
          assert.ok(data.get('_csrf'));
          if (waiting) await new Promise(resolve => { release = resolve; });
          await route.fulfill({status: failed ? 429 : 200, contentType: 'application/json', body: JSON.stringify(failed ? {ok: false, error: 'Testlimit erreicht'} : {ok: true, fields})});
        } else {
          await route.fulfill({contentType: 'text/html', body: html.replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi, '').replace(/<link\b[^>]*>/gi, '')});
        }
      });
      await page.goto('http://signature.test/form');
      await page.addScriptTag({content: script});
      const form = page.locator('form').filter({has: page.locator('[data-signature-source]')});
      const source = page.locator('[data-signature-source]'), button = page.locator('[data-signature-ai]'), status = page.locator('[data-signature-status]');
      assert.equal(await button.isEnabled(), true);
      await button.click();
      await page.waitForFunction(() => document.querySelector('[data-signature-status]').textContent.includes('Bitte eine Signatur'));
      assert.equal(requests, 0);
      const company = await form.locator('[name="customer_id"]').inputValue();
      const contactId = await form.locator('[name="id"]').count() ? await form.locator('[name="id"]').inputValue() : null;
      await source.fill('Anna Muster\nanna@example.test');
      const lastName = await form.locator('[name="last_name"]').inputValue() || 'Bereits eingetragen';
      await page.locator('[name="last_name"]').fill(lastName);
      await button.click();
      await page.waitForFunction(() => document.querySelector('[name="first_name"]').value === 'Anna');
      assert.equal(await page.locator('[name="last_name"]').inputValue(), lastName);
      assert.equal(await form.locator('[name="customer_id"]').inputValue(), company);
      if (contactId !== null) assert.equal(await form.locator('[name="id"]').inputValue(), contactId);
      if (contactId === '42') {
        assert.equal(await form.locator('[name="note"]').inputValue(), 'Interne Notiz erhalten');
        assert.equal(await form.locator('[name="is_primary"]').isChecked(), true);
        assert.equal(await page.locator('#customerContactDeleteForm').count(), 1);
      }
      assert.equal(await source.inputValue(), 'Anna Muster\nanna@example.test');
      assert.match(await status.textContent(), /Bitte.*prüfen/);
      assert.match(await status.textContent(), /Anrede manuell/);
      fields.salutation = 'frau';
      fields.phone = '+43 3882 2552-0';
      await page.locator('[name="phone"]').fill('');
      await button.click();
      await page.waitForFunction(() => document.querySelector('[name="salutation"]').value === 'frau');
      assert.equal(await page.locator('[name="phone"]').inputValue(), '+43 3882 2552-0');
      await page.locator('[name="salutation"]').selectOption('herr');
      await button.click();
      await page.waitForFunction(() => !document.querySelector('[data-signature-ai]').disabled);
      assert.equal(await page.locator('[name="salutation"]').inputValue(), 'herr', 'Manual salutation overwritten');
      // Edits while the request runs must survive; duplicate clicks remain disabled.
      waiting = true;
      await page.locator('[name="first_name"]').fill('');
      await button.click();
      await page.waitForFunction(() => document.querySelector('[data-signature-ai]').disabled);
      while (!release) await new Promise(resolve => setTimeout(resolve, 10));
      await page.locator('[name="first_name"]').fill('Manuell');
      release(); release = null;
      await page.waitForFunction(() => !document.querySelector('[data-signature-ai]').disabled);
      assert.equal(await page.locator('[name="first_name"]').inputValue(), 'Manuell');
      // Responses for stale source text are discarded.
      await page.locator('[name="first_name"]').fill('');
      await button.click();
      while (!release) await new Promise(resolve => setTimeout(resolve, 10));
      await source.fill('Andere Person');
      release(); release = null;
      await page.waitForFunction(() => !document.querySelector('[data-signature-ai]').disabled);
      assert.equal(await page.locator('[name="first_name"]').inputValue(), '');
      assert.match(await status.textContent(), /inzwischen geändert/);
      waiting = false; failed = true;
      await button.click();
      await page.waitForFunction(() => document.querySelector('[data-signature-status]').textContent === 'Testlimit erreicht');
      assert.equal(await source.inputValue(), 'Andere Person');
      // Existing local action still works and makes no API request.
      const before = requests;
      await source.fill('Anna Muster\nanna@example.test');
      await page.locator('[data-signature-parse]').click();
      await page.waitForFunction(() => document.querySelector('[name="first_name"]').value === 'Anna');
      assert.equal(requests, before);
      await page.close();
    }
    console.log('Direct, offer and customer-bound new/existing contact forms: AI transfer, preserved assignments, manual edits, stale responses, errors and local fallback passed.');
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
