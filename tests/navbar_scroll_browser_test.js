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
    page.setDefaultTimeout(10000);
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/*', route => {
      const url = new URL(route.request().url());
      if (url.pathname === '/fixture') {
        const html = execFileSync('php', [path.join(__dirname, 'support/submenu_navigation_page.php'), url.search.slice(1)]).toString()
          .replace('</main>', '<div class="w-tabs-shell"><ul class="uk-tab wc-tenant-switcher"><li class="uk-active"><a href="#draft">Wenzel Logistics</a></li></ul></div><div id="scroll-content" style="height:3000px;position:relative;background:#fff">Langer Seiteninhalt</div></main>');
        return route.fulfill({contentType: 'text/html', body: html});
      }
      const file = path.join(__dirname, '../public', ['/system/asset', '/asset/public-logo-dark'].includes(url.pathname) ? 'signatur/logo.svg' : url.pathname);
      return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path: file}) : route.abort();
    });
    for (const variant of ['', 'tenant_switch=1']) {
    for (const width of [1440, 1024, 600, 390, 320]) {
      await page.setViewportSize({width, height: 844});
      await page.goto('http://navbar.test/fixture?' + variant);
      const nav = page.locator('nav.w-top');
      await page.locator('.w-logo').evaluate(img => img.decode());
      const initial = await nav.boundingBox();
      const initialLogo = await page.locator('.w-logo').boundingBox();
      if (process.env.NAVBAR_SCREENSHOT_DIR) await page.screenshot({path: path.join(process.env.NAVBAR_SCREENSHOT_DIR, `before-${width}${variant ? '-tenant' : ''}.png`)});
      const main = await page.locator('main').boundingBox();
      assert.ok(main.y >= initial.y + initial.height, `${width}: content starts below navbar`);
      for (const scrollY of [450, 1600]) {
        await page.evaluate(y => window.scrollTo(0, y), scrollY);
        await page.waitForFunction(y => Math.abs(window.scrollY - y) < 1, scrollY);
        await page.waitForFunction(() => document.querySelector('.w-top').classList.contains('wc-nav--compact'));
        await page.waitForFunction(w => document.querySelector('.w-top').getBoundingClientRect().height === (w <= 600 ? 36 : 40), width);
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
        const compactBox = await nav.boundingBox();
        assert.ok(compactBox.height < initial.height, `${width}: navbar shrinks`);
        assert.ok((await page.locator('.w-logo').boundingBox()).height < initialLogo.height, `${width}: logo shrinks`);
        const targets = await page.locator('nav .wc-nav-control:visible, nav .wc-tenant-label:visible, nav .w-mobile-btn:visible').evaluateAll(nodes => nodes.map(n => n.getBoundingClientRect().toJSON()));
        for (const box of targets) assert.ok(box.height >= (width <= 600 ? 28 : 32) && box.width >= (width <= 600 ? 28 : 32), `${width}: target dimensions`);
        if (width <= 600) assert.equal(compactBox.height, 36);
        if (process.env.NAVBAR_SCREENSHOT_DIR) await page.screenshot({path: path.join(process.env.NAVBAR_SCREENSHOT_DIR, `after-${width}${variant ? '-tenant' : ''}.png`)});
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
        assert.ok(Math.abs(geometry.mainTop - (main.y - scrollY)) < 1, `${width}: page scrolls below navbar ${JSON.stringify({geometry,main,scrollY})}`);
        assert.equal(geometry.foreground, true, `${width}: navbar covers passing content`);
        assert.equal(geometry.overflow, false, `${width}: no horizontal page overflow`);
        const toolbar = await page.locator('.wc-tenant-toolbar').evaluate(n => n.getBoundingClientRect().top);
        assert.ok(Math.abs(toolbar - compactBox.height) < 1, `${width}: Tenant toolbar follows compact navbar ${toolbar} vs ${compactBox.height}`);
      }
      if (variant) {
        await page.locator('.wc-tenant-menu > summary').click();
        const tenantBox = await page.locator('.wc-tenant-dropdown').boundingBox();
        assert.ok(tenantBox.x >= 0 && tenantBox.x + tenantBox.width <= width, 'Compact tenant menu fits viewport');
        await page.locator('.wc-tenant-menu > summary').click();
      }
      if (!await page.locator('.w-mobile-btn').isVisible()) {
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
      for (const [y, compact] of [[40, true], [16, false], [80, false], [81, true]]) {
        await page.evaluate(value => window.scrollTo(0, value), y);
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
        assert.equal(await nav.evaluate(n => n.classList.contains('wc-nav--compact')), compact, 'Stable scroll threshold');
      }
      await page.evaluate(() => window.scrollTo(0, 0));
      await page.waitForFunction(() => window.scrollY === 0);
      await page.waitForFunction(() => !document.querySelector('.w-top').classList.contains('wc-nav--compact'));
      await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
      assert.equal((await nav.boundingBox()).height, initial.height, 'Original navbar height restored');
      assert.equal(await page.locator('#draft').inputValue(), 'Entwurf erhalten');
      assert.ok(Math.abs((await page.locator('main').boundingBox()).y - main.y) < 1, `${width}: No layout jump after scrolling`);
    }
    }
    assert.deepEqual(errors, []);
    console.log('Navbar scroll: desktop, tablet, mobile, dropdowns and offcanvas passed');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
