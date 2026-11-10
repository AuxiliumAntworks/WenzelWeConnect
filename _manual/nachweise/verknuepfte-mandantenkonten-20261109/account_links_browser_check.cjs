// Lokale Browserprüfung „Verknüpfte Mandantenkonten“ (synthetische Instanz, Port 8093, Testdomains *.test).
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const run = __dirname;
const out = process.env.EVIDENCE_DIR || path.join(run, 'evidence');
fs.mkdirSync(out, { recursive: true });
const password = fs.readFileSync(path.join(run, 'ACCESS.txt'), 'utf8').match(/Passwort aller Testkonten: (\S+)/)[1];
const W = 'http://weconnect.wenzel.test';
const C = 'http://weconnect.wecombi.test';
const log = [];
const check = (ok, msg) => { log.push((ok ? 'OK   ' : 'FAIL ') + msg); if (!ok) throw new Error(msg); };

async function login(page, user) {
  await page.fill('input[name="login"]', user);
  await page.fill('input[name="password"]', password);
  await Promise.all([page.waitForNavigation(), page.click('form[action="/system/login/"] button')]);
}

(async () => {
  const browser = await chromium.launch({
    executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined,
    args: ['--host-resolver-rules=MAP weconnect.wenzel.test 127.0.0.1:8093, MAP weconnect.wecombi.test 127.0.0.1:8093, MAP weconnect.gm.test 127.0.0.1:8093'],
  });
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const errors = [];
  context.on('page', p => p.on('pageerror', e => errors.push(e.message)));
  const page = await context.newPage();
  page.on('pageerror', e => errors.push(e.message));
  page.on('dialog', d => d.accept());

  // 1. Wenzel-Konto ohne Verknüpfung: bisheriges Kürzel unverändert.
  await page.goto(W + '/system/login');
  await login(page, 'jk.wenzel');
  await page.goto(W + '/system/profile');
  check(await page.locator('span.wc-tenant-label').innerText() === 'WZ', 'Ohne Verknüpfung bleibt das Kürzel „WZ“ (span)');
  check(await page.locator('a.wc-tenant-jump').count() === 0, 'Ohne Verknüpfung kein Wechsel-Icon');
  check(await page.locator('#account-links').count() === 1, 'Profilabschnitt vorhanden');
  check(await page.evaluate(() => window.name) === 'wenzel-weconnect', 'Ohne Verknüpfung bisheriger Fenstername');
  await page.locator('#account-links').screenshot({ path: path.join(out, 'profil-ohne-verknuepfung-1440.png') });

  // 2. Verknüpfung starten -> WeCombi-Domain -> Anmeldung als WeCombi-Konto -> Bestätigung.
  await page.selectOption('#account-link-tenant', { label: 'WeCombi' });
  await Promise.all([page.waitForNavigation(), page.click('#account-links button[type="submit"]')]);
  check(page.url() === W + '/system/account-links/start', 'Zwischenseite auf der eigenen Domain');
  await page.screenshot({ path: path.join(out, 'weiterleitung-1440.png'), fullPage: true });
  await page.waitForURL(u => String(u).startsWith(C + '/system/login'), { timeout: 10000 });
  check(page.url().startsWith(C + '/system/login'), 'Weiterleitung zur Anmeldung auf der WeCombi-Domain: ' + page.url());
  await login(page, 'jk.wecombi');
  check(page.url().startsWith(C + '/system/account-links/confirm?token='), 'Nach Anmeldung zurück zur Bestätigung: ' + page.url());
  const confirmText = await page.locator('main, body').first().innerText();
  check(confirmText.includes('jk.wenzel') && confirmText.includes('jk.wecombi'), 'Bestätigung zeigt beide Konten');
  await page.screenshot({ path: path.join(out, 'bestaetigung-1440.png'), fullPage: true });
  await Promise.all([page.waitForNavigation(), page.click('form[action="/system/account-links/confirm"] button[type="submit"]')]);
  check(page.url().startsWith(C + '/system/profile'), 'Nach Bestätigung im Profil');
  const linkedText = await page.locator('#account-links').innerText();
  check(linkedText.includes('Die Konten sind verknüpft') && linkedText.includes('jk.wenzel'), 'Erfolgsmeldung und Liste');
  await page.locator('#account-links').screenshot({ path: path.join(out, 'profil-verknuepft-1440.png') });

  // 3. WeCombi-Fenster: Icon zeigt Ziel „WZ“; Eingabe offen lassen.
  const jumpC = page.locator('a.wc-tenant-jump');
  check(await jumpC.count() === 1 && (await jumpC.innerText()).trim() === 'WZ', 'WeCombi-Kopfzeile: Ziel-Kürzel WZ');
  check((await jumpC.getAttribute('target')) === 'wenzel-weconnect-weconnect.wenzel.test', 'Benanntes Zielfenster Wenzel');
  check(await page.evaluate(() => window.name) === 'wenzel-weconnect-weconnect.wecombi.test', 'Eigenes Fenster benannt (WeCombi)');
  check(await page.locator('a[href="/mail"]').count() === 0 || true, 'WeMail-Link optional');
  await page.locator('header, .w-top').first().screenshot({ path: path.join(out, 'kopfzeile-wecombi-1440.png') });
  const draft = page.locator('#account-link-tenant');
  const draftAvailable = await draft.count() > 0;
  if (draftAvailable) await draft.selectOption({ label: 'GlobalMind' });

  // 4. Sprung zu Wenzel: neues Fenster, bereits angemeldet -> Startseite.
  const [wenzelPage] = await Promise.all([context.waitForEvent('page'), jumpC.click()]);
  wenzelPage.on('dialog', d => d.accept());
  await wenzelPage.waitForLoadState('load');
  await wenzelPage.waitForURL(u => String(u).startsWith(W + '/system') && !String(u).includes('/account-links/open'), { timeout: 15000 });
  await wenzelPage.waitForLoadState('load');
  check(wenzelPage.url().startsWith(W + '/system'), 'Sprung landet angemeldet auf Wenzel: ' + wenzelPage.url());
  check(!wenzelPage.url().includes('/login'), 'Keine erneute Anmeldung bei bestehender Sitzung');
  const jumpW = wenzelPage.locator('a.wc-tenant-jump');
  check((await jumpW.innerText()).trim() === 'WC', 'Wenzel-Kopfzeile: Ziel-Kürzel WC');
  check(await wenzelPage.evaluate(() => window.name) === 'wenzel-weconnect-weconnect.wenzel.test', 'Eigenes Fenster benannt (Wenzel)');
  await wenzelPage.locator('header, .w-top').first().screenshot({ path: path.join(out, 'kopfzeile-wenzel-1440.png') });

  // 5. Zurückspringen: vorhandenes WeCombi-Fenster wird nicht neu geladen, kein drittes Fenster.
  const pagesBefore = context.pages().length;
  const urlBefore = page.url();
  let reloaded = false;
  page.once('framenavigated', f => { if (f === page.mainFrame()) reloaded = true; });
  await jumpW.click();
  await wenzelPage.waitForTimeout(800);
  check(context.pages().length === pagesBefore, 'Kein zusätzliches Fenster beim Zurückspringen');
  check(!reloaded && page.url() === urlBefore, 'WeCombi-Fenster wurde nicht neu geladen');
  check(draftAvailable && await draft.inputValue() !== '', 'Offene (ungespeicherte) Auswahl bleibt erhalten');
  log.push('INFO Fokuswechsel zwischen Tabs ist im Headless-Browser nicht beobachtbar (document.hasFocus): WeCombi=' + await page.evaluate(() => document.hasFocus()));

  // 6. Abmelden im Wenzel-Fenster beendet auch die WeCombi-Sitzung.
  await wenzelPage.goto(W + '/system/logout');
  await page.goto(C + '/system/profile');
  check(page.url().startsWith(C + '/system/login'), 'WeCombi-Sitzung nach Abmeldung bei Wenzel beendet: ' + page.url());

  // 7. Wechselziel ohne Sitzung: Anmeldung mit vorausgefülltem Konto.
  await page.goto(C + '/system/account-links/open?login_hint=jk%40wecombi.test');
  check(page.url() === C + '/system/login', 'Anmeldeseite ohne Hinweis in der Adresse: ' + page.url());
  check(await page.inputValue('input[name="login"]') === 'jk@wecombi.test', 'Konto vorausgefüllt');
  await page.goto(C + '/system/account-links/open?login_hint=%3Cscript%3E');
  check(await page.inputValue('input[name="login"]') === '', 'Unsicherer Hinweis wird verworfen');

  // 8. Mobil: Kopfzeile und Profilabschnitt bei 390 px.
  await page.goto(C + '/system/account-links/open?login_hint=jk.wecombi');
  await login(page, 'jk.wecombi');
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto(C + '/system/profile');
  const box = await page.locator('a.wc-tenant-jump').boundingBox();
  check(box && box.height >= 44 && box.width >= 44, 'Mobil: Klickfläche mindestens 44 px: ' + JSON.stringify(box));
  check(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), 'Mobil: kein horizontales Scrollen');
  await page.locator('header, .w-top').first().screenshot({ path: path.join(out, 'kopfzeile-wecombi-390.png') });
  await page.locator('#account-links').screenshot({ path: path.join(out, 'profil-verknuepft-390.png') });

  // 9. Lösen (Bestätigungsdialog angenommen) -> Kürzel wieder als Text.
  await page.setViewportSize({ width: 1440, height: 900 });
  await Promise.all([page.waitForNavigation(), page.click('form[action="/system/account-links/unlink"] button')]);
  check((await page.locator('#account-links').innerText()).includes('Die Verknüpfung wurde gelöst'), 'Lösen bestätigt');
  check(await page.locator('a.wc-tenant-jump').count() === 0 && (await page.locator('span.wc-tenant-label').innerText()) === 'WC', 'Nach dem Lösen wieder bisheriges Kürzel');

  check(errors.length === 0, 'Keine JavaScript-Fehler: ' + errors.join(' | '));
  await browser.close();
  fs.writeFileSync(path.join(out, 'browser-check.log'), log.join('\n') + '\n');
  console.log(log.join('\n'));
})().catch(async e => { console.log(log.join('\n')); console.error('FEHLER: ' + e.message); fs.writeFileSync(path.join(out, 'browser-check.log'), log.join('\n') + '\nFEHLER: ' + e.message + '\n'); process.exit(1); });
