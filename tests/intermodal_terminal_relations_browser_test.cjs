// Nutzerauftrag 25.11.2026: Relationen auf /system/settings/intermodal-terminals – Browserprüfung gegen eine
// isolierte lokale Webinstanz mit synthetischen Daten (Migration 540, Umschlagplätze wie Produktion, Zduńska Wola inaktiv).
// Aufruf: WECONNECT_BASE=http://127.0.0.1:8097 WECONNECT_ACCESS=<Datei mit Passwort> WECONNECT_SHOTS=<Ordner>
//         NODE_PATH=<node_modules> node tests/intermodal_terminal_relations_browser_test.cjs
'use strict';
const assert = require('assert');
const fs = require('fs');
const {chromium} = require('playwright');
const base = process.env.WECONNECT_BASE || 'http://127.0.0.1:8097';
const password = fs.readFileSync(process.env.WECONNECT_ACCESS, 'utf8').trim();
const shots = process.env.WECONNECT_SHOTS || '';
const url = base + '/system/settings/intermodal-terminals';
const BATAJNICA = '27', DUISBURG = '3', WELS = '10', ZDUNSKA = '12';

async function login(browser, viewport) {
    const context = await browser.newContext({viewport, deviceScaleFactor: 1});
    const page = await context.newPage();
    const form = await page.request.get(base + '/system/login/');
    const csrf = (await form.text()).match(/name="_csrf"[^>]*value="([^"]+)"/)[1];
    const response = await page.request.post(base + '/system/login/', {form: {_csrf: csrf, login: 'local-admin', password}});
    assert.ok(!response.url().includes('/system/login'), 'Login fehlgeschlagen');
    page.on('pageerror', error => { throw error; });
    page.on('dialog', dialog => dialog.accept());
    return {context, page};
}
async function noHorizontalOverflow(page, label) {
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    assert.ok(overflow <= 1, label + ': horizontaler Seitenüberlauf ' + overflow + 'px');
}
async function shot(page, name) { if (shots) await page.screenshot({path: shots + '/' + name + '.png', fullPage: true}); }
const form = page => page.locator('[data-relation-form]');
// Editoren im Relationsformular: 0 = Abfahrten (Editor.js seit 25.11.2026), 1 = Hinweis.
const editorHolder = (page, index) => form(page).locator('.w-editorjs-holder').nth(index);
const departuresEditor = page => editorHolder(page, 0);
const notesEditor = page => editorHolder(page, 1);
async function editorReady(page) {
    await page.waitForFunction(() => document.querySelector('#relation-notes')?._wenzelEditorJS && document.querySelector('#relation-departures')?._wenzelEditorJS);
    await notesEditor(page).locator('.ce-paragraph').first().waitFor();
    await departuresEditor(page).locator('.ce-paragraph').first().waitFor();
}
async function typeEditor(editor, page, lines) {
    await editor.locator('.ce-paragraph').first().click();
    await page.keyboard.press(process.platform === 'darwin' ? 'Meta+A' : 'Control+A');
    await page.keyboard.press('Backspace');
    for (let i = 0; i < lines.length; i++) {
        if (i) await page.keyboard.press('Shift+Enter');
        await page.keyboard.type(lines[i]);
    }
}
async function relationRows(page) {
    return page.locator('#relations + .uk-grid tbody tr').evaluateAll(rows => rows.map(row => row.innerText.replace(/\s+/g, ' ').trim()));
}

(async () => {
    const browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
    try {
        const desktop = {width: 1440, height: 900}, mobile = {width: 390, height: 844};
        let {context, page} = await login(browser, desktop);
        await page.goto(url);
        // Seitenkopf: Rücksprung genau einmal, Umschlagplätze unverändert vorhanden.
        assert.strictEqual(await page.locator('.wc-page-header__back[href="/system/settings/intermodal"]').count(), 1, 'Rücksprung zur Intermodal-Übersicht genau einmal im Kopf');
        // Nutzerentscheidung 25.11.2026: nur der eigene Rücksprung, kein automatisches „Zurück zu den Einstellungen“.
        assert.strictEqual(await page.locator('.wc-page-header__back').count(), 1, 'Genau ein Rücksprung im Seitenkopf');
        assert.strictEqual(await page.locator('[data-settings-back]').count(), 0, 'Kein automatischer Einstellungs-Rücksprung');
        // „Bearbeiten“ bleibt einzeilig (uk-text-nowrap an der Aktionszelle).
        const editHeights = await page.locator('.w-table-card a.uk-button-small').evaluateAll(a => a.map(x => { const r = document.createRange(); r.selectNodeContents(x); return new Set([...r.getClientRects()].filter(q => q.width > 0).map(q => Math.round(q.top))).size === 1; }));
        assert.ok(editHeights.length >= 8 && editHeights.every(Boolean), 'Bearbeiten-Buttons einzeilig');
        
        assert.ok(await page.getByRole('heading', {name: 'Intermodal-Umschlagplätze', level: 2}).isVisible());
        assert.ok(await page.getByRole('heading', {name: 'Relationen', level: 2}).isVisible());
        assert.deepStrictEqual(await relationRows(page), ['Noch keine Relationen angelegt.']);
        await editorReady(page);
        assert.ok(await notesEditor(page).locator('[data-editor-variable-button]').isVisible(), 'Variablenauswahl im Hinweis-Editor');
        assert.ok(await departuresEditor(page).locator('[data-editor-variable-button]').isVisible(), 'Abfahrten als Editor mit Variablenauswahl');
        // Inaktiver Umschlagplatz ist für neue Relationen nicht wählbar.
        const fromOptions = await page.locator('#relation-from_terminal_id option').evaluateAll(o => o.map(x => x.value));
        assert.ok(fromOptions.includes(BATAJNICA) && fromOptions.includes(DUISBURG) && !fromOptions.includes(ZDUNSKA), 'Nur aktive Umschlagplätze');
        await shot(page, 'desktop-leer');

        // Pflichtfelder: rot markiert, Fokus auf erstem Feld, kein Absenden.
        await form(page).getByRole('button', {name: 'Speichern'}).click();
        await page.waitForSelector('#relation-from_terminal_id[aria-invalid="true"]');
        assert.ok(page.url().startsWith(url) && !page.url().includes('relation_saved'), 'Bleibt auf der Seite');
        assert.strictEqual(await page.evaluate(() => document.activeElement.id), 'relation-from_terminal_id');
        assert.strictEqual(await page.locator('#relation-to_terminal_id').getAttribute('aria-invalid'), 'true');
        await page.waitForTimeout(400); // UIkit-Übergang der Rahmenfarbe (0,2 s) abwarten
        const borderColor = await page.locator('#relation-from_terminal_id').evaluate(el => getComputedStyle(el).borderTopColor);
        const danger = await page.evaluate(() => { const p = document.createElement('div'); p.style.color = 'var(--wc-color-danger)'; document.body.appendChild(p); const c = getComputedStyle(p).color; p.remove(); return c; });
        assert.strictEqual(borderColor, danger, 'Rote Fehlerfarbe am Feld');
        await shot(page, 'desktop-pflichtfelder');
        // Korrektur entfernt die Markierung; Start = Ziel abgelehnt.
        await page.selectOption('#relation-from_terminal_id', BATAJNICA);
        assert.strictEqual(await page.locator('#relation-from_terminal_id').getAttribute('aria-invalid'), null, 'Markierung nach Korrektur entfernt');
        await page.selectOption('#relation-to_terminal_id', BATAJNICA);
        await form(page).getByRole('button', {name: 'Speichern'}).click();
        await page.waitForSelector('#relation-to_terminal_id[aria-invalid="true"]');
        assert.ok((await page.locator('#relation-to_terminal_id-error').innerText()).includes('verschiedene'));

        // Anlegen Batajnica ↔ Duisburg mit Hinweis und Variable.
        await page.selectOption('#relation-to_terminal_id', DUISBURG);
        await form(page).locator('input[name="vice_versa"]').check();
        await typeEditor(departuresEditor(page), page, ['Woche A: 1 x wöchentlich', 'Woche B: 2 x wöchentlich']);
        await page.fill('#relation-transit_time', '48 h');
        await notesEditor(page).locator('.ce-paragraph').first().click();
        await page.keyboard.type('Abfahrt Mo/Mi/Fr ');
        await notesEditor(page).locator('[data-editor-variable-button]').click();
        await page.getByRole('searchbox', {name: 'Variable suchen'}).fill('customer.name'); const variable = page.locator('.w-editor-variable-dialog .w-editor-variable-choice').first();
        await variable.click();
        await Promise.all([page.waitForURL(/relation_saved=\d+/), form(page).getByRole('button', {name: 'Speichern'}).click()]);
        let rows = await relationRows(page);
        assert.strictEqual(rows.length, 1);
        assert.ok(rows[0].includes('Terminal Batajnica (Serbien) ↔ Terminal Duisburg (Deutschland)') && rows[0].includes('vice versa') && rows[0].includes('Woche A: 1 x wöchentlich Woche B: 2 x wöchentlich') && rows[0].includes('48 h') && rows[0].includes('aktiv'), rows[0]);
        assert.ok(rows[0].includes('Abfahrt Mo/Mi/Fr {'), 'Hinweis mit Variablenplatzhalter: ' + rows[0]);
        assert.ok(await page.locator('#relations + .uk-grid tr.wc-record-highlight').isVisible(), 'Gespeicherte Zeile hervorgehoben');
        assert.ok(await page.getByText('Relation wurde gespeichert.').isVisible());
        await shot(page, 'desktop-gespeichert');

        // Gegenrichtung: Serverprüfung, Eingaben bleiben, Fokus auf Ziel.
        await page.goto(url + '#relations');
        await editorReady(page);
        await page.selectOption('#relation-from_terminal_id', DUISBURG);
        await page.selectOption('#relation-to_terminal_id', BATAJNICA);
        await typeEditor(departuresEditor(page), page, ['täglich']);
        const response = await Promise.all([page.waitForNavigation(), form(page).getByRole('button', {name: 'Speichern'}).click()]).then(r => r[0]);
        assert.strictEqual(response.status(), 422);
        await page.waitForSelector('#relation-to_terminal_id[aria-invalid="true"]');
        assert.ok((await page.locator('#relation-to_terminal_id-error').innerText()).includes('Gegenrichtung'));
        await editorReady(page);
        assert.strictEqual((await departuresEditor(page).locator('.ce-paragraph').first().innerText()).trim(), 'täglich', 'Eingaben bleiben erhalten');
        assert.strictEqual(await page.inputValue('#relation-from_terminal_id'), DUISBURG);
        assert.strictEqual(await page.evaluate(() => document.activeElement.id), 'relation-to_terminal_id');
        await shot(page, 'desktop-gegenrichtung');
        // Korrektur auf Wels → Duisburg ohne vice versa: Speichern trotz vorheriger Servermeldung möglich.
        await page.selectOption('#relation-from_terminal_id', WELS);
        await page.selectOption('#relation-to_terminal_id', DUISBURG);
        await Promise.all([page.waitForURL(/relation_saved=\d+/), form(page).getByRole('button', {name: 'Speichern'}).click()]);
        rows = await relationRows(page);
        assert.ok(rows.some(r => r.includes('Terminal Wels (Österreich) → Terminal Duisburg (Deutschland)')), rows.join(' | '));

        // Bearbeiten: Werte vorbelegt, Änderung gespeichert.
        await page.locator('#relations + .uk-grid tbody tr', {hasText: 'Batajnica'}).getByRole('link', {name: 'Bearbeiten'}).click();
        await editorReady(page);
        assert.ok(await page.getByRole('heading', {name: 'Relation bearbeiten'}).isVisible());
        assert.strictEqual(await page.inputValue('#relation-transit_time'), '48 h');
        assert.ok(await form(page).locator('input[name="vice_versa"]').isChecked());
        assert.ok((await notesEditor(page).locator('.ce-paragraph').first().innerText()).includes('Abfahrt Mo/Mi/Fr'));
        assert.strictEqual((await departuresEditor(page).locator('.ce-paragraph').first().innerText()).replace(/\s+/g, ' ').trim(), 'Woche A: 1 x wöchentlich Woche B: 2 x wöchentlich', 'Abfahrten mehrzeilig vorbelegt');
        assert.strictEqual(await departuresEditor(page).locator('.ce-paragraph br').count(), 1, 'Zeilenumbruch in Abfahrten erhalten');
        await shot(page, 'desktop-bearbeiten');
        await page.fill('#relation-transit_time', '2 Tage');
        await Promise.all([page.waitForURL(/relation_saved=\d+/), form(page).getByRole('button', {name: 'Speichern'}).click()]);
        rows = await relationRows(page);
        assert.ok(rows.some(r => r.includes('Batajnica') && r.includes('2 Tage') && r.includes('Abfahrt Mo/Mi/Fr')), 'Bearbeitung gespeichert, Hinweis erhalten');

        // Verwendeter Umschlagplatz kann nicht gelöscht werden.
        await page.goto(url + '?edit=' + BATAJNICA);
        await Promise.all([page.waitForURL(/error=in_use/), page.locator('form:not([data-relation-form])').getByRole('button', {name: 'Löschen'}).click()]);
        assert.ok(await page.getByText('Umschlagplatz wird in Relationen verwendet und kann nicht gelöscht werden.').isVisible());
        assert.ok((await page.locator('.w-table-card').first().innerText()).includes('Terminal Batajnica (Serbien)'), 'Umschlagplatz bleibt');

        // Mobil: kein Überlauf, Tabelle als Karten, Fehlerdarstellung.
        await context.close();
        ({context, page} = await login(browser, mobile));
        await page.goto(url + '#relations');
        await editorReady(page);
        await noHorizontalOverflow(page, 'Mobil');
        assert.strictEqual(await page.locator('.wc-page-header__back').count(), 1, 'Mobil: genau ein Rücksprung');
        await shot(page, 'mobil-liste');
        await form(page).getByRole('button', {name: 'Speichern'}).click();
        await page.waitForSelector('#relation-from_terminal_id[aria-invalid="true"]');
        await noHorizontalOverflow(page, 'Mobil Fehler');
        await shot(page, 'mobil-fehler');

        // Relation löschen.
        await page.goto(url + '?edit_relation=' + (await page.locator('#relations + .uk-grid tbody tr', {hasText: 'Wels'}).getAttribute('id')).replace('relation-', '') + '#relations');
        await editorReady(page);
        await Promise.all([page.waitForURL(/relation_deleted=1/), form(page).getByRole('button', {name: 'Löschen'}).click()]);
        rows = await relationRows(page);
        assert.ok(!rows.some(r => r.includes('Wels')) && rows.some(r => r.includes('Batajnica')), 'Nur die gewählte Relation gelöscht');
        await context.close();
        console.log('intermodal terminal relations browser test passed');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exit(1); });
