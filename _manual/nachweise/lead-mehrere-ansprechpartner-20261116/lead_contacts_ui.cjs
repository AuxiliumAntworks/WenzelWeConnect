// Lokale UI-Prüfung „mehrere Ansprechpartner je Lead“ (synthetische Webinstanz 127.0.0.1:8088).
const { chromium } = require('playwright');
const fs = require('fs');
const out = process.argv[2];
const base = 'http://127.0.0.1:8088';
const pass = (fs.readFileSync('/private/tmp/weconnect-web-501/ACCESS.txt', 'utf8').match(/Passwort:\s*(\S+)/) || [])[1];
const log = (...a) => console.log(...a);
function check(ok, msg) { if (!ok) throw new Error('FAIL: ' + msg); log('ok  ' + msg); }

(async () => {
  const browser = await chromium.launch({ executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
  const page = await ctx.newPage();
  const errors = [];
  page.on('pageerror', e => errors.push(e.message));
  page.on('console', m => { if (m.type() === 'error') errors.push(m.text()); });
  await page.goto(base + '/system/login');
  await page.fill('input[name=login]', 'local-admin');
  await page.fill('input[name=password]', pass);
  await Promise.all([page.waitForNavigation(), page.click('form button.w-primary')]);

  // 1) Lead bearbeiten: Ausgangszustand
  await page.goto(base + '/system/leads/edit?id=1');
  await page.waitForSelector('#leadContactPicker');
  check(await page.locator('#leadAdditionalContactInputs input[name="additional_contacts_present"]').count() === 1, 'Marker im Formular');
  check(await page.inputValue('#leadContactFilter') === '', 'Suchfeld leer im Mehrfachmodus');
  check((await page.locator('#leadContactSelected').innerText()).includes('Hauptansprechpartner'), 'Hauptansprechpartner gekennzeichnet');
  if (await page.inputValue('#leadContact') !== '101') throw new Error('Testdaten bitte zurücksetzen (Lead 1 Haupt=101, keine weiteren)');
  await page.locator('#leadContactPicker').screenshot({ path: out + '/form-1440-initial.png' });

  const add = async (q, name) => {
    await page.fill('#leadContactFilter', q);
    const btn = page.locator('#leadContactResults button.w-lead-live-result', { hasText: name });
    await btn.first().waitFor({ timeout: 5000 });
    await btn.first().click();
  };
  await add('Bernd', 'Bernd');
  await add('Pilz', 'Paula');
  check(await page.locator('#leadAdditionalContactsSelected .w-lead-selected-value').count() === 2, 'Zwei weitere Ansprechpartner als Karten');
  check(await page.inputValue('#leadContactFilter') === '', 'Suchfeld nach Auswahl geleert');
  // bereits gewählte erscheinen nicht erneut
  await page.fill('#leadContactFilter', 'Bernd');
  await page.waitForTimeout(700);
  check(await page.locator('#leadContactResults button.w-lead-live-result', { hasText: 'Bernd' }).count() === 0, 'Gewählte Kontakte nicht erneut in Treffern');
  await page.fill('#leadContactFilter', '');
  await page.keyboard.press('Escape');
  // Paula zum Hauptansprechpartner
  await page.click('#leadAdditionalContactsSelected [data-contact-primary="103"]');
  check((await page.locator('#leadContactSelected').innerText()).includes('Paula'), 'Wechsel des Hauptansprechpartners');
  check(await page.inputValue('#leadContact') === '103', 'Hauptfeld enthält neue ID');
  const ids = await page.$$eval('#leadAdditionalContactInputs input[name="additional_contact_ids[]"]', els => els.map(e => e.value));
  check(JSON.stringify(ids) === JSON.stringify(['101', '102']), 'Bisheriger Haupt rückt an erste weitere Stelle: ' + ids);
  check((await page.locator('#leadSummaryContact').innerText()).includes('+2'), 'Zusammenfassung zeigt +2');
  await page.locator('#leadContactPicker').screenshot({ path: out + '/form-1440-multi.png' });
  await page.screenshot({ path: out + '/form-1440-page.png', fullPage: true });

  // Restsuche blockiert Speichern
  await page.fill('#leadContactFilter', 'xyz');
  await page.locator('#leadEditorForm button[type=submit]').last().click();
  await page.waitForTimeout(300);
  check(page.url().includes('/system/leads/edit'), 'Restsuche verhindert Absenden');
  check((await page.locator('#leadFormValidation').innerText()).includes('Trefferliste'), 'Meldung bei Restsuche');
  check(await page.getAttribute('#leadContactFilter', 'aria-invalid') === 'true', 'Suchfeld als fehlerhaft markiert');
  await page.fill('#leadContactFilter', '');
  await page.keyboard.press('Escape');

  // Bernd entfernen, speichern
  await page.click('#leadAdditionalContactsSelected [data-contact-remove="102"]');
  check(await page.locator('#leadAdditionalContactsSelected .w-lead-selected-value').count() === 1, 'Entfernen eines weiteren Ansprechpartners');
  await Promise.all([page.waitForNavigation(), page.locator('#leadEditorForm button[type=submit]').last().click()]);
  log('nach Speichern: ' + page.url());

  // 2) Detailansicht
  await page.goto(base + '/system/leads/show?id=1');
  const kpi = await page.locator('.w-lead-kpi', { hasText: 'Ansprechpartner' }).first().innerText();
  check(kpi.includes('+1'), 'Kopfkachel zeigt +1: ' + kpi.replace(/\s+/g, ' '));
  const sidebar = await page.locator('.w-lead-sidebar-card', { hasText: 'Kunde & Ansprechpartner' }).innerText();
  check(sidebar.includes('Hauptansprechpartner') && sidebar.includes('Paula') && sidebar.includes('Anna'), 'Kontaktblöcke Haupt + weitere');
  await page.locator('.w-lead-sidebar-card', { hasText: 'Kunde & Ansprechpartner' }).screenshot({ path: out + '/detail-1440-contacts.png' });
  await page.locator('.w-lead-kpi', { hasText: 'Ansprechpartner' }).first().screenshot({ path: out + '/detail-1440-kpi.png' });

  // 3) Stammdaten in der Detailansicht
  await page.locator('.js-lead-open-master-edit').first().click();
  await page.waitForSelector('#leadMasterContactCards .w-lead-selected-value');
  check(await page.locator('#leadMasterContactCards .w-lead-selected-value').count() === 2, 'Stammdaten zeigen 2 Karten');
  await page.fill('#leadMasterContactSearch', 'Peter');
  const r = page.locator('#leadMasterContactResults button', { hasText: 'Peter' });
  await r.first().waitFor({ timeout: 5000 }); await r.first().click();
  check(await page.locator('#leadMasterContactCards .w-lead-selected-value').count() === 3, 'Stammdaten: Kontakt ergänzt');
  await page.locator('#leadMasterContactCards').screenshot({ path: out + '/master-1440.png' });
  await Promise.all([page.waitForNavigation(), page.locator('form.w-lead-master-form button[type=submit]').first().click()]);
  log('nach Stammdaten-Speichern: ' + page.url());
  check(!page.url().includes('master_error'), 'Stammdaten ohne Fehler gespeichert');

  // 4) Liste + Suche
  await page.goto(base + '/system/leads?q=Peter');
  const row = await page.locator('tr.js-lead-row').first().innerText();
  check(row.includes('+2'), 'Liste zeigt +2 und findet über weiteren Kontakt: ' + row.replace(/\s+/g, ' ').slice(0, 120));
  await page.locator('tr.js-lead-row').first().screenshot({ path: out + '/list-1440-row.png' });
  await page.goto(base + '/system/leads?q=zzzkeintreffer');
  check(await page.locator('tr.js-lead-row').count() === 0, 'Suche ohne Treffer');

  // 5) Mobil
  const m = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, storageState: await ctx.storageState() });
  const mp = await m.newPage();
  mp.on('pageerror', e => errors.push('mobile: ' + e.message));
  await mp.goto(base + '/system/leads/edit?id=1');
  await mp.waitForSelector('#leadContactPicker');
  await mp.locator('#leadContactPicker').screenshot({ path: out + '/form-390-multi.png' });
  const overflow = await mp.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  check(overflow <= 0, 'Mobil kein horizontales Überlaufen (' + overflow + ')');
  const boxes = await mp.$$eval('#leadContactPicker .w-lead-selected-value [data-contact-remove]', els => els.map(e => { const r = e.getBoundingClientRect(); return [Math.round(r.width), Math.round(r.height), Math.round(r.right)]; }));
  check(boxes.every(b => b[0] >= 44 && b[1] >= 44 && b[2] <= 390), 'Mobil Entfernen-Buttons ≥44px und im Bild: ' + JSON.stringify(boxes));
  await mp.goto(base + '/system/leads/show?id=1');
  await mp.locator('.w-lead-sidebar-card', { hasText: 'Kunde & Ansprechpartner' }).screenshot({ path: out + '/detail-390-contacts.png' });
  await mp.goto(base + '/system/leads');
  await mp.screenshot({ path: out + '/list-390.png' });

  const relevant = errors.filter(e => !e.includes('404')); check(relevant.length === 0, 'Keine JS-Fehler (404 login-background lokal ausgenommen) ' + JSON.stringify(errors));
  await browser.close();
})().catch(e => { console.error(e.message); process.exit(1); });
