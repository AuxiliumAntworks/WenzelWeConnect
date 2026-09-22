'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.join(__dirname, '..');
const overview = '/system/settings/offers';
const patterns = '/system/settings/design-patterns';
(async () => {
 const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
 try {
  const page = await browser.newPage({reducedMotion:'reduce'});
  const errors = []; page.on('pageerror', error => errors.push(error.message));
  await page.route('**/*', route => {
   const url = new URL(route.request().url());
   if (url.pathname.startsWith('/system/')) return route.fulfill({contentType:'text/html; charset=utf-8', body:execFileSync('php',[path.join(__dirname,'support/settings_navigation_page.php'),url.pathname])});
   const file = path.join(root,'public',url.pathname);
   return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path:file}) : route.abort();
  });
  for (const width of [2680,1920,768,390]) {
   await page.setViewportSize({width,height:1000});
   await page.goto('http://settings.test'+overview);
   const action = page.locator('.w-actionbar');
   const style = await action.evaluate(el => ({background:getComputedStyle(el).backgroundImage,radius:getComputedStyle(el).borderRadius,after:getComputedStyle(el,'::after').content,color:getComputedStyle(el.querySelector('h2')).color}));
   assert.match(style.background,/145deg/); assert.match(style.background,/radial-gradient/);
   assert.equal(style.radius,'8px'); assert.equal(style.after,'none'); assert.equal(style.color,'rgb(255, 255, 255)');
   const headerBox = await page.locator('main > header').boundingBox();
   const actionBox = await action.boundingBox();
   assert.equal(actionBox.x,headerBox.x); assert.equal(actionBox.width,headerBox.width);
   assert.equal(await page.locator('[data-settings-back]').count(),0);
   assert.equal(await page.locator('[href="/system/logout"]').getAttribute('data-settings-detail'),null);
   await page.locator(`[href="${patterns}"]`).click();
   if (width === 2680) {
    const frame = page.frameLocator('[data-wc-offer-frame]');
    await frame.locator('[data-settings-back]').waitFor();
    assert.equal(new URL(page.url()).pathname,overview);
    assert.equal((await page.locator('[data-offer-pane]').boundingBox()).x,1360);
    assert.equal(await frame.locator('[data-settings-back]').innerText(),'Zurück zu den Einstellungen');
    await frame.locator('[data-offer-pane-full]').waitFor();
    await page.reload(); await frame.locator('[data-settings-back]').waitFor();
    await page.screenshot({path:'/private/tmp/weconnect-settings-pane.png'});
    await frame.locator('[data-settings-back]').click();
    assert.equal(await page.locator('[data-offer-pane]').isVisible(),false);
    await page.locator('[href="/system/settings/design"]').click();
    await frame.locator('input').fill('Geändert');
    page.once('dialog', dialog => dialog.dismiss()); await frame.locator('[data-settings-back]').click();
    assert.equal(await frame.locator('input').inputValue(),'Geändert');
    page.once('dialog', dialog => dialog.accept()); await frame.locator('[data-settings-back]').click();
    assert.equal(await page.locator('[data-offer-pane]').isVisible(),false);
   } else {
    await page.waitForURL('**'+patterns);
    assert.equal(await page.locator('[data-settings-back]').getAttribute('href'),overview);
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
    await page.locator('[data-settings-back]').click(); await page.waitForURL('**'+overview);
   }
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
   await page.screenshot({path:`/private/tmp/weconnect-settings-${width}.png`});
  }
  assert.deepEqual(errors,[]);
  console.log('Settings: action surface, alignment, back navigation, right pane, reload, dirty guard and mobile passed.');
 } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
