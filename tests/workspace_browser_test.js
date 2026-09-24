'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('playwright');
(async () => {
  const browser = await chromium.launch({ headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined });
  try {
    const page = await browser.newPage({ viewport: { width: 1920, height: 1080 } });
    let pins = [], version = 0, conflict = false, failure = false;
    const errors = []; page.on('pageerror', error => { errors.push(error.message); console.error(error.message); });
    const names = ['Telefonat Musterkunde', 'Anna Muster', 'A-100 Transport', 'Ausschreibung Herbst'];
    const types = ['lead', 'contact', 'offer', 'tender'];
    const labels = ['Lead', 'Kontakt', 'Angebot', 'Ausschreibung'];
    const items = types.map((type, i) => ({ type, id: i + 1, title: names[i], label: labels[i], meta: 'MUS · Muster Logistik', url: '/system/' + type + '/show?id=' + (i + 1), due_at: '2026-09-22 14:00:00', reason: 'Heute fällig' }));
    const key = item => item.type + ':' + item.id;
    await page.route('**/*', async route => {
      const url = new URL(route.request().url());
      if (url.pathname.startsWith('/system/workspace/')) {
        assert.equal(url.searchParams.get('workspace'), 'test-workspace'); assert.equal(url.searchParams.get('tenant'), '1');
        const send = (data, status = 200) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(data) });
        if (url.pathname.endsWith('/pins')) {
          if (route.request().method() === 'POST') {
            const body = new URLSearchParams(route.request().postData());
            assert.equal(body.get('_csrf'), 'workspace-test-csrf');
            if (conflict) { conflict = false; return send({ ok: false, error: 'Anderes Fenster: bitte erneut versuchen.' }, 409); }
            if (failure) { failure = false; return send({ ok: false, error: 'Speichern fehlgeschlagen.' }, 503); }
            assert.equal(body.get('revision'), String(version)); pins = JSON.parse(body.get('items')); version++;
          }
          return send({ ok: true, items: pins.map(pin => items.find(item => key(item) === key(pin))), revision: String(version) });
        }
        if (url.pathname.endsWith('/today')) return send({ ok: true, items: [items[0]], date: '22.09.2026', unavailable: [], more: false });
        const q = url.searchParams.get('q');
        if (q === 'leer') return send({ ok: true, results: [], unavailable: [] });
        if (q === 'xss') return send({ ok: true, results: [{ ...items[0], title: '<img src=x onerror=alert(1)>' }], unavailable: [] });
        return send({ ok: true, results: items, unavailable: [] });
      }
      if (url.pathname === '/system/test-workspace') return route.fulfill({ contentType: 'text/html; charset=utf-8', body: execFileSync('php', [path.join(__dirname, 'support/workspace_page.php')]) });
      const file = path.join(__dirname, '../public', url.pathname);
      return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({ path: file }) : route.abort();
    });
    await page.goto('http://workspace.test/system/test-workspace');
    await page.waitForFunction(() => document.querySelectorAll('.wc-workspace-pin-action').length === 4);
    assert.equal(await page.locator('[data-workspace-toggle], [data-workspace-search], .wc-workspace-tools').count(), 0, 'Removed shortcut buttons leave no empty toolbar');
    assert.equal(await page.locator('.wc-workspace-pin-action').count(), 4);
    assert.equal(await page.locator('[data-nav-workspace] [uk-icon="desktop"]').count(), 1);
    assert.equal(await page.locator('[data-nav-workspace]').getAttribute('aria-expanded'), 'true');
    await page.setViewportSize({width:1691,height:1080});
    await page.waitForFunction(() => document.getElementById('wc-workspace-pins').hidden);
    await page.locator('[data-nav-workspace]').click();
    assert.equal(await page.locator('#wc-workspace-pins').isVisible(), true, 'Navbar opens overlay');
    await page.locator('[data-nav-workspace]').click();
    assert.equal(await page.locator('#wc-workspace-pins').isVisible(), false, 'Navbar closes overlay');
    await page.setViewportSize({width:1692,height:1080});
    await page.reload();
    await page.waitForFunction(() => !document.getElementById('wc-workspace-pins').hidden);
    await page.keyboard.press('Escape');
    assert.equal(await page.locator('#wc-workspace-pins').isVisible(), false, 'Escape closes even the docked desk');
    await page.setViewportSize({width:1800,height:1080});
    await page.evaluate(() => window.dispatchEvent(new Event('resize')));
    assert.equal(await page.locator('#wc-workspace-pins').isVisible(), false, 'Explicit close survives resizing');
    await page.locator('[data-nav-workspace]').click();
    assert.equal(await page.locator('#wc-workspace-pins').isVisible(), true, 'Navbar reopens docked desk');
    await page.locator('[data-nav-workspace]').click();
    assert.equal(await page.locator('[data-nav-workspace]').getAttribute('aria-expanded'), 'false');
    assert.equal(await page.locator('#wc-workspace-pins').isVisible(), false, 'Navbar closes docked desk');
    await page.locator('[data-nav-workspace]').click();
    await page.setViewportSize({width:1920,height:1080});
    for (const pin of await page.locator('.wc-workspace-pin-action').all()) {
      assert.equal((await pin.textContent()).trim(), '', 'Pin has no visible text');
      assert.equal(await pin.getAttribute('title'), 'Anheften');
      assert.equal(await pin.locator('[uk-icon*="plus"]').count(), 1);
      const geometry = await pin.evaluate(node => { const box=node.getBoundingClientRect(), host=node.parentElement.getBoundingClientRect(), css=getComputedStyle(node); return {right:host.right-box.right,width:box.width,height:box.height,shadow:css.boxShadow,border:css.borderWidth}; });
      assert.ok(geometry.right >= 0 && geometry.right <= 8, 'Plus sits at far right');
      assert.ok(geometry.width >= 44 && geometry.height >= 44, 'Accessible hit target');
      assert.equal(geometry.shadow, 'none'); assert.equal(geometry.border, '0px');
    }

    assert.equal(await page.locator('#wc-workspace-pins').isVisible(), true, 'Desk opens automatically when it fits');
    await page.locator('#lead-row').dispatchEvent('dragstart', { dataTransfer: await page.evaluateHandle(() => new DataTransfer()) });
    await page.locator('#lead-row').dispatchEvent('dragend');
    await page.locator('#wc-workspace-pins').evaluate(el=>el.style.animation='none');
    const aligned = await page.evaluate(() => {
      const nav = document.querySelector('.w-top > .w-container').getBoundingClientRect();
      const main = document.querySelector('main.w-container').getBoundingClientRect();
      const panel = document.getElementById('wc-workspace-pins').getBoundingClientRect();
      return { navX: nav.x, mainX: main.x, navRight: nav.right, mainRight: main.right, panelX: panel.x };
    });
    assert.ok(Math.abs(aligned.navX - aligned.mainX) < 1 && Math.abs(aligned.navRight - aligned.mainRight) < 1, 'Logo/navigation and content share the left workspace width');
    assert.ok(aligned.navRight <= aligned.panelX, 'Navigation leaves space for the sidebar');
    for (const width of [1800,1920,2560]) {
      await page.setViewportSize({width,height:1080});
      const spacing = await page.evaluate(() => {
        const main=document.querySelector('main.w-container'), style=getComputedStyle(main), box=main.getBoundingClientRect();
        const panel=document.getElementById('wc-workspace-pins').getBoundingClientRect();
        const nav=document.querySelector('.w-top > .w-container').getBoundingClientRect();
        return {width:box.width,left:box.left+parseFloat(style.paddingLeft),gap:panel.left-(box.right-parseFloat(style.paddingRight)),navLeft:nav.left,navRight:nav.right,mainLeft:box.left,mainRight:box.right,overflow:document.documentElement.scrollWidth>innerWidth};
      });
      assert.equal(spacing.mainLeft, 0, `Page stays left aligned at ${width}px`);
      assert.ok(spacing.gap > 0, 'Desk leaves content unobstructed');
      assert.ok(Math.abs(spacing.navLeft-spacing.mainLeft)<1 && Math.abs(spacing.navRight-spacing.mainRight)<1, 'Header stays aligned');
      assert.equal(spacing.width,1360,'Fixed page width is preserved');
      assert.equal(spacing.overflow,false);
    }
    await page.setViewportSize({width:1600,height:1080});
    assert.equal(await page.locator('#wc-workspace-pins').isVisible(),true,'Open fly-in survives resizing');
    assert.equal((await page.locator('main.w-container').boundingBox()).width,1360,'Narrow desktop preserves page width and uses optional overlay');
    await page.setViewportSize({width:1920,height:1080});
    await page.waitForFunction(() => !document.getElementById('wc-workspace-pins').hidden);

    assert.equal(await page.locator('[data-workspace-close]').isVisible(), true, 'Docked desk has a close action');
    await page.locator('[data-nav-workspace]').click();
    const closedNav = await page.locator('.w-top > .w-container').boundingBox();
    assert.equal(closedNav.x, 0, 'Closing keeps navigation left aligned');
    assert.equal((await page.locator('main.w-container').boundingBox()).x, 0, 'Closing keeps content left aligned');
    await page.locator('#lead-row').dispatchEvent('dragstart', { dataTransfer: await page.evaluateHandle(() => new DataTransfer()) });
    await page.locator('#lead-row').dispatchEvent('dragend');

    assert.equal(await page.locator('[data-today-items] .wc-agenda__row').count(), 1);
    for (const type of types) {
      await page.locator('#' + type + '-row').dragTo(page.locator('#wc-workspace-pins header'));
      await page.waitForFunction(n => document.querySelectorAll('[data-workspace-pin-list] .wc-workspace-item').length === n, types.indexOf(type) + 1);
    }
    assert.deepEqual(pins.map(item => item.type), types, 'All four record types can be dragged to sidebar');
    assert.equal(await page.locator('.wc-workspace-item--pinned .wc-badge [uk-icon]').count(), 4, 'Every pinned card has a type icon');
    const removeAction = page.locator('[data-workspace-pin-list]').getByRole('button', {name: 'Entfernen'}).first();
    assert.equal((await removeAction.textContent()).trim(), '', 'Remove uses a quiet icon');
    assert.equal(await removeAction.locator('[uk-icon*="close"]').count(), 1);
    assert.equal(await removeAction.getAttribute('title'), 'Vom Schreibtisch entfernen');
    assert.equal(await removeAction.evaluate(node => getComputedStyle(node).boxShadow), 'none');
    assert.equal(await removeAction.evaluate(node => getComputedStyle(node).borderWidth), '0px');

    await page.locator('[data-workspace-pin-list] [data-entity-key="tender:4"]').dragTo(page.locator('[data-workspace-pin-list] [data-entity-key="lead:1"]'));
    await page.waitForFunction(() => document.querySelector('[data-workspace-pin-list] .wc-workspace-item').dataset.entityKey === 'tender:4');
    await page.locator('[data-workspace-pin-list] [data-entity-key="lead:1"] button[aria-label$="nach oben"]').click();
    await page.waitForFunction(() => document.querySelector('[data-workspace-pin-list] .wc-workspace-item').dataset.entityKey === 'lead:1');
    await page.reload();
    await page.waitForFunction(() => document.querySelectorAll('[data-workspace-pin-list] .wc-workspace-item').length === 4);
    assert.equal(await page.locator('[data-workspace-pin-list] .wc-workspace-item').first().getAttribute('data-entity-key'), 'lead:1', 'Order persists over navigation');
    assert.equal(await page.locator('#wc-workspace-pins').isVisible(),true,'Reload automatically shows the desk when it fits');
    await page.locator('#lead-row').dispatchEvent('dragstart', { dataTransfer: await page.evaluateHandle(() => new DataTransfer()) });
    await page.locator('#lead-row').dispatchEvent('dragend');
    failure = true;
    await page.locator('[data-workspace-pin-list] .wc-workspace-item').first().getByRole('button', { name: 'Entfernen' }).click();
    await page.waitForFunction(() => document.querySelector('[data-workspace-message]').textContent.includes('fehlgeschlagen'));
    assert.equal(pins.length, 4, 'Failed save keeps existing entries');
    conflict = true;
    await page.locator('[data-workspace-pin-list] .wc-workspace-item').first().getByRole('button', { name: 'Entfernen' }).click();
    await page.waitForFunction(() => document.querySelector('[data-workspace-message]').textContent.includes('Anderes Fenster'));
    assert.equal(pins.length, 4, 'Revision conflict does not lose entries');
    await page.keyboard.press('Control+k');
    assert.equal(await page.locator('dialog').isVisible(), true);
    await page.locator('#wc-workspace-query').fill('Muster');
    await page.waitForFunction(() => document.querySelectorAll('[data-search-results] .wc-workspace-item').length === 4);
    assert.equal(await page.locator('[data-search-results] h3').count(), 4);
    assert.equal(await page.locator('[data-search-results] .wc-pin-action [uk-icon*="plus"]').count(), 4);
    assert.equal((await page.locator('[data-search-results] .wc-pin-action').allTextContents()).join('').trim(), '');
    await page.locator('#wc-workspace-query').fill('xss');
    await page.waitForFunction(() => document.querySelector('[data-search-results]').textContent.includes('<img'));
    assert.equal(await page.locator('[data-search-results] img').count(), 0, 'Search output is text, never HTML');
    await page.locator('#wc-workspace-query').fill('leer');
    await page.waitForFunction(() => document.querySelector('[data-search-status]').textContent === 'Keine Treffer.');
    await page.keyboard.press('Escape');
    assert.equal(await page.locator('dialog').isVisible(), false);
    await page.evaluate(() => { const row = document.createElement('tr'); row.innerHTML = '<td>Live-Ergebnis</td><td><a href="/system/leads/show?id=1">Details</a></td>'; document.querySelector('tbody').append(row); });
    await page.waitForFunction(() => document.querySelectorAll('.wc-workspace-pin-action').length === 5);
    await page.screenshot({ path: '/tmp/weconnect-workspace-desktop.png', fullPage: true });
    await page.setViewportSize({ width: 390, height: 844 });
    assert.equal(await page.locator('#wc-workspace-pins').isVisible(),true,'Fly-in remains open when resizing to mobile');
    await page.keyboard.press('Escape');
    await page.waitForFunction(() => document.getElementById('wc-workspace-pins').hidden);
    assert.equal(await page.locator('#wc-workspace-pins').isVisible(), false);
    await page.locator('#lead-row').dispatchEvent('dragstart', { dataTransfer: await page.evaluateHandle(() => new DataTransfer()) });
    await page.locator('#lead-row').dispatchEvent('dragend');
    assert.equal(await page.locator('#wc-workspace-pins').isVisible(), true);
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Mobile layout has no horizontal overflow');
    await page.locator('[data-workspace-pin-list] .wc-workspace-item').first().getByRole('button', { name: 'Entfernen' }).click();
    await page.waitForFunction(() => document.querySelectorAll('[data-workspace-pin-list] .wc-workspace-item').length === 3);
    await page.screenshot({ path: '/tmp/weconnect-workspace-mobile.png', fullPage: true });
    assert.deepEqual(errors, []);
    console.log('workspace browser tests passed');
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
