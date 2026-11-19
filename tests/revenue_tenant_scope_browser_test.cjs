'use strict';
// Nutzerauftrag 19.11.2026: Umsätze mandantenfähig. Lokale synthetische Webinstanz (eigene Kopie, BASE/RUNTIME per
// Umgebung). Prüft Zeile „Umsätze“ in den Mandantenfreigaben, Freischaltung, Umsatzmodul je Mandant, Kundenseite.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright');
const base = process.env.BASE || 'http://127.0.0.1:8088';
const runtime = process.env.RUNTIME || ('/private/tmp/weconnect-web-' + process.getuid());
const access = process.env.ACCESS_FILE || (runtime + '/ACCESS.txt');
const evidence = process.env.EVIDENCE_DIR || '';
(async () => {
  assert.equal(fs.readFileSync(runtime + '/instance-marker', 'utf8').trim(), 'weconnect-local-web-synthetic-only-v1');
  const password = fs.readFileSync(access, 'utf8').match(/^Passwort: (.+)$/m)[1];
  // HOST_RULES (optional): eigene Instanz unter einem nicht auflösbaren Testnamen, z. B. "MAP wc-umsatz.local.invalid 127.0.0.1:8097".
  const args = process.env.HOST_RULES ? ['--host-resolver-rules=' + process.env.HOST_RULES] : [];
  const browser = await chromium.launch({headless: true, args, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    for (const [label, viewport] of [['desktop', {width: 1440, height: 900}], ['mobile', {width: 390, height: 844}]]) {
      const page = await browser.newPage({viewport});
      const shot = async name => { if (evidence) await page.screenshot({path: path.join(evidence, `${label}-${name}.png`), fullPage: true}); };
      const noOverflow = async () => assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), 'Horizontal page overflow');
      const body = async () => page.locator('body').innerText();
      await page.goto(base + '/system/login/');
      await page.fill('input[name="login"]', 'local-admin');
      await page.fill('input[name="password"]', password);
      await Promise.all([page.waitForNavigation(), page.press('input[name="password"]', 'Enter')]);
      assert.ok(!page.url().includes('/system/login'), 'Login erfolgreich');
      const switchTo = async name => {
        await page.goto(base + '/system/tenant-home');
        const active = n => page.evaluate(n => [...document.querySelectorAll('form[data-tenant-switch-form] button')].some(x => x.disabled && x.textContent.trim().startsWith(n)), n);
        if (!(await active(name))) {
          await Promise.all([page.waitForNavigation(), page.evaluate(n => { [...document.querySelectorAll('form[data-tenant-switch-form] button')].find(x => x.textContent.trim().startsWith(n)).form.submit(); }, name)]);
        }
        assert.ok(await active(name), 'Arbeitsmandant aktiv: ' + name);
      };
      const revenueRow = () => page.locator('tr', {has: page.locator('td[data-label="Bereich"] strong', {hasText: 'Umsätze'})});

      // Wenzel (Bestandsmandant): Zeile „Umsätze“, bisheriger Weg, Kundendaten fehlen.
      await switchTo('Wenzel');
      let response = await page.goto(base + '/system/settings/tenant-releases?tenant=1');
      assert.equal(response.status(), 200);
      assert.equal(await revenueRow().count(), 1, 'Zeile Umsätze vorhanden');
      const wRow = await revenueRow().innerText();
      assert.ok(wRow.includes('Bisheriger Weg'), 'Status Bisheriger Weg');
      for (const t of ['Kundendaten freigeschaltet', 'Mandantenweg für alle Funktionen umgesetzt', 'Globaler Schalter TENANT_REVENUE_READS eingeschaltet', 'Rollen mit Umsatzrechten']) assert.ok(wRow.includes(t), 'Prüfpunkt ' + t);
      assert.ok(wRow.includes('Nicht möglich'), 'Wenzel ohne Kundendaten nicht freischaltbar');
      const areaNames = await page.locator('td[data-label="Bereich"] strong').allInnerTexts();
      assert.deepEqual(areaNames, ['Kundendaten', 'Angebote', 'Ausschreibungen', 'Umsätze'], 'Reihenfolge der Fachbereiche');
      await noOverflow(); await shot('01-freigaben-wenzel');

      // Umsatzmodul im bisherigen Weg (Wenzel): nur Wenzel-Buchungen.
      response = await page.goto(base + '/system/revenue?period=year&year=2026');
      assert.equal(response.status(), 200);
      let text = await body();
      assert.ok(text.includes('13.333') && !text.includes('77.777') && !text.includes('81.110'), 'Wenzel sieht nur eigene Umsätze');
      await noOverflow(); await shot('02-umsatz-wenzel');
      response = await page.goto(base + '/system/revenue/bookings?period=year&year=2026');
      text = await body();
      assert.ok(text.includes('W-1') && !text.includes('G-1'), 'Buchungsliste Wenzel');
      await shot('03-buchungen-wenzel');

      if (label === 'desktop') {
        // GlobalMind vor Freischaltung: Umsatzmodul gesperrt.
        await switchTo('GlobalMind');
        response = await page.goto(base + '/system/revenue');
        assert.equal(response.status(), 403, 'GlobalMind ohne Freischaltung gesperrt');
        await shot('04-umsatz-globalmind-gesperrt');
        // Freischalten mit Begründung (Verwaltung im Arbeitsbereich des Bestandsmandanten).
        await switchTo('Wenzel');
        await page.goto(base + '/system/settings/tenant-releases?tenant=2');
        const gRow = await revenueRow().innerText();
        assert.ok(gRow.includes('Gesperrt') && gRow.includes('Freischalten'), 'GlobalMind freischaltbar');
        await noOverflow(); await shot('05-freigaben-globalmind-vorher');
        await revenueRow().locator('a:has-text("Freischalten")').click();
        await page.waitForSelector('#tenant-release-confirm');
        assert.ok((await page.locator('#tenant-release-confirm').innerText()).includes('„Umsätze“'), 'Bestätigung nennt Umsätze');
        await shot('06-freigabe-bestaetigung');
        await page.fill('#wc-reason', 'Lokaler Test Umsätze GlobalMind');
        await Promise.all([page.waitForURL(/saved=1/), page.locator('#tenant-release-confirm button[type="submit"]').click()]);
        text = await body();
        assert.ok((await revenueRow().innerText()).includes('Freigeschaltet'), 'Status Freigeschaltet');
        assert.ok(text.includes('Umsätze freigeschaltet · Lokaler Test Umsätze GlobalMind'), 'Historie');
        await noOverflow(); await shot('07-freigaben-globalmind-freigeschaltet');
      }

      // GlobalMind freigeschaltet: nur GlobalMind-Buchungen (Sysadmin ohne Rolle).
      await switchTo('GlobalMind');
      response = await page.goto(base + '/system/revenue?period=year&year=2026');
      assert.equal(response.status(), 200);
      text = await body();
      assert.ok(text.includes('81.110') && !text.includes('13.333'), 'GlobalMind sieht nur eigene Umsätze');
      await noOverflow(); await shot('08-umsatz-globalmind');
      response = await page.goto(base + '/system/revenue/mappings');
      text = await body();
      assert.ok(text.includes('300') && !text.includes('Unbekannt W'), 'Offene Zuordnungen nur GlobalMind');
      await noOverflow(); await shot('09-zuordnungen-globalmind');
      // Kundenseite im Mandantenweg zeigt GlobalMind-Umsatz.
      response = await page.goto(base + '/system/customers/show?id=1&revenue_year=2026');
      assert.equal(response.status(), 200);
      text = await body();
      assert.ok(text.includes('77.777') && !text.includes('11.111'), 'Kundenseite GlobalMind-Umsatz');
      await noOverflow(); await shot('10-kunde-globalmind');
      // Kundenseite Wenzel (bisheriger Weg) nur Wenzel-Umsatz.
      await switchTo('Wenzel');
      response = await page.goto(base + '/system/customers/show?id=1&revenue_year=2026');
      text = await body();
      assert.ok(!text.includes('77.777'), 'Kundenseite Wenzel ohne GlobalMind-Umsatz');
      await noOverflow(); await shot('11-kunde-wenzel');
      await page.close();
    }
    console.log('OK revenue_tenant_scope_browser_test');
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exit(1); });
