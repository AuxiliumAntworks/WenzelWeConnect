'use strict';
const assert = require('node:assert/strict');
const path = require('node:path');
const fs = require('node:fs');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');

(async () => {
  const browser = await chromium.launch({headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    const page = await browser.newPage({reducedMotion: 'reduce'});
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/*', route => {
      const url = new URL(route.request().url());
      if (url.pathname === '/fixture') {
        const html = execFileSync('php', [path.join(__dirname, 'support/submenu_navigation_page.php')]).toString()
          .replace('</main>', '<div id="scroll-content" style="height:3000px;position:relative;background:#fff">Langer Seiteninhalt</div></main>');
        return route.fulfill({contentType: 'text/html', body: html});
      }
      const file = path.join(__dirname, '../public', url.pathname);
      return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path: file}) : route.abort();
    });
    for (const width of [1440, 1024, 390]) {
      await page.setViewportSize({width, height: 844});
      await page.goto('http://navbar.test/fixture');
      const nav = page.locator('nav.w-top');
      const initial = await nav.boundingBox();
      const main = await page.locator('main').boundingBox();
      assert.ok(main.y >= initial.y + initial.height, `${width}: content starts below navbar`);
      for (const scrollY of [450, 1600]) {
        await page.evaluate(y => window.scrollTo(0, y), scrollY);
        await page.waitForFunction(y => Math.abs(window.scrollY - y) < 1, scrollY);
        const geometry = await page.evaluate(() => {
          const nav = document.querySelector('nav.w-top');
          return {
            top: nav.getBoundingClientRect().top,
            mainTop: document.querySelector('main').getBoundingClientRect().top,
            foreground: nav.contains(document.elementFromPoint(innerWidth / 2, 20)),
            overflow: document.documentElement.scrollWidth > innerWidth,
          };
        });
        assert.ok(Math.abs(geometry.top) < 1, `${width}: navbar stays at viewport top`);
        assert.ok(Math.abs(geometry.mainTop - (main.y - scrollY)) < 1, `${width}: page scrolls below navbar`);
        assert.equal(geometry.foreground, true, `${width}: navbar covers passing content`);
        assert.equal(geometry.overflow, false, `${width}: no horizontal page overflow`);
      }
      if (width > 1100) {
      await page.locator('.wc-nav-settings > button').click();
      const settings = page.locator('#wc-settings-menu');
      await settings.waitFor({state: 'visible'});
      const panelBox = await settings.boundingBox();
      const navBox = await nav.boundingBox();
      assert.ok(Math.abs(panelBox.y - navBox.y - navBox.height) < 2, `${width}: dropdown below pinned navbar`);
      assert.ok(panelBox.y + panelBox.height <= 844, `${width}: dropdown fits viewport`);
      await page.keyboard.press('Escape');
      await settings.waitFor({state: 'hidden'});
      } else {
        await page.locator('.w-mobile-btn').click();
        await page.locator('#w-offcanvas').waitFor({state: 'visible'});
        await page.locator('.wc-nav-settings > button').click();
        assert.ok(await page.locator('#wc-mobile-nav-settings').evaluate(el => el.open), 'Settings icon opens the mobile settings group');
        assert.ok(await page.locator('.uk-offcanvas-bar').evaluate(el => {
          const box = el.getBoundingClientRect();
          return el.contains(document.elementFromPoint(box.left + 30, box.top + 30));
        }), 'Mobile drawer remains above navbar');
        await page.keyboard.press('Escape');
        await page.locator('#w-offcanvas').waitFor({state: 'hidden'});
      }
      await page.evaluate(() => window.scrollTo(0, 0));
      await page.waitForFunction(() => window.scrollY === 0);
      assert.ok(Math.abs((await page.locator('main').boundingBox()).y - main.y) < 1, 'No layout jump after scrolling');
    }
    assert.deepEqual(errors, []);
    console.log('Navbar scroll: desktop, tablet, mobile, dropdowns and offcanvas passed');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
