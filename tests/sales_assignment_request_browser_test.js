'use strict';
const assert = require('node:assert/strict');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.join(__dirname, '..');
(async () => {
  const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    const page = await browser.newPage();
    // All requests are intercepted; clicking cannot write to a live application.
    await page.route('**/*', route => route.fulfill({contentType:'text/html; charset=utf-8',body:''}));
    async function load(mode) {
      await page.goto('https://fixture.invalid/');
      const html = execFileSync('php',[path.join(__dirname,'support/sales_assignment_request_page.php'),mode],{encoding:'utf8'});
      await page.setContent(html);
      await page.addScriptTag({path:path.join(root,'public/vendor/editorjs/editorjs.umd.js')});
      await page.addScriptTag({path:path.join(root,'public/assets/admin/editorjs-init.js')});
      await page.addScriptTag({path:path.join(root,'public/assets/admin/global-toast.js')});
      await page.evaluate(() => document.dispatchEvent(new Event('DOMContentLoaded')));
    }
    await load('request');
    const reason = page.locator('textarea[name="reason"]');
    assert.equal(await reason.isVisible(),true,'Required reason must remain visible after global editor initialization');
    assert.equal(await page.locator('.w-editorjs-holder').count(),0,'Plain reason must not become an Editor.js JSON field');
    await page.locator('form button').click();
    assert.equal(await reason.evaluate(el=>el.validity.valueMissing),true,'Empty required reason still blocks submission');
    const text = 'Übernahme für Müller & Söhne\nBitte ab nächsten Montag.';
    await reason.fill(text);
    let posted = page.waitForRequest(req=>req.method()==='POST');
    await page.locator('form button').click();
    let data = new URLSearchParams((await posted).postData());
    assert.equal(data.get('reason').replace(/\r\n/g,'\n'),text,'Entered reason is sent as UTF-8 plain text');
    assert.equal(data.get('entity_type'),'customer');
    assert.equal(data.get('entity_id'),'1');
    assert.equal(data.get('_csrf'),'isolated-csrf');
    for (const action of ['approve','reject']) {
      await load('review');
      const note = page.locator('textarea[name="decision_note"]');
      assert.equal(await note.isVisible(),true);
      await note.fill('Geprüft für Österreich');
      posted = page.waitForRequest(req=>req.method()==='POST');
      await page.locator('button[value="'+action+'"]').click();
      data = new URLSearchParams((await posted).postData());
      assert.equal(data.get('decision_note'),'Geprüft für Österreich');
      assert.equal(data.get('action'),action,'Native submit preserves the selected decision button');
      assert.equal(data.get('request_id'),'4');
    }
    for (const mode of ['error','success']) {
      await load(mode);
      assert.equal(await page.locator('[data-w-toast-ignore="1"]').count(),mode==='success'?2:1,'Result/error remains on page after toast initialization');
      assert.equal(await page.locator('form').count(),mode==='success'?0:1);
    }
    console.log('sales assignment request browser tests passed');
  } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
