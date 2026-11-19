// Funktionspostfach in den Ansprechpartner-Masken (Nutzerauftrag 19.11.2026, Layout freigegeben): Checkbox erste Zeile
// im Bereich „Person“, Umschalten blendet Anrede/Titel/Vor-/Nachname und „Details“ aus und „Bezeichnung *“ ein,
// Pflichtfeldmarkierung, gespeicherter Zustand, Fehler vom Server, Stand vor Migration 522, Desktop und Mobil.
// Aufruf: node tests/customer_contact_function_mailbox_browser_test.cjs [Screenshot-Ordner]
const { spawn } = require('child_process');
const path = require('path');
const { chromium } = require('playwright');

const root = path.resolve(__dirname, '..');
const port = 19000 + Math.floor(Math.random() * 1000);
const base = `http://127.0.0.1:${port}`;
const shots = process.argv[2] || '';
const fail = (message) => { throw new Error(message); };

(async () => {
  const server = spawn('php', ['-S', `127.0.0.1:${port}`, path.join(root, 'tests/support/customer_contact_form_page.php')], { cwd: root, stdio: 'ignore' });
  await new Promise((resolve) => setTimeout(resolve, 700));
  const launch = process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE ? { executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE } : {};
  const browser = await chromium.launch(launch);
  try {
    for (const [label, width] of [['desktop', 1280], ['mobil', 390]]) {
      const page = await browser.newPage({ viewport: { width, height: 900 } });
      const errors = [];
      page.on('pageerror', (e) => errors.push(e.message));
      const visible = (selector) => page.locator(selector).isVisible();

      // Bearbeiten: Person
      await page.goto(`${base}/?filled=1`);
      await page.waitForSelector('[data-function-mailbox-toggle]');
      const toggleBox = await page.locator('[data-function-mailbox-toggle]').boundingBox();
      const salutationBox = await page.locator('#contactSalutation').boundingBox();
      if (!toggleBox || !salutationBox || toggleBox.y >= salutationBox.y) fail(`${label}: Checkbox nicht erste Zeile vor Anrede`);
      const personHeading = await page.locator('h3', { hasText: 'Person' }).boundingBox();
      if (toggleBox.y <= personHeading.y) fail(`${label}: Checkbox nicht im Bereich „Person“`);
      if (await page.locator('[data-function-mailbox-toggle]').isChecked() || await visible('#contactFunctionLabel')) fail(`${label}: Person startet mit Funktionspostfach`);
      if (!(await visible('#contactSalutation')) || !(await visible('#contactBirthday'))) fail(`${label}: Personenfelder fehlen`);
      if (shots) await page.screenshot({ path: path.join(shots, `bearbeiten-person-${label}.png`), fullPage: true });

      // Umschalten auf Funktionspostfach
      await page.check('[data-function-mailbox-toggle]');
      for (const id of ['#contactSalutation', '#contactTitle', '#contactFirstName', '#contactLastName', '#contactBirthday']) {
        if (await visible(id)) fail(`${label}: ${id} nicht ausgeblendet`);
      }
      if (!(await visible('#contactFunctionLabel'))) fail(`${label}: Bezeichnung nicht sichtbar`);
      if (await page.locator('h3', { hasText: 'Details' }).isVisible()) fail(`${label}: Bereich Details nicht ausgeblendet`);
      if (await page.locator('#contactSalutation').evaluate((el) => el.required) || await page.locator('#contactLastName').evaluate((el) => el.required)) fail(`${label}: Anrede/Nachname weiter Pflicht`);
      if (!(await page.locator('#contactFunctionLabel').evaluate((el) => el.required))) fail(`${label}: Bezeichnung nicht Pflicht`);
      const labelBox = await page.locator('#contactFunctionLabel').boundingBox();
      const emailBox = await page.locator('#contactEmail').boundingBox();
      if (width >= 960 && Math.abs(labelBox.width - emailBox.width) > 1) fail(`${label}: Bezeichnung nicht volle Breite`);
      if (await page.inputValue('#contactLastName') !== 'Muster') fail(`${label}: ausgeblendeter Wert verloren`);
      if (labelBox.x + labelBox.width > width) fail(`${label}: Bezeichnung ragt aus dem Bildschirm`);

      // Leere Bezeichnung: Absenden verhindert, Feld rot markiert, Fokus, Meldung am Feld
      await page.evaluate(() => { window.submitted = 0; document.querySelector('form.w-contact-edit-form').addEventListener('submit', (e) => { if (!e.defaultPrevented) { window.submitted++; e.preventDefault(); } }); });
      await page.fill('#contactFunctionLabel', '   ');
      await page.click('button[type="submit"].w-primary');
      if (await page.evaluate(() => window.submitted) !== 0) fail(`${label}: leere Bezeichnung abgeschickt`);
      if (await page.locator('#contactFunctionLabel').getAttribute('aria-invalid') !== 'true' || !(await visible('#contactFunctionLabelError'))) fail(`${label}: Fehlermarkierung fehlt`);
      if (await page.evaluate(() => document.activeElement && document.activeElement.id) !== 'contactFunctionLabel') fail(`${label}: Fokus nicht auf Bezeichnung`);
      await page.waitForTimeout(400); // UIkit-Transition der Randfarbe abwarten
      const border = await page.locator('#contactFunctionLabel').evaluate((el) => getComputedStyle(el).borderTopColor);
      if (!/rgb\((1[5-9]\d|2\d\d), \d{1,2}, \d{1,2}\)/.test(border)) fail(`${label}: kein roter Rand (${border})`);
      if (shots) await page.screenshot({ path: path.join(shots, `bearbeiten-fehler-${label}.png`), fullPage: true });
      await page.fill('#contactFunctionLabel', 'Rechnungen');
      if (await page.locator('#contactFunctionLabel').getAttribute('aria-invalid') !== null || await visible('#contactFunctionLabelError')) fail(`${label}: Fehlermarkierung nicht entfernt`);
      await page.click('button[type="submit"].w-primary');
      if (await page.evaluate(() => window.submitted) !== 1) fail(`${label}: gültiges Funktionspostfach nicht abgeschickt`);
      const posted = await page.evaluate(() => Object.fromEntries(new FormData(document.querySelector('form.w-contact-edit-form'))));
      if (posted.is_function_mailbox !== '1' || posted.function_label !== 'Rechnungen' || posted.last_name !== 'Muster') fail(`${label}: Formularwerte ${JSON.stringify(posted)}`);

      // Zurück zur Person
      await page.uncheck('[data-function-mailbox-toggle]');
      if (!(await visible('#contactSalutation')) || !(await visible('#contactBirthday')) || await visible('#contactFunctionLabel')) fail(`${label}: Zurückschalten`);
      if (!(await page.locator('#contactLastName').evaluate((el) => el.required))) fail(`${label}: Nachname wieder Pflicht`);

      // Gespeichertes Funktionspostfach und Serverfehler
      await page.goto(`${base}/?mailbox=1`);
      await page.waitForSelector('#contactFunctionLabel');
      if (!(await page.locator('[data-function-mailbox-toggle]').isChecked()) || await page.inputValue('#contactFunctionLabel') !== 'Rechnungen, Mahnung' || await visible('#contactSalutation')) fail(`${label}: gespeichertes Funktionspostfach`);
      if (shots) await page.screenshot({ path: path.join(shots, `bearbeiten-funktionspostfach-${label}.png`), fullPage: true });
      await page.goto(`${base}/?mailbox=1&labelerror=1`);
      await page.waitForSelector('#contactFunctionLabel');
      if (await page.locator('#contactFunctionLabel').getAttribute('aria-invalid') !== 'true' || !(await visible('#contactFunctionLabelError'))) fail(`${label}: Serverfehler nicht am Feld`);

      // Vor Migration 522: keine Checkbox, Maske wie bisher
      await page.goto(`${base}/?filled=1&pre522=1`);
      await page.waitForSelector('#contactSalutation');
      if (await page.locator('[data-function-mailbox-toggle]').count() !== 0 || await page.locator('script[src*="customer-contact-function-mailbox.js"]').count() !== 0) fail(`${label}: vor Migration sichtbar`);

      // Anlegen
      await page.goto(`${base}/create`);
      await page.waitForSelector('[data-function-mailbox-toggle]');
      if (!(await page.locator('.uk-alert-primary', { hasText: 'bei einem Funktionspostfach Bezeichnung und E-Mail' }).isVisible())) fail(`${label}: Hinweistext Anlegen`);
      const createToggle = await page.locator('[data-function-mailbox-toggle]').boundingBox();
      const createSalutation = await page.locator('#customerContactSalutation').boundingBox();
      if (createToggle.y >= createSalutation.y) fail(`${label}: Anlegen – Checkbox nicht vor Anrede`);
      await page.check('[data-function-mailbox-toggle]');
      for (const id of ['#customerContactSalutation', '#customerContactTitle', '#customerContactFirstName', '#customerContactLastName', '#customerContactBirthday']) {
        if (await visible(id)) fail(`${label}: Anlegen – ${id} nicht ausgeblendet`);
      }
      if (await page.locator('h3', { hasText: 'Details' }).isVisible() || !(await visible('#customerContactFunctionLabel'))) fail(`${label}: Anlegen – Umschaltung`);
      if (await page.locator('#customerContactSalutation').evaluate((el) => el.required) || !(await page.locator('#customerContactFunctionLabel').evaluate((el) => el.required))) fail(`${label}: Anlegen – Pflichtfelder`);
      if (shots) await page.screenshot({ path: path.join(shots, `anlegen-funktionspostfach-${label}.png`), fullPage: true });
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
      if (overflow > 1) fail(`${label}: horizontaler Überlauf ${overflow}px`);

      // Kontaktliste: Bezeichnung statt Name und Badge „Funktionspostfach“; Person unverändert
      await page.goto(`${base}/list`);
      await page.waitForSelector('#customerContactsTable');
      const rows = page.locator('#customerContactsBody tr');
      const mailboxRow = rows.filter({ hasText: 'rechnung@example.test' });
      if (await mailboxRow.locator('.w-contact-name').innerText() !== 'Rechnungen, Mahnung' || await mailboxRow.locator('.w-contact-name-row .w-contact-role', { hasText: 'Funktionspostfach' }).count() !== 1) fail(`${label}: Liste Funktionspostfach`);
      const personRow = rows.filter({ hasText: 'erika@example.test' });
      if (await personRow.locator('.w-contact-name').innerText() !== 'Muster, Erika' || await personRow.locator('.w-contact-role', { hasText: 'Funktionspostfach' }).count() !== 0) fail(`${label}: Liste Person`);
      if (shots) await page.screenshot({ path: path.join(shots, `liste-${label}.png`), fullPage: true });

      if (errors.length) fail(`${label}: JavaScript-Fehler ${errors.join('; ')}`);
      await page.close();
    }
    console.log('Funktionspostfach (Browser): Umschaltung, Pflichtfeld/Fehlermarkierung, gespeicherter Zustand, Serverfehler, Stand vor Migration, Anlegen, Desktop/Mobil geprüft.');
  } finally {
    await browser.close();
    server.kill();
  }
})().catch((e) => { console.error(e.message || e); process.exit(1); });
