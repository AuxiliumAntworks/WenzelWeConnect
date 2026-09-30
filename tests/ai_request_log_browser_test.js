'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '..');
(async () => {
  let html = execFileSync('php', ['tests/support/ai_request_log_page.php'], {cwd:root, encoding:'utf8'});
  const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    const page = await browser.newPage(); const errors=[];
    page.on('pageerror', error=>errors.push(error.message));
    await page.route('**/*', route=> {
      const url = new URL(route.request().url());
      if (url.pathname === '/system/settings/ai-request-log') return route.fulfill({contentType:'text/html',body:html});
      const asset = path.join(root,'public',url.pathname);
      return fs.existsSync(asset) && fs.statSync(asset).isFile() ? route.fulfill({path:asset}) : route.abort();
    });
    for (const width of [1440,390]) {
      await page.setViewportSize({width,height:1000});
      await page.goto('http://ai-log.test/system/settings/ai-request-log');
      assert.equal(await page.getByRole('heading',{name:'KI-Protokoll',exact:true}).count(),1);
      assert.equal(await page.locator('tbody tr').count(),2);
      assert.deepEqual(await page.getByRole('region',{name:'Kennzahlen zur Filterauswahl'}).locator('dd').allTextContents(),['12','1.234','2.345,7']);
      assert.match(await page.getByRole('table').innerText(),/Erfolgreich/);
      assert.match(await page.getByRole('table').innerText(),/HTTP 429/);
      assert.equal(await page.getByText('Kontaktdaten aus Signatur oder Freitext erkennen und strukturieren.',{exact:true}).count(),2);
      assert.match(await page.getByRole('table').innerText(),/Verwendungszweck/i);
      assert.equal(await page.getByRole('link',{name:'OpenAI-Verbrauch öffnen',exact:true}).getAttribute('href'),'https://platform.openai.com/usage');
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth <= innerWidth+1));
      await page.screenshot({path:'/private/tmp/weconnect-ai-log-'+width+'.png',fullPage:true});
      await page.getByRole('link',{name:'Ältere Einträge',exact:true}).click();
      assert.equal(new URL(page.url()).searchParams.get('operation'),'contact_signature');
      assert.equal(new URL(page.url()).searchParams.get('before_id'),'42');
      await page.getByLabel('Ergebnis',{exact:true}).selectOption('error');
      await page.getByLabel('Mandanten-ID',{exact:true}).fill('2');
      await page.getByRole('button',{name:'Filtern',exact:true}).click();
      await page.waitForLoadState();
      const query=new URL(page.url()).searchParams;
      assert.equal(query.get('status'),'error'); assert.equal(query.get('tenant_id'),'2'); assert.equal(query.has('before_id'),false);
    }
    for (const scenario of ['empty','large']) {
      html = execFileSync('php', ['tests/support/ai_request_log_page.php','preview',scenario], {cwd:root, encoding:'utf8'});
      for (const width of [1440,390]) {
        await page.setViewportSize({width,height:1000});
        await page.goto('http://ai-log.test/system/settings/ai-request-log');
        const summary = page.getByRole('region',{name:'Kennzahlen zur Filterauswahl'});
        assert.deepEqual(await summary.locator('dd').allTextContents(), scenario === 'empty' ? ['0','0','—'] : ['123.456.789','123.456.789.012','123.456.789.012,3']);
        assert.ok(await summary.locator('dd').evaluateAll(nodes=>nodes.every(node=>node.scrollWidth <= node.clientWidth+1)));
        assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth <= innerWidth+1));
      }
    }
    assert.deepEqual(errors,[]);
    console.log('AI log browser: desktop/mobile, table, filter submission and cursor navigation passed.');
  } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
