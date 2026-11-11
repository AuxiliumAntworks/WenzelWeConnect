'use strict';
// Zwischenblatt (Nutzerauftrag 10.11.2026): Bearbeitungsmaske im Angebot und Vorlagen-Reiter „Schriftgröße der Überschrift“.
// Desktop/Mobil, keine horizontale Überlaufbreite, Rücksprung im Kopf, Feldprüfung nach dem globalen Pflichtfeldmuster.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const shots = process.env.WECONNECT_SCREENSHOT_DIR || '';

(async () => {
 const browser = await chromium.launch({headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
 try {
  const page = await browser.newPage({viewport: {width: 1440, height: 1000}});
  const errors = [];
  page.on('pageerror', e => errors.push(e.message));
  const posts = [];
  await page.route('**/*', route => {
   const request = route.request(), url = new URL(request.url());
   if (request.method() === 'POST') {
    // FormData wird als multipart/form-data gesendet.
    const body = request.postData() || '', fields = new Map();
    for (const match of body.matchAll(/name="([^"]+)"\r\n\r\n([\s\S]*?)\r\n--/g)) fields.set(match[1], match[2]);
    posts.push(fields);
    return route.fulfill({json: {ok: true, message: 'Vorlageneinstellung gespeichert.', form: {context: 'ctx-new', signature: 'sig-new'}}});
   }
   if (url.pathname === '/fixture') return route.fulfill({contentType: 'text/html', body: execFileSync('php', [path.join(__dirname, 'support/interleaf_page.php'), ...url.searchParams.getAll('arg')])});
   if (url.hostname !== 'layout.test') return route.abort();
   const asset = path.join(__dirname, '../public', url.pathname);
   return fs.existsSync(asset) && fs.statSync(asset).isFile() ? route.fulfill({path: asset}) : route.abort();
  });

  // 1. Bearbeitungsmaske im Angebot.
  await page.goto('http://layout.test/fixture?arg=block');
  const form = page.locator('[data-block-edit-form]');
  assert.equal(await form.locator('[name=title]').count(), 1, 'Überschrift genau einmal im Formular');
  assert.equal(await form.locator('[name=content]').count(), 1, 'Text genau einmal im Formular');
  assert.equal(await form.locator('[name=page_break_mode]').inputValue(), 'before_after', 'Eigene Seite fest hinterlegt');
  assert.equal(await form.locator('[name=text_align]').inputValue(), 'center', 'Zentrierung fest hinterlegt');
  assert.equal(await page.locator('#blockPageBreak').textContent(), 'Eigene Seite (Zwischenblatt)');
  assert.equal(await page.getByLabel('Überschrift', {exact: true}).inputValue(), 'Logistik-Leistungen im Überblick mit einer sehr langen Überschrift für den Umbruch');
  assert.equal(await page.locator('[data-block-details=advanced-settings]').count(), 0, 'Keine doppelten Einstellungen im Akkordeon');
  assert.equal(await page.locator('.wc-section .wc-section').count(), 0, 'Sections nicht verschachtelt');
  assert.equal(await page.getByRole('link', {name: 'Zurück zur Übersicht', exact: true}).getAttribute('href'), '/system/offers/show?id=486');
  for (const width of [1440, 1024, 768, 390, 320]) {
   await page.setViewportSize({width, height: 1000});
   assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, `${width}: kein horizontaler Überlauf`);
   const title = await page.locator('#blockTitle').boundingBox(), text = await page.locator('#blockContent').boundingBox();
   const help = await page.locator('#blockTitle + .wc-field__help').boundingBox();
   assert.ok(help.y - (title.y + title.height) < 14, `${width}: Hinweis direkt unter der Überschrift`);
   assert.ok(title.width > 200 && Math.abs(title.x - text.x) < 2 && text.y > title.y, `${width}: Überschrift über dem Text, gleiche Flucht`);
   if (shots && (width === 1440 || width === 390)) await page.screenshot({path: path.join(shots, `zwischenblatt-bearbeitung-${width}.png`), fullPage: true});
  }
  await page.goto('http://layout.test/fixture?arg=block-empty');
  assert.equal(await page.locator('#blockTitle').getAttribute('placeholder'), 'Zwischenblatt Logistik', 'Ohne Überschrift wird der Bausteinname angezeigt');

  // 2. Vorlagen-Reiter in der Bausteinverwaltung.
  await page.setViewportSize({width: 1440, height: 1000});
  await page.goto('http://layout.test/fixture?arg=template&arg=11');
  const panel = page.locator('#block-pdf-panel-11');
  const size = panel.locator('[name=interleaf_title_size]');
  assert.equal(await size.inputValue(), '28', 'Startwert 28 pt');
  assert.equal(await page.locator('#block-pdf-panel-12 [name=interleaf_title_size]').inputValue(), '32,5', 'Gespeicherter Wert der zweiten Vorlage');
  assert.equal(await panel.locator('[name=cover_intro_mode]').getAttribute('type'), 'hidden', 'Keine Deckblatt-Auswahl im Zwischenblatt');
  assert.equal(await panel.locator('select').count(), 0);
  const error = panel.locator('[data-pdf-interleaf-error]');
  for (const invalid of ['80', '', '28,55', 'abc']) {
   await size.fill(invalid);
   await panel.getByRole('button', {name: 'Vorlageneinstellung speichern'}).click();
   assert.equal(await size.getAttribute('aria-invalid'), 'true', `Ungültig markiert: "${invalid}"`);
   assert.equal(await error.isVisible(), true);
   assert.match(await error.textContent(), /zwischen 12 und 72 pt/);
   assert.equal(await page.evaluate(() => document.activeElement?.name), 'interleaf_title_size', 'Fokus auf dem Feld');
   assert.equal(await panel.locator('[data-pdf-template-status]').isVisible(), false, 'Kein Speicherstatus bei Feldfehler');
  }
  assert.equal(posts.length, 0, 'Ungültige Werte werden nicht gesendet');
  const [fieldBox, hintBox, errorBox] = await Promise.all([size.boundingBox(), panel.locator('.wc-field__help').boundingBox(), error.boundingBox()]);
  assert.ok(hintBox.y - (fieldBox.y + fieldBox.height) < 14, 'Hinweis direkt unter dem Feld');
  assert.ok(errorBox.y >= hintBox.y + hintBox.height - 1, 'Fehlermeldung überlagert den Hinweis nicht');
  const border = await size.evaluate(el => getComputedStyle(el).borderColor);
  assert.notEqual(border, 'rgb(0, 0, 0)');
  if (shots) await page.screenshot({path: path.join(shots, 'zwischenblatt-vorlage-fehler-1440.png'), fullPage: true});
  await size.fill('30,5');
  assert.equal(await size.getAttribute('aria-invalid'), null, 'Markierung nach gültiger Korrektur entfernt');
  assert.equal(await error.isVisible(), false);
  await panel.getByRole('button', {name: 'Vorlageneinstellung speichern'}).click();
  await panel.locator('[data-pdf-template-status].uk-alert-success').waitFor();
  assert.equal(posts.length, 1);
  assert.equal(posts[0].get('interleaf_title_size'), '30,5');
  assert.equal(posts[0].get('cover_intro_mode'), 'separate', 'Bestehender Vorlagenmodus bleibt unverändert');
  assert.equal(posts[0].get('context'), 'ctx-11');
  assert.equal(await panel.locator('[name=context]').inputValue(), 'ctx-new', 'Neuer Formularbezug übernommen');
  for (const width of [1440, 390, 320]) {
   await page.setViewportSize({width, height: 1000});
   assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, `${width}: Vorlagen-Reiter ohne Überlauf`);
   if (shots && width !== 320) await page.screenshot({path: path.join(shots, `zwischenblatt-vorlage-${width}.png`), fullPage: true});
  }
  assert.deepEqual(errors, []);
  console.log('offer interleaf browser test passed');
 } finally {
  await browser.close();
 }
})().catch(error => { console.error(error); process.exit(1); });
