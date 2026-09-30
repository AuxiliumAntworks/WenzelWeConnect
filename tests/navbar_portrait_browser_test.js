'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');

(async () => {
  const browser = await chromium.launch({headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    const page = await browser.newPage({reducedMotion: 'reduce', hasTouch: true});
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/*', route => {
      const url = new URL(route.request().url());
      if (url.pathname.startsWith('/system/workspace/')) {
        return route.fulfill({json:{ok:true,items:[],results:[],revision:'1',unavailable:[],date:'28.09.2026'}});
      }
      if (url.pathname === '/fixture') {
        const html = execFileSync('php', [path.join(__dirname, 'support/submenu_navigation_page.php'), url.search.slice(1)]).toString();
        return route.fulfill({contentType: 'text/html', body: html});
      }
      // Load a real logo: a broken image masks collisions with header controls.
      const file = path.join(__dirname, '../public', ['/system/asset', '/asset/public-logo-dark'].includes(url.pathname) ? 'signatur/logo.svg' : url.pathname);
      return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path: file}) : route.abort();
    });
    for (const variant of ['', 'tenant_switch=1']) {
    for (const width of [320, 360, 375, 390, 430, 600]) {
      const height = width === 320 ? 568 : 740;
      await page.setViewportSize({width, height});
      await page.goto('http://navbar.test/fixture?' + variant);
      await page.locator('.w-logo').evaluate(img => img.decode());
      const geometry = await page.evaluate(() => {
        const nav = document.querySelector('.w-top');
        const nodes = [nav.querySelector('.uk-logo'), nav.querySelector('.w-mobile-btn'), ...Array.from(nav.querySelectorAll('.wc-nav-actions .wc-nav-control, .wc-nav-actions .wc-tenant-label, .w-user-pill--initials')).filter(node => node.getClientRects().length)];
        return {nav: nav.getBoundingClientRect().toJSON(), main: document.querySelector('main').getBoundingClientRect().toJSON(), boxes: nodes.map(node => ({label: node.getAttribute('aria-label') || node.className, ...node.getBoundingClientRect().toJSON()})), logo: nav.querySelector('.w-logo').getBoundingClientRect().toJSON()};
      });
      for (const box of [...geometry.boxes, geometry.logo]) {
        assert.ok(box.width > 0 && box.left >= 0 && box.right <= width, `${width}: element fits ${JSON.stringify(box)}`);
        assert.ok(box.top >= 0 && box.bottom <= geometry.nav.bottom, `${width}: navbar contains element`);
      }
      for (let i = 0; i < geometry.boxes.length; i++) {
        const a = geometry.boxes[i];
        assert.ok(a.width >= 44 && a.height >= 44, `${width}: touch target ${a.label}`);
        for (const b of geometry.boxes.slice(i + 1)) {
          assert.ok(a.right <= b.left || b.right <= a.left || a.bottom <= b.top || b.bottom <= a.top, `${width}: overlapping ${a.label} / ${b.label}`);
        }
      }
      assert.ok(geometry.main.top >= geometry.nav.bottom, `${width}: content starts below navbar`);
      assert.ok(geometry.nav.height <= 120, `${width}: compact header ${JSON.stringify(geometry)}`);
      assert.equal(await page.locator('nav [data-nav-search], nav [data-nav-workspace], nav .wc-nav-mail, nav .wc-nav-settings, nav .w-user-menu:visible').count(), 0, 'Only tenant control remains in mobile navbar');
      assert.equal(await page.locator('[data-mobile-nav-actions] > *').count(), 4);
      assert.ok(geometry.nav.height <= 72, 'Mobile navbar uses one compact row');
      if (variant) {
        await page.locator('.wc-tenant-menu > summary').tap();
        const tenant = await page.locator('.wc-tenant-dropdown').boundingBox();
        assert.ok(tenant.x >= 0 && tenant.x + tenant.width <= width && tenant.y + tenant.height <= height, `${width}: tenant menu fits ${JSON.stringify(tenant)}`);
        await page.locator('.wc-tenant-menu > summary').tap();
      }
      if ([320, 390].includes(width)) await page.screenshot({path: `/tmp/weconnect-navbar-portrait-${width}${variant ? '-tenant' : ''}.png`});
      await page.locator('.w-mobile-btn').tap();
      await page.locator('#w-offcanvas').waitFor({state: 'visible'});
      assert.ok(await page.locator('.uk-offcanvas-bar').evaluate(el => el.scrollWidth <= el.clientWidth + 1), `${width}: mobile menu fits`);
      await page.locator('[data-mobile-nav-actions]').scrollIntoViewIfNeeded();
      const actionBoxes = await page.locator('[data-mobile-nav-actions] .wc-nav-control, [data-mobile-nav-actions] .w-user-pill--initials').evaluateAll(nodes => nodes.map(node => node.getBoundingClientRect().toJSON()));
      for (const box of actionBoxes) assert.ok(box.width >= 44 && box.height >= 44 && box.left >= 0 && box.right <= width, `Menu icons remain touch-sized and fit: ${JSON.stringify(box)}`);
      if (!variant && width === 390) await page.screenshot({path:'/tmp/weconnect-mobile-menu-actions.png'});
      assert.equal(await page.locator('[data-mobile-nav-actions] .w-user-menu').count(), 0, 'User icon is replaced by final main group');
      assert.equal(await page.locator('#w-offcanvas > .uk-offcanvas-bar > ul > li:last-child [data-mobile-nav-group="user"] .wc-mobile-nav__title').textContent(), 'Benutzermenü');
      await page.locator('.wc-nav-settings > button').tap();
      assert.equal(await page.locator('#wc-settings-menu').isVisible(), false, 'Settings icon uses mobile settings group');
      assert.equal(await page.locator('[data-mobile-nav-group="settings"]').evaluate(el => el.open), true);
      await page.locator('[data-mobile-nav-group="settings"] > summary').tap();
      const revenue = page.locator('#w-offcanvas a.wc-mobile-nav__summary[href="/system/revenue"]');
      assert.equal(await revenue.count(), 1, 'Revenue remains a direct main item');
      const groups = page.locator('[data-mobile-nav-group]');
      assert.deepEqual(await groups.evaluateAll(els => els.map(el => [el.dataset.mobileNavGroup, el.open])), [['customers', false], ['leads', false], ['offers', true], ['settings', false], ['tools', false], ['user', false]]);
      for (const [key, desktop] of Object.entries({customers: '.wc-nav-panel--customers', leads: '.wc-nav-panel--leads', offers: '.wc-nav-mega--offers', settings: '#wc-settings-menu', tools: '.wc-nav-panel--tools', user: '.w-user-menu'})) {
        const group = page.locator(`[data-mobile-nav-group="${key}"]`);
        const summary = group.locator('summary');
        const links = el => Array.from(el.querySelectorAll('a.w-submenu-link')).map(a => [a.getAttribute('href'), a.textContent.trim()]);
        assert.deepEqual(await group.evaluate(links), await page.locator(desktop).evaluate(links), `${key}: desktop and mobile entries/order match`);
        if (key === 'offers') await summary.tap();
        assert.equal(await group.locator('.wc-mobile-nav__body').isVisible(), false);
        await summary.tap();
        assert.equal(await group.locator('.wc-mobile-nav__body').isVisible(), true);
        const summaryBox = await summary.boundingBox();
        assert.ok(summaryBox.height >= 44 && summaryBox.height <= 60, 'Compact main menu row with a full touch target');
        assert.ok(await group.evaluate(el => el.scrollWidth <= el.clientWidth + 1), `${width}: ${key} accordion fits`);
        await summary.focus();
        await page.keyboard.press('Space');
        assert.equal(await group.locator('.wc-mobile-nav__body').isVisible(), false);
        await page.keyboard.press('Enter');
        assert.equal(await group.locator('.wc-mobile-nav__body').isVisible(), true);
        await summary.tap();
      }
      if (!variant && [320, 390].includes(width)) {
        await page.locator('[data-mobile-nav-group="user"] > summary').tap();
        await page.locator('[data-mobile-nav-group="user"]').scrollIntoViewIfNeeded();
        await page.screenshot({path: `/tmp/weconnect-mobile-user-menu-${width}.png`});
        await page.locator('[data-mobile-nav-group="user"] > summary').tap();
        await page.locator('[data-mobile-nav-group="customers"]').scrollIntoViewIfNeeded();
        await page.screenshot({path: `/tmp/weconnect-mobile-groups-${width}.png`});
        await page.locator('[data-mobile-nav-group="customers"] > summary').tap();
        await page.screenshot({path: `/tmp/weconnect-mobile-groups-open-${width}.png`});
      }
      await page.keyboard.press('Escape');
      await page.locator('#w-offcanvas').waitFor({state: 'hidden'});
      assert.equal(await page.locator('#draft').inputValue(), 'Entwurf erhalten');
    }
    }
    await page.evaluate(() => { window.originalSearch = document.querySelector('[data-nav-search]'); });
    for (const width of [1920, 390, 1920, 390]) {
      await page.setViewportSize({width, height:900});
      await page.waitForFunction(desktop => document.querySelector('nav').contains(document.querySelector('[data-nav-search]')) === desktop, width === 1920);
      assert.ok(await page.evaluate(() => window.originalSearch === document.querySelector('[data-nav-search]')), 'Original control survives responsive moves');
      assert.equal(await page.locator('[data-nav-search]').count(), 1, 'No duplicate controls after resize');
      assert.equal(await page.locator('nav .w-user-menu').isVisible(), width === 1920, 'Desktop user control returns after resize');
      assert.equal(await page.locator('nav .wc-tenant-switch').count(), 1, 'Tenant stays in navbar');
    }
    await page.goto('http://navbar.test/fixture?workspace=1');
    await page.waitForFunction(() => !document.querySelector('[data-nav-search]').disabled);
    await page.locator('.w-mobile-btn').tap();
    await page.locator('[data-nav-search]').tap();
    await page.locator('#w-offcanvas').waitFor({state:'hidden'});
    await page.locator('#wc-workspace dialog').waitFor({state:'visible'});
    assert.equal(await page.locator('#wc-workspace input[type="search"]').evaluate(el => el === document.activeElement), true, 'Search receives focus after closing drawer');
    await page.locator('[data-search-close]').click();
    await page.locator('.w-mobile-btn').tap();
    await page.locator('[data-nav-workspace]').tap();
    await page.locator('#w-offcanvas').waitFor({state:'hidden'});
    await page.locator('#wc-workspace-pins').waitFor({state:'visible'});
    assert.equal(await page.locator('#wc-workspace-pins').evaluate(el => el === document.activeElement), true, 'Desk receives focus after closing drawer');
    await page.locator('[data-workspace-close]').click();
    // The tenant header is wider while the desk is visible. Closing it must
    // align the actual navigation controls with the content edge immediately.
    for (const width of [1920, 2560]) {
      await page.setViewportSize({width, height:1080});
      await page.goto('http://navbar.test/fixture?tenant_switch=1&workspace=1');
      await page.locator('#wc-workspace-pins').waitFor({state:'visible'});
      const nav = page.locator('.w-top > .w-container');
      const openBox = await nav.boundingBox();
      for (const closeVia of ['button', 'toggle', 'escape']) {
        if (closeVia === 'button') await page.locator('[data-workspace-close]').click();
        else if (closeVia === 'toggle') await page.locator('[data-nav-workspace]').click();
        else await page.keyboard.press('Escape');
        await page.locator('#wc-workspace-pins').waitFor({state:'hidden'});
        const main = await page.locator('main.w-container').boundingBox();
        const closedBox = await nav.boundingBox();
        assert.equal(closedBox.x, main.x, 'Logo keeps the shared left edge');
        assert.equal(closedBox.width, main.width, 'Closed desk aligns navigation to page width');
        assert.ok(closedBox.width < openBox.width, 'Navigation moves left after closing desk');
        assert.equal(await page.locator('[data-nav-workspace]').getAttribute('aria-expanded'), 'false');
        assert.equal(await page.locator('#draft').inputValue(), 'Entwurf erhalten');
        await page.locator('[data-nav-workspace]').click();
        await page.locator('#wc-workspace-pins').waitFor({state:'visible'});
        assert.equal((await nav.boundingBox()).width, openBox.width, 'Reopening restores wide tenant navigation');
      }
    }
    assert.deepEqual(errors, []);
    console.log('Navbar portrait: real logo, no overlap, touch targets, settings, user/tenant menus and drawer at 320–600px passed');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
