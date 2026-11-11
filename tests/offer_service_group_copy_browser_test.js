'use strict';
// Nutzerauftrag 10.11.2026: Leistungsgruppe am Schreibtisch anheften und in das geöffnete Angebot einfügen.
// Synthetische Bausteinübersicht (echter show.php-Ausschnitt) + echter workspace.js; Serverantworten werden simuliert.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { spawn, execFileSync } = require('node:child_process');
const { chromium } = require('playwright');

const root = path.join(__dirname, '..');
const baseRoot = process.env.GROUP_COPY_BASE_ROOT || '';
const out = process.env.GROUP_COPY_VISUAL_DIR || '';
const shell = execFileSync('php', ['-r', `
  function e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
  function csrf_token(){return 'desk-csrf';}
  $version='test';$tenant=1;$workspace='test-workspace';
  ob_start();require ${JSON.stringify(path.join(root, 'app/Views/workspace/shell.php'))};
  echo preg_replace('~<script[^>]*></script>~','',ob_get_clean());`], { encoding: 'utf8' });

function server(dir, port) {
  const child = spawn('php', ['-S', `127.0.0.1:${port}`, '-t', path.join(dir, 'public'), path.join(dir, 'tests/support/offer_block_overview_router.php')], { cwd: dir, stdio: 'ignore' });
  return child;
}
const wait = ms => new Promise(resolve => setTimeout(resolve, ms));

(async () => {
  const port = 18000 + Math.floor(Math.random() * 1000);
  const servers = [server(root, port)];
  const basePort = port + 1;
  if (baseRoot) servers.push(server(baseRoot, basePort));
  await wait(700);
  const browser = await chromium.launch({ headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined });
  try {
    for (const width of [1440, 390]) {
      const page = await browser.newPage({ viewport: { width, height: 900 } });
      const errors = []; page.on('pageerror', error => errors.push(error.message));
      let pins = [], version = 0, posted = null;
      const card = id => ({ type: 'service_group', id, label: 'Leistungsgruppe', title: 'Teil- und Komplettladungen', meta: 'K-100 · Muster Logistik · AN-2026-001', url: `/system/offers/show?id=9&tenant=1#moved-${id}`, status: 'draft' });
      await page.route('**/system/workspace/pins**', async route => {
        if (route.request().method() === 'POST') {
          const body = new URLSearchParams(route.request().postData());
          assert.equal(body.get('_csrf'), 'desk-csrf'); assert.equal(body.get('revision'), String(version));
          pins = JSON.parse(body.get('items')); version++;
        }
        return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true, items: pins.map(pin => card(pin.id)), revision: String(version) }) });
      });
      await page.route('**/system/workspace/today**', route => route.fulfill({ contentType: 'application/json', body: '{"ok":true,"items":[],"unavailable":[],"more":false,"date":"10.11.2026"}' }));
      await page.route('**/system/offers/service-groups', async route => {
        posted = Object.fromEntries(new URLSearchParams(route.request().postData()));
        return route.fulfill({ contentType: 'text/html', body: '<!doctype html><title>Eingefügt</title><p id="inserted">Eingefügt</p>' });
      });
      const open = async (url, base = false) => {
        await page.goto(url); await page.waitForLoadState('networkidle');
        if (base) return;
        await page.evaluate(html => { document.body.insertAdjacentHTML('beforeend', html); }, shell);
        await page.addStyleTag({ path: path.join(root, 'public/assets/admin/workspace.css') });
        await page.addScriptTag({ path: path.join(root, 'public/assets/admin/workspace.js') });
        await page.waitForFunction(() => !document.querySelector('[data-workspace-message]')?.textContent);
      };

      // Bearbeitbares Angebot: Plus im Gruppenkopf, kein Verschieben-Symbol mehr; Bausteine behalten „Gruppe zuordnen“.
      if (baseRoot && out) {
        await open(`http://127.0.0.1:${basePort}/?mode=normal`, true);
        await page.screenshot({ path: path.join(out, `before-normal-${width}.png`), fullPage: true });
        await open(`http://127.0.0.1:${basePort}/?mode=locked`, true);
        await page.screenshot({ path: path.join(out, `before-locked-${width}.png`), fullPage: true });
      }
      await open(`http://127.0.0.1:${port}/?mode=normal`);
      const groupRow = page.locator('#moved-300');
      const pin = groupRow.locator('[data-service-group-pin] .wc-pin-action');
      assert.equal(await pin.count(), 1, 'Anheften fehlt im Gruppenkopf');
      assert.equal(await pin.getAttribute('title'), 'Leistungsgruppe anheften');
      assert.equal(await pin.getAttribute('aria-label'), 'Teil- und Komplettladungen anheften');
      assert.equal(await groupRow.locator('[title="Leistungsgruppe verschieben"]').count(), 0, 'Verschieben-Symbol im Gruppenkopf');
      assert.equal(await page.locator('#moved-301 [title="Gruppe zuordnen"]').count(), 1, 'Bausteinzuordnung entfernt');
      assert.equal(await groupRow.locator('[data-service-handle]').count(), 1, 'Griff am Zeilenanfang fehlt');
      const box = await pin.boundingBox(); assert.ok(box.width >= 24 && box.height >= 24, 'Anheften zu klein ' + JSON.stringify(box));
      assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Horizontaler Überlauf');
      if (out) await page.screenshot({ path: path.join(out, `after-normal-${width}.png`), fullPage: true });

      await pin.click();
      await page.waitForFunction(() => document.querySelector('[data-entity-key="service_group:300"]'));
      assert.deepEqual(pins, [{ type: 'service_group', id: 300 }]);
      const deskCard = page.locator('.wc-workspace-pins [data-entity-key="service_group:300"]');
      assert.equal(await deskCard.locator('.wc-badge').innerText(), 'Leistungsgruppe');
      const insert = deskCard.locator('.wc-workspace-item-insert');
      assert.equal(await insert.innerText(), 'In dieses Angebot einfügen');
      const insertBox = await insert.boundingBox(); assert.ok(insertBox.height >= 44, 'Einfügen-Klickfläche < 44 px');
      const panelBox = await page.locator('.wc-workspace-pins').boundingBox();
      assert.ok(insertBox.x >= panelBox.x && insertBox.x + insertBox.width <= panelBox.x + panelBox.width + 0.5, 'Einfügen ragt aus dem Schreibtisch');
      if (out) { await wait(700); await page.screenshot({ path: path.join(out, `after-desk-${width}.png`), fullPage: false, animations: 'disabled' }); }
      // Abbrechen sendet nichts.
      page.once('dialog', dialog => dialog.dismiss());
      await insert.click(); await wait(200); assert.equal(posted, null, 'Abbruch hat gesendet');
      page.once('dialog', dialog => { assert.ok(dialog.message().includes('„Teil- und Komplettladungen“')); dialog.accept(); });
      await Promise.all([page.waitForURL('**/system/offers/service-groups'), insert.click()]);
      assert.equal(posted.action, 'copy_group'); assert.equal(posted.source_group_id, '300');
      assert.equal(posted.offer_id, '10'); assert.equal(posted.revision, 'synthetic'); assert.ok(posted.csrf, 'CSRF fehlt');

      // Gesperrtes Angebot: Anheften bleibt, Einfügen wird nicht angeboten.
      posted = null;
      await open(`http://127.0.0.1:${port}/?mode=locked`);
      assert.equal(await page.locator('#moved-300 [data-service-group-pin] .wc-pin-action').count(), 1, 'Anheften fehlt bei gesperrtem Angebot');
      await page.locator('[data-nav-workspace]').count() || await page.evaluate(() => document.querySelector('.wc-workspace-pins').hidden = false);
      await page.waitForFunction(() => document.querySelector('[data-entity-key="service_group:300"]'));
      assert.equal(await page.locator('.wc-workspace-item-insert').count(), 0, 'Einfügen bei gesperrtem Angebot');
      assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Horizontaler Überlauf (gesperrt)');
      if (out) await page.screenshot({ path: path.join(out, `after-locked-${width}.png`), fullPage: true });

      // Angebot im rechten Detailbereich (gleiche Herkunft): Einfügen zielt auf das eingebettete Angebot.
      if (width === 1440) {
        await page.route('**/pane-host', route => route.fulfill({ contentType: 'text/html', body: '<!doctype html><html><body><main class="w-container"><h1>Liste</h1></main><div data-offer-pane data-layout="split"><iframe data-wc-offer-frame src="/?mode=normal" style="width:1200px;height:700px"></iframe></div></body></html>' }));
        await page.goto(`http://127.0.0.1:${port}/pane-host`);
        await page.evaluate(html => { document.body.insertAdjacentHTML('beforeend', html); }, shell);
        await page.addStyleTag({ path: path.join(root, 'public/assets/admin/workspace.css') });
        await page.addScriptTag({ path: path.join(root, 'public/assets/admin/workspace.js') });
        await page.evaluate(() => { const frame = document.querySelector('iframe'); frame.src = frame.src; });
        await page.waitForFunction(() => document.querySelector('iframe').contentDocument?.querySelector('#moved-300 .wc-pin-action'));
        await page.evaluate(() => document.querySelector('.wc-workspace-pins').hidden = false);
        await page.waitForFunction(() => document.querySelector('.wc-workspace-item-insert'));
        page.once('dialog', dialog => dialog.accept());
        await page.locator('.wc-workspace-item-insert').click();
        await page.waitForFunction(() => document.querySelector('iframe').contentDocument?.querySelector('#inserted'));
        assert.equal(posted.action, 'copy_group'); assert.equal(posted.source_group_id, '300'); assert.equal(posted.offer_id, '10');
        assert.equal(await page.locator('h1').innerText(), 'Liste', 'Elternseite wurde verlassen');
      }
      assert.deepEqual(errors, []);
      await page.close();
    }
    console.log('PASS: Leistungsgruppe anheften (bearbeitbar/gesperrt, Desktop/Mobil), Gruppenkopf ohne Verschieben-Symbol, Einfügen mit Bestätigung/Abbruch, gesperrt ohne Einfügen, eingebetteter Detailbereich.');
  } finally {
    await browser.close();
    servers.forEach(child => child.kill());
  }
})().catch(error => { console.error(error); process.exit(1); });
