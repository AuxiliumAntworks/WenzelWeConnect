// Nutzerauftrag 23.11.2026: Excel-Import Budget – Browserprüfung gegen eine isolierte lokale Webinstanz mit synthetischen Daten.
// Aufruf: WECONNECT_BASE=http://127.0.0.1:8096 WECONNECT_ACCESS=<ACCESS.txt> WECONNECT_FIXTURE=<befüllte Vorlage .xlsx>
//         WECONNECT_SQL=<Skript, das SQL über stdin gegen die Test-DB ausführt> WECONNECT_SHOTS=<Ordner> NODE_PATH=<node_modules>
//         node tests/budget_excel_import_browser_test.cjs
// Voraussetzung (Seed): Abteilung 1 „1000“ mit Plan 2026 (Alpha GmbH 1.000/Monat, Subfrächter Inland 500/Monat, Notiz Aufwendungen),
// Abteilung 2 „1001“ ohne Zuordnung, Benutzer 2 (local-rights-subject, ohne Rechte) Bearbeiter von Abteilung 1.
'use strict';
const assert = require('assert');
const fs = require('fs');
const path = require('path');
const {execFileSync} = require('child_process');
const {chromium} = require('playwright');
const base = process.env.WECONNECT_BASE || 'http://127.0.0.1:8096';
const password = fs.readFileSync(process.env.WECONNECT_ACCESS, 'utf8').match(/^Passwort: (.+)$/m)[1];
const fixture = process.env.WECONNECT_FIXTURE;
const shots = process.env.WECONNECT_SHOTS || '';
const sql = query => execFileSync('bash', [process.env.WECONNECT_SQL, '-N', '-B'], {input: query, encoding: 'utf8'}).trim();
const url = (id, year) => base + '/system/controlling/budget/department?id=' + id + '&year=' + year;

async function login(browser, user, viewport) {
    const context = await browser.newContext({viewport, deviceScaleFactor: 1});
    const page = await context.newPage();
    const form = await page.request.get(base + '/system/login/');
    const csrf = (await form.text()).match(/name="_csrf"[^>]*value="([^"]+)"/)[1];
    const response = await page.request.post(base + '/system/login/', {form: {_csrf: csrf, login: user, password}});
    assert.ok(!response.url().includes('/system/login'), 'Login failed for ' + user);
    page.on('pageerror', error => { throw error; });
    return {context, page};
}
async function noHorizontalOverflow(page, label) {
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    assert.ok(overflow <= 1, label + ': horizontal page overflow ' + overflow + 'px');
}
async function shot(page, name) { if (shots) await page.screenshot({path: shots + '/' + name + '.png', fullPage: true}); }
async function upload(page, file) {
    await page.setInputFiles('#budgetImportFile', file);
    const [response] = await Promise.all([page.waitForNavigation(), page.click('[data-budget-import] button[type=submit]')]);
    return response;
}

(async () => {
    const browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
    const tmp = fs.mkdtempSync(path.join(require('os').tmpdir(), 'budget-import-'));
    try {
        const desktop = {width: 1440, height: 900}, mobile = {width: 390, height: 844};
        let {context, page} = await login(browser, 'local-admin', desktop);
        await page.goto(url(1, 2026));
        assert.strictEqual(await page.locator('.wc-page-header__back').count(), 1, 'Back action in header');
        assert.strictEqual(await page.locator('#budget-import [data-wc-file-picker]').count(), 1, 'Import section uses the shared file picker');
        const sectionsBefore = await page.locator('main .wc-section__title').allTextContents();

        // 1) Ohne Datei: Pflichtfeld am sichtbaren Dateiwähler markieren und fokussieren.
        await page.click('[data-budget-import] button[type=submit]');
        assert.strictEqual(await page.locator('#budgetImportFile').getAttribute('aria-invalid'), 'true', 'Missing file marked');
        assert.strictEqual(await page.evaluate(() => document.activeElement?.id), 'budgetImportFile', 'Focus on file input');
        assert.strictEqual(await page.evaluate(() => (() => { const err = document.querySelector('#budgetImportFile-err'); const picker = document.querySelector('#budget-import .wc-file-picker'); const help = err?.parentElement?.querySelector('.wc-field__help'); const e = err.getBoundingClientRect(), p = picker.getBoundingClientRect(), h = help.getBoundingClientRect(); return e.top >= p.bottom && h.top >= e.bottom; })()), true, 'Error message below the visible picker, help text below without overlap');
        // Rahmenfarbe nach dem Übergang (transition) mit dem Fehler-Token vergleichen.
        await page.waitForFunction(() => {
            const probe = document.createElement('span'); probe.style.color = 'var(--wc-color-danger)'; document.body.append(probe);
            const danger = getComputedStyle(probe).color; probe.remove();
            return getComputedStyle(document.querySelector('#budget-import .wc-file-picker')).borderTopColor === danger;
        }, null, {timeout: 3000});
        await shot(page, 'budget-import-required-1440');
        assert.ok(page.url().includes('/department?id=1'), 'Stayed on the page');

        // 2) Ungültige Datei: serverseitige Meldung am Feld, Sprung zum Feld, gespeicherte Werte unverändert.
        const broken = path.join(tmp, 'kaputt.xlsx'); fs.writeFileSync(broken, 'kein Excel');
        let response = await upload(page, broken);
        assert.strictEqual(response.status(), 422, 'Invalid file → 422');
        assert.ok((await page.locator('#budgetImportFile-err').textContent()).includes('keine gültige Excel-Arbeitsmappe'), 'Server error at field');
        assert.strictEqual(await page.evaluate(() => document.activeElement?.id), 'budgetImportFile', 'Focus on file input after server error');
        assert.strictEqual(await page.inputValue('[name="lines[revenue_domestic:1][m][1]"]'), '1.000', 'Saved values unchanged');
        await page.setInputFiles('#budgetImportFile', fixture);
        assert.strictEqual(await page.locator('#budgetImportFile').getAttribute('aria-invalid'), null, 'Error cleared after choosing a file');
        assert.strictEqual(await page.locator('#budgetImportFile-err').count(), 0, 'Error text removed');

        // 3) Vorschau mit Abweichungen; nichts gespeichert.
        const revisionBefore = sql('SELECT revision FROM budget_plans WHERE id=1');
        response = await upload(page, fixture);
        assert.strictEqual(response.status(), 200, 'Preview → 200');
        const html = await page.content();
        assert.ok(html.includes('Vorschau Excel-Import – noch nicht gespeichert') && html.includes('Budget_1000_2026_test.xlsx'), 'Preview alert with filename');
        for (const hint of ['Bereichsnummer 801', 'Wirtschaftsjahr 2027', 'CMR Versicherung / Timocom']) assert.ok(html.includes(hint), 'Hint: ' + hint);
        const diffRows = await page.locator('[data-budget-import-diff] tbody tr').allTextContents();
        assert.strictEqual(diffRows.length, 7, 'Seven differing lines: ' + diffRows.length);
        assert.ok(diffRows[0].includes('Kunde 1') && diffRows[0].includes('12.000') && diffRows[0].includes('14.400'), 'Alpha: 12.000 → 14.400');
        assert.ok(diffRows[1].includes('Neukunde Beta KG'), 'New customer listed');
        assert.strictEqual(await page.locator('[data-budget-import-diff] .wc-text--changed').first().isVisible(), true, 'Changed values highlighted');
        assert.strictEqual(sql('SELECT revision FROM budget_plans WHERE id=1'), revisionBefore, 'Preview did not save');
        assert.strictEqual(await page.inputValue('[name="lines[revenue_domestic:1][m][1]"]'), '1.200', 'Imported value in form');
        assert.strictEqual(await page.inputValue('[name="lines[revenue_domestic:2][label]"]'), 'Neukunde Beta KG', 'Imported customer name');
        assert.strictEqual(await page.inputValue('[name="lines[cost_sub_domestic:0][m][12]"]'), '900', 'Costs inverted');
        assert.strictEqual(await page.inputValue('input[name=import_file]'), 'Budget_1000_2026_test.xlsx', 'Import file carried for the audit');
        const open = await page.evaluate(() => [...document.querySelectorAll('.wc-budget-accordion')].map(d => d.id + ':' + d.open));
        assert.deepStrictEqual(open, ['budget-revenue_domestic:true', 'budget-revenue_third:false', 'budget-revenue_eu:true', 'budget-costs:true', 'budget-result:false'], 'Areas with differences open: ' + open);
        assert.strictEqual(await page.locator('[data-budget-import-discard]').count(), 1, 'Discard action present');
        await noHorizontalOverflow(page, 'preview desktop');
        await shot(page, 'budget-import-preview-1440');

        // 4) Verwerfen: zurück zum gespeicherten Stand.
        await Promise.all([page.waitForNavigation(), page.click('[data-budget-import-discard]')]);
        assert.strictEqual(await page.inputValue('[name="lines[revenue_domestic:1][m][1]"]'), '1.000', 'Discard keeps saved values');
        assert.strictEqual(await page.locator('[data-budget-import-diff]').count(), 0, 'No preview after discard');

        // 5) Konflikt: zwischenzeitlich geändertes Budget wird nicht überschrieben.
        await upload(page, fixture);
        sql('UPDATE budget_plans SET revision=revision+1 WHERE id=1');
        response = await Promise.all([page.waitForNavigation(), page.click('button[name=action][value=save]')]).then(([r]) => r);
        assert.strictEqual(response.status(), 409, 'Conflict → 409');
        assert.strictEqual(sql("SELECT m01 FROM budget_plan_lines WHERE plan_id=1 AND position_code='revenue_domestic' AND slot=1"), '1000.00', 'Conflict did not overwrite');

        // 6) Übernehmen mit „Speichern“: alle Werte ersetzt, Notiz unverändert, Protokoll mit Dateiname.
        await page.goto(url(1, 2026));
        await upload(page, fixture);
        await Promise.all([page.waitForNavigation(), page.click('button[name=action][value=save]')]);
        assert.ok((await page.content()).includes('Budget gespeichert.'), 'Saved flash');
        assert.strictEqual(sql("SELECT CONCAT(customer_label,'|',m01,'|',m12) FROM budget_plan_lines WHERE plan_id=1 AND position_code='revenue_domestic' AND slot=1"), 'Alpha GmbH|1200.00|1200.00', 'Alpha replaced');
        assert.strictEqual(sql("SELECT customer_label FROM budget_plan_lines WHERE plan_id=1 AND position_code='revenue_domestic' AND slot=2"), 'Neukunde Beta KG', 'New customer saved');
        assert.strictEqual(sql("SELECT CONCAT(m01,'|',m12) FROM budget_plan_lines WHERE plan_id=1 AND position_code='cost_sub_eu' AND slot=0"), '80.00|80.00', 'Costs saved positive');
        assert.ok(sql("SELECT body FROM budget_plan_notes WHERE plan_id=1 AND area='costs'").includes('Bestehende Notiz bleibt'), 'Note unchanged');
        assert.ok(sql("SELECT new_data FROM audit_logs WHERE event_type='budget.plan.saved' ORDER BY id DESC LIMIT 1").includes('Budget_1000_2026_test.xlsx'), 'Audit names the import file');
        assert.ok(sql("SELECT COUNT(*) FROM audit_logs WHERE event_type='budget.import.preview'") >= 3, 'Preview audited');
        await context.close();

        // 7) Mobil: Vorschau ohne horizontales Scrollen.
        ({context, page} = await login(browser, 'local-admin', mobile));
        await page.goto(url(1, 2026));
        await page.setInputFiles('#budgetImportFile', fixture);
        await Promise.all([page.waitForNavigation(), page.click('[data-budget-import] button[type=submit]')]);
        assert.strictEqual(await page.locator('.wc-page-header__back').count(), 1, 'Back action in header (mobile)');
        await noHorizontalOverflow(page, 'preview mobile');
        await shot(page, 'budget-import-preview-390');
        await page.goto(url(1, 2026));
        await page.click('[data-budget-import] button[type=submit]');
        await noHorizontalOverflow(page, 'required mobile');
        await page.locator('#budget-import').screenshot({path: shots ? shots + '/budget-import-required-390.png' : path.join(tmp, 'x.png')});
        await context.close();

        // 8) Rechte: zugeordneter Bearbeiter ja, fremde Abteilung nein; abgeschlossenes Budget ohne Import.
        ({context, page} = await login(browser, 'local-rights-subject', desktop));
        await page.goto(url(1, 2026));
        assert.strictEqual(await page.locator('#budget-import').count(), 1, 'Assigned editor sees the import');
        response = await upload(page, fixture);
        assert.strictEqual(response.status(), 200, 'Assigned editor can preview');
        const csrf = await page.locator('[data-budget-import] input[name=_csrf]').inputValue();
        const denied = await page.request.post(base + '/system/controlling/budget/import', {multipart: {_csrf: csrf, department_id: '2', year: '2026', budget_file: {name: 'x.xlsx', mimeType: 'application/octet-stream', buffer: fs.readFileSync(fixture)}}});
        assert.strictEqual(denied.status(), 403, 'Other department denied: ' + denied.status());
        sql("INSERT INTO budget_plans (tenant_id,department_id,year,status,revision,created_by,created_at,updated_by,updated_at,closed_at,closed_by) VALUES (1,1,2027,'closed',2,1,NOW(),1,NOW(),NOW(),1)");
        await page.goto(url(1, 2027));
        assert.strictEqual(await page.locator('#budget-import').count(), 0, 'No import on a closed budget');
        const closed = await page.request.post(base + '/system/controlling/budget/import', {multipart: {_csrf: csrf, department_id: '1', year: '2027', budget_file: {name: 'x.xlsx', mimeType: 'application/octet-stream', buffer: fs.readFileSync(fixture)}}});
        assert.ok(closed.status() === 422 && (await closed.text()).includes('kein Import möglich'), 'Closed budget rejects import');
        assert.strictEqual(sql('SELECT COUNT(*) FROM budget_plan_lines l JOIN budget_plans p ON p.id=l.plan_id WHERE p.year=2027'), '0', 'Closed budget unchanged');
        await context.close();
        void sectionsBefore;
        console.log('budget_excel_import_browser_test: OK');
    } finally {
        fs.rmSync(tmp, {recursive: true, force: true});
        await browser.close();
    }
})().catch(error => { console.error(error); process.exit(1); });
