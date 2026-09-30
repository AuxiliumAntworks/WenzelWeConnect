'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
const root=path.resolve(__dirname,'..');
const render=scenario=>execFileSync('php',['tests/support/mail_log_page.php',scenario],{cwd:root,encoding:'utf8'});
(async()=>{
  const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
  try {
    const page=await browser.newPage();const errors=[];const external=[];let scenario='list';
    page.on('pageerror',e=>errors.push(e.message));
    await page.route('**/*',route=>{
      const url=new URL(route.request().url());
      if(url.hostname!=='mail-log.test'){external.push(url.href);return route.abort();}
      if(url.pathname==='/system/settings/mail-log/show')return route.fulfill({contentType:'text/html',body:render('detail')});
      if(url.pathname==='/system/settings/mail-log')return route.fulfill({contentType:'text/html',body:render(scenario)});
      const asset=path.join(root,'public',url.pathname);
      return fs.existsSync(asset)&&fs.statSync(asset).isFile()?route.fulfill({path:asset}):route.abort();
    });
    for(const width of [1440,768,390,320]){
      await page.setViewportSize({width,height:1000});
      scenario='list';await page.goto('http://mail-log.test/system/settings/mail-log');
      await page.evaluate(()=>document.fonts.ready);
      assert.equal(await page.locator('h1').count(),1);
      assert.equal(await page.locator('header .wc-page-header__back').count(),1);
      assert.equal(await page.locator('tbody tr').count(),2);
      assert.match(await page.getByRole('table').innerText(),/Bcc: archiv@example.test/);
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'List viewport overflow '+width);
      await page.screenshot({path:'/private/tmp/weconnect-mail-log-list-'+width+'.png',fullPage:true});
      await page.getByLabel('Betreff, Absender oder Empfänger').fill('archiv@example.test');
      await page.getByLabel('Versandstatus').selectOption('accepted');
      await page.getByRole('button',{name:'Filtern',exact:true}).click();
      assert.equal(new URL(page.url()).searchParams.get('q'),'archiv@example.test');
      assert.equal(new URL(page.url()).searchParams.get('status'),'accepted');
      await page.getByRole('link',{name:'Ältere Einträge'}).click();
      assert.equal(new URL(page.url()).searchParams.get('before_id'),'42');
      await page.locator('tbody tr').first().locator('td').nth(1).click();
      await page.waitForURL('**/mail-log/show?id=43');
      await page.evaluate(()=>document.fonts.ready);
      assert.equal(await page.locator('h1').innerText(),'Maildetails');
      assert.equal(await page.locator('header .wc-page-header__back').count(),1);
      assert.match(await page.locator('dl').innerText(),/Bcc\s+archiv@example.test/);
      const summary=page.locator('summary');await summary.focus();await page.keyboard.press('Enter');
      assert.equal(await page.locator('details').getAttribute('open'),'');
      assert.match(await page.locator('details pre').innerText(),/window.mailScriptExecuted/);
      assert.equal(await page.evaluate(()=>window.mailScriptExecuted),undefined);
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Detail viewport overflow '+width);
      assert.ok(await page.locator('a.wc-button').evaluateAll(nodes=>nodes.every(n=>{const r=n.getBoundingClientRect();return n.scrollWidth<=n.clientWidth+1&&r.right<=innerWidth+1&&r.left>=0;})),'Button overflow '+width);
      await page.screenshot({path:'/private/tmp/weconnect-mail-log-detail-'+width+'.png',fullPage:true});
      for(const state of ['empty','error']){
        scenario=state;await page.goto('http://mail-log.test/system/settings/mail-log');
        assert.match(await page.locator('main').innerText(),state==='empty'?/Keine Nachrichten/:/Migration 365/);
        assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
      }
    }
    assert.deepEqual(errors,[]);assert.deepEqual(external,[]);
    console.log('Mail log browser: desktop/tablet/mobile, filters, row navigation, keyboard accordion, empty/error states and passive HTML passed.');
  }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
