// Nutzerauftrag 17.11.2026: Budgetplanung – Browserprüfung gegen eine isolierte lokale Webinstanz mit synthetischen Daten.
// Aufruf: WECONNECT_BASE=http://127.0.0.1:8091 WECONNECT_ACCESS=/private/tmp/weconnect-web-501/ACCESS.txt \
//         WECONNECT_SHOTS=<Ordner> NODE_PATH=<node_modules> node tests/budget_planning_browser_test.cjs
// Voraussetzung: Migration 506, Benutzer budget-editor (zugeordnet, ohne Rechte) und budget-viewer (budget.view).
'use strict';
const assert = require('assert');
const fs = require('fs');
const {chromium} = require('playwright');
const base = process.env.WECONNECT_BASE || 'http://127.0.0.1:8091';
const password = fs.readFileSync(process.env.WECONNECT_ACCESS, 'utf8').match(/^Passwort: (.+)$/m)[1];
const shots = process.env.WECONNECT_SHOTS || '';
const longName = 'Strassenverkehre Ungarn/Rumänien/Bulgarien inklusive Sonderverkehre und Zollabwicklung Südosteuropa';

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

(async () => {
    const browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
    try {
        const desktop = {width: 1440, height: 900}, mobile = {width: 390, height: 844};
        // Sysadmin: Einstellungen
        let {context, page} = await login(browser, 'local-admin', desktop);
        await page.goto(base + '/system/settings/offers');
        assert.ok(await page.locator('main a[href="/system/settings/budget"]').count() >= 1, 'Settings overview lists Budgetplanung');
        const menuLinks = await page.locator('a[href="/system/settings/budget"]').count();
        assert.ok(menuLinks >= 2, 'Settings menu and overview both list Budgetplanung');
        await page.goto(base + '/system/settings/budget');
        assert.ok(await page.locator('.wc-page-header__back').count() === 1, 'Back action in header');
        await page.fill('#budgetNewYear', '2027'); await page.fill('#budgetNewDeadline', '2027-01-15');
        await Promise.all([page.waitForNavigation(), page.click('#budget-years button[type=submit]:has-text("Planjahr anlegen")')]);
        await page.fill('#budgetNewYear', '2026');
        await Promise.all([page.waitForNavigation(), page.click('#budget-years button[type=submit]:has-text("Planjahr anlegen")')]);
        assert.ok(await page.locator('#budget-year-2027').count() === 1 && await page.locator('#budget-year-2026').count() === 1, 'Years created');
        await page.goto(base + '/system/settings/budget?new=1#budget-department-editor');
        await page.click('[data-budget-department-form] button[type=submit]');
        assert.strictEqual(await page.locator('#budgetDeptNumber').getAttribute('aria-invalid'), 'true', 'Required field marked');
        assert.strictEqual(await page.evaluate(() => document.activeElement?.id), 'budgetDeptNumber', 'Focus on first missing field');
        await page.fill('#budgetDeptNumber', '801'); await page.fill('#budgetDeptName', longName);
        await page.fill('#budgetDeptManager_name', 'Ambrus Katalin'); await page.fill('#budgetDeptCost_center', '2004');
        assert.strictEqual(await page.locator('#budgetDeptNumber').getAttribute('aria-invalid'), null, 'Error cleared after input');
        const picker = page.locator('[data-budget-user-choices] .wc-company-picker input').first();
        await picker.click(); await picker.fill('Erika');
        await page.locator('.wc-company-picker__results [role=option]').first().click();
        await page.click('[data-budget-user-add]');
        assert.strictEqual(await page.locator('[data-budget-user-choices] > *').count(), 2, 'Second editor slot');
        await page.locator('[data-budget-user-remove]:visible').last().click();
        await shot(page, 'budget-settings-editor-1440');
        await Promise.all([page.waitForNavigation(), page.click('[data-budget-department-form] button[type=submit]')]);
        assert.ok(page.url().includes('#budget-department-'), 'Department saved: '+page.url());
        await page.goto(base + '/system/settings/budget?new=1#budget-department-editor');
        await page.fill('#budgetDeptNumber', '802'); await page.fill('#budgetDeptName', 'Seefracht'); await page.fill('#budgetDeptCost_center', '2005');
        await Promise.all([page.waitForNavigation(), page.click('[data-budget-department-form] button[type=submit]')]);
        assert.ok(page.url().includes('#budget-department-'), 'Department saved: '+page.url());
        const settingsHtml = await page.content();
        assert.ok(settingsHtml.includes('Erika Bearbeiterin-Langname') && settingsHtml.includes('Keine Bearbeiter'), 'Assignment listed');
        await shot(page, 'budget-settings-1440');
        await noHorizontalOverflow(page, 'settings desktop');

        // Übersicht und Erfassung
        await page.goto(base + '/system/controlling/budget?year=2027');
        // Eigener Hauptpunkt „Controlling“ mit „Budget“ und „Umsätze“; kein Budget-Reiter im Umsatzbereich.
        assert.strictEqual(await page.locator('.wc-nav-panel--controlling a.w-submenu-link[href="/system/controlling/budget"]').count(), 1, 'Controlling menu has Budget');
        assert.strictEqual(await page.locator('.wc-nav-panel--controlling a.w-submenu-link[href="/system/revenue"]').count(), 1, 'Controlling menu has Umsätze');
        assert.strictEqual(await page.locator('.uk-navbar-nav > li.uk-active > a:has-text("Controlling")').count(), 1, 'Controlling active on budget page');
        assert.strictEqual(await page.locator('.wc-revenue-nav').count(), 0, 'No revenue tabs on the budget page');
        await page.goto(base + '/system/revenue');
        assert.strictEqual(await page.locator('.wc-revenue-nav a[href*="budget"]').count(), 0, 'No budget tab in the revenue area');
        await page.goto(base + '/system/revenue/budget?year=2027');
        assert.ok(page.url().endsWith('/system/controlling/budget?year=2027'), 'Old address redirects: ' + page.url());
        await page.goto(base + '/system/controlling/budget?year=2027');
        assert.strictEqual(await page.locator('.wc-budget-list tbody tr').count(), 2, 'Two departments');
        const dept801 = await page.locator('.wc-budget-list tbody tr').first().getAttribute('id');
        const id801 = dept801.replace('budget-department-', '');
        await page.goto(base + '/system/controlling/budget/department?id=' + id801 + '&year=2027');
        assert.ok(await page.locator('.wc-page-header__back').count() === 1, 'Back action on department page');
        assert.strictEqual(await page.locator('details.wc-budget-accordion[open]').count(), 0, 'All areas collapsed on load');
        const openAll = () => page.$$eval('details.wc-budget-accordion', ds => ds.forEach(d => { d.open = true; }));
        await openAll();
        await page.fill('[name="lines[revenue_domestic:1][label]"]', 'Testkunde mit einem außergewöhnlich langen Firmennamen GmbH & Co. KG');
        for (let m = 1; m <= 12; m++) await page.fill(`[name="lines[revenue_domestic:1][m][${m}]"]`, '10.000');
        await page.fill('[name="lines[revenue_eu:0][m][1]"]', '2.500,50');
        await page.fill('[name="lines[cost_sub_domestic:0][m][1]"]', '6000');
        // Keine Notizspalte mehr; je eine Editor.js-Notiz für Inland, Drittland, EU und Aufwendungen.
        assert.strictEqual(await page.locator('.wc-budget-grid thead th:has-text("Notiz")').count(), 0, 'No per-row note column');
        assert.strictEqual(await page.locator('textarea[data-budget-note]').count(), 4, 'Four area notes');
        assert.strictEqual(await page.locator('[data-budget-line^="cost_cmr"]').count() + (await page.content()).includes('Timocom'), 0, 'CMR/Timocom removed');
        await page.waitForSelector('[data-budget-note="revenue_domestic"] + .w-editorjs-holder .ce-paragraph');
        assert.strictEqual(await page.locator('.w-editor-variable-button').count(), 0, 'No variable picker in budget notes');
        await page.click('[data-budget-note="revenue_domestic"] + .w-editorjs-holder .ce-paragraph');
        await page.keyboard.type('Großkunde wächst 2027');
        await page.click('[data-budget-note="costs"] + .w-editorjs-holder .ce-paragraph');
        await page.keyboard.type('Subfrächter teurer');
        const sum = await page.locator('[data-budget-region="revenue_domestic"] [data-month="year"]').textContent();
        assert.strictEqual(sum.trim(), '120.000', 'Live region sum');
        const db1 = await page.locator('[data-budget-result] [data-budget-total="db1"] [data-month="1"]').textContent();
        assert.strictEqual(db1.trim(), '6.500,50', 'Live DB 1');
        assert.strictEqual((await page.locator('[data-budget-result] [data-budget-total="cost_total"] [data-month="1"]').textContent()).trim(), '-6.000', 'Live costs negative in result');
        const margin = await page.locator('[data-budget-result] [data-budget-total="margin"] [data-month="1"]').textContent();
        assert.strictEqual(margin.trim(), '52,0 %', 'Live margin');
        await page.fill('[name="lines[cost_sub_eu:0][m][3]"]', 'abc');
        await page.click('button[value=save]');
        assert.strictEqual(await page.locator('[name="lines[cost_sub_eu:0][m][3]"]').getAttribute('aria-invalid'), 'true', 'Invalid amount marked');
        assert.strictEqual(await page.evaluate(() => document.activeElement?.name), 'lines[cost_sub_eu:0][m][3]', 'Focus on invalid amount');
        await page.fill('[name="lines[cost_sub_eu:0][m][3]"]', '15');
        await Promise.all([page.waitForNavigation(), page.click('button[value=save]')]);
        assert.strictEqual(await page.inputValue('[name="lines[revenue_eu:0][m][1]"]'), '2.500,50', 'Value reloaded');
        assert.ok((await page.content()).includes('Budget gespeichert'), 'Saved (Editor.js keeps the clicked button)');
        assert.strictEqual(await page.locator('details.wc-budget-accordion[open]').count(), 0, 'All areas collapsed after reload');
        await openAll();
        await page.waitForSelector('[data-budget-note="revenue_domestic"] + .w-editorjs-holder .ce-paragraph');
        assert.strictEqual((await page.locator('[data-budget-note="revenue_domestic"] + .w-editorjs-holder .ce-paragraph').innerText()).trim(), 'Großkunde wächst 2027', 'Area note reloaded');
        assert.strictEqual((await page.locator('[data-budget-note="costs"] + .w-editorjs-holder .ce-paragraph').innerText()).trim(), 'Subfrächter teurer', 'Cost note reloaded');
        // Nutzerentscheidung 25.11.2026: Aufwendungen in Ergebnistabellen negativ und rot.
        const costCell = page.locator('[data-budget-result] [data-budget-total="cost_total"] [data-month="1"]');
        assert.strictEqual((await costCell.textContent()).trim(), '-6.000', 'Costs shown negative in result');
        assert.strictEqual(await costCell.evaluate(td => getComputedStyle(td).color), await page.evaluate(() => { const p = document.createElement('span'); p.style.color = 'var(--wc-color-danger)'; document.body.append(p); const c = getComputedStyle(p).color; p.remove(); return c; }), 'Costs shown red');
        assert.strictEqual((await page.locator('[data-budget-result] [data-budget-total="cost:cost_sub_domestic"] [data-month="year"]').textContent()).trim(), '-6.000', 'Cost row year negative');
        assert.strictEqual((await page.locator('[data-budget-line="cost_sub_domestic:0"] [data-budget-line-total]').textContent()).trim(), '6.000', 'Entry stays positive');
        assert.strictEqual((await page.locator('[data-budget-result] [data-budget-total="db1"] [data-month="1"]').textContent()).trim(), '6.500,50', 'DB 1 after reload');
        assert.strictEqual(await page.locator('th:has-text("Vorjahr"), td[data-label="Plan Vorjahr"]').count(), 0, 'No previous-year column');
        const rowHeight = await page.locator('[data-budget-line="revenue_domestic:2"]').evaluate(r => r.getBoundingClientRect().height);
        assert.ok(rowHeight <= 42, 'Compact rows (36 px fields): ' + rowHeight);
        const lastPad = await page.locator('[data-budget-line="revenue_domestic:2"] td:last-child').evaluate(td => parseFloat(getComputedStyle(td).paddingRight));
        assert.ok(lastPad >= 12, 'Right padding after Gesamt: ' + lastPad);
        await page.hover('[data-budget-line="revenue_domestic:3"] td:nth-child(5)');
        const hoverBg = await page.locator('[data-budget-line="revenue_domestic:3"] > th').evaluate(th => getComputedStyle(th).backgroundColor);
        assert.strictEqual(hoverBg, 'rgb(231, 242, 255)', 'Row hover includes the customer column');
        await page.click('#budget-revenue_domestic > summary');
        assert.ok(!(await page.locator('#budget-revenue_domestic').evaluate(d => d.open)) && !(await page.locator('[name="lines[revenue_domestic:1][m][1]"]').isVisible()), 'Area collapses');
        await page.click('#budget-revenue_domestic > summary');
        assert.ok(await page.locator('[name="lines[revenue_domestic:1][m][1]"]').isVisible(), 'Area opens again');
        const columnEdges = () => page.$$eval('.wc-budget-form table.wc-budget-grid', tables => tables.map(t => [...t.querySelectorAll('thead th')].map(th => { const r = th.getBoundingClientRect(); return Math.round(r.left) + ':' + Math.round(r.width); }).join('|')));
        const edges = await columnEdges();
        assert.strictEqual(edges.length, 5, 'Five grids');
        assert.ok(edges.every(e => e === edges[0]), 'Same column widths in all areas: ' + edges.join(' / '));
        const costLabel = page.locator('[data-budget-line="cost_sub_domestic:0"] > th .wc-budget-short');
        assert.strictEqual((await costLabel.textContent()).trim(), 'Subfrächter Inland', 'Short cost row label');
        assert.strictEqual(await costLabel.getAttribute('aria-label'), 'Aufwendungen für Subfrächter Inland', 'Full label accessible');
        await costLabel.focus();
        await page.waitForSelector('.uk-tooltip.uk-active', {timeout: 3000});
        assert.ok((await page.locator('.uk-tooltip.uk-active').textContent()).includes('Aufwendungen für Subfrächter Inland'), 'Tooltip on keyboard focus');
        await page.locator('[data-budget-line="cost_sub_domestic:0"] input').first().focus();
        assert.strictEqual((await page.locator('[data-budget-result] [data-budget-total="cost:cost_sub_eu"] > th').textContent()).trim(), 'Subfrächter EU', 'Short label in result table');
        const gridOverflow = await page.$$eval('.wc-budget-form .wc-table-wrap', wraps => wraps.map(w => w.scrollWidth - w.clientWidth));
        console.log('Tabellen-Überlauf 1440 px (px je Tabelle):', gridOverflow.join(', '));
        await shot(page, 'budget-department-1440');
        await noHorizontalOverflow(page, 'department desktop');
        await page.click('#budget-costs > summary');
        assert.ok(!(await page.locator('#budget-costs').evaluate(d => d.open)), 'Costs collapsed before closing');
        let unexpectedDialog = false;
        const guard = dialog => { unexpectedDialog = true; dialog.dismiss(); };
        page.on('dialog', guard);
        await page.click('button[value=close]');
        page.off('dialog', guard);
        assert.ok(!unexpectedDialog, 'No confirmation while expense months are missing');
        assert.ok(await page.locator('[name="lines[cost_sub_third:0][m][1]"][aria-invalid=true]').count() === 1, 'Missing cost months marked before closing');
        assert.ok(await page.locator('#budget-costs').evaluate(d => d.open), 'Collapsed area with missing fields is opened');
        assert.strictEqual(await page.evaluate(() => document.activeElement?.name), 'lines[cost_sub_domestic:0][m][2]', 'Focus on first missing field');
        for (const code of ['cost_sub_domestic', 'cost_sub_third', 'cost_sub_eu']) for (let m = 1; m <= 12; m++) {
            const field = page.locator(`[name="lines[${code}:0][m][${m}]"]`);
            if ((await field.inputValue()) === '') await field.fill('0');
        }
        page.once('dialog', dialog => dialog.accept());
        await Promise.all([page.waitForNavigation(), page.click('button[value=close]')]);
        assert.ok((await page.content()).includes('Final abgeschlossen'), 'Closed');
        assert.strictEqual(await page.locator('[data-budget-month]').count(), 0, 'No inputs after closing');
        assert.strictEqual(await page.locator('textarea[data-budget-note]').count(), 0, 'No note editors after closing');
        assert.ok((await page.locator('.wc-budget-note-view').allTextContents()).join('|').includes('Großkunde wächst 2027'), 'Area note shown read-only');
        await shot(page, 'budget-department-closed-1440');
        page.once('dialog', dialog => dialog.accept());
        await Promise.all([page.waitForNavigation(), page.click('[data-budget-reopen] button[type=submit]')]);
        assert.ok(await page.locator('[data-budget-month]').count() > 0, 'Reopened');
        const exportResponse = await page.request.get(base + '/system/controlling/budget/export?year=2027');
        assert.strictEqual(exportResponse.status(), 200, 'Export all');
        assert.ok(exportResponse.headers()['content-type'].includes('spreadsheetml'), 'Export content type');
        assert.strictEqual((await exportResponse.body()).subarray(0, 2).toString(), 'PK', 'Export is xlsx');
        await context.close();

        // Mobil Sysadmin
        ({context, page} = await login(browser, 'local-admin', mobile));
        for (const [url, name] of [['/system/controlling/budget?year=2027', 'budget-overview-390'], ['/system/controlling/budget/department?id=' + id801 + '&year=2027', 'budget-department-390'], ['/system/settings/budget', 'budget-settings-390']]) {
            await page.goto(base + url);
            await noHorizontalOverflow(page, name);
            await shot(page, name);
        }
        await page.goto(base + '/system/controlling/budget?year=2027');
        await shot(page, 'budget-overview-390');
        await context.close();

        ({context, page} = await login(browser, 'local-admin', desktop));
        await page.goto(base + '/system/controlling/budget?year=2027');
        const listCost = page.locator('.wc-budget-list tbody tr').first().locator('td[data-label="Aufwendungen"]');
        assert.ok((await listCost.textContent()).trim().startsWith('-') && await listCost.evaluate(td => td.classList.contains('wc-budget-negative')), 'Overview costs negative and red');
        assert.ok((await page.locator('[data-budget-total="cost_total"] [data-month="year"]').first().textContent()).trim().startsWith('-'), 'Overall view costs negative');
        await shot(page, 'budget-overview-1440');
        await noHorizontalOverflow(page, 'overview desktop');
        await context.close();

        // Bearbeiterin ohne Rechte: Controlling nur mit „Budget“, nur eigene Abteilung, keine Zahlen anderer Bereiche
        ({context, page} = await login(browser, 'budget-editor', desktop));
        await page.goto(base + '/system');
        assert.strictEqual(await page.locator('.wc-nav-panel--controlling a.w-submenu-link').count(), 1, 'Editor: Controlling shows only Budget');
        assert.ok(await page.locator('a[href="/system/controlling/budget"]').count() >= 1, 'Main navigation leads editor to budget');
        assert.strictEqual(await page.locator('a[href="/system/revenue"]').count(), 0, 'No revenue overview link without revenue.view');
        await page.goto(base + '/system/controlling/budget?year=2027');
        assert.strictEqual(await page.locator('.wc-revenue-nav').count(), 0, 'No revenue tabs for editor');
        assert.strictEqual((await page.request.get(base + '/system/revenue')).status(), 403, 'Revenue area forbidden for editor');
        assert.strictEqual(await page.locator('.wc-budget-list tbody tr').count(), 1, 'Only own department');
        assert.strictEqual(await page.locator('text=Gesamtsicht').count(), 0, 'No overall view for editor');
        const other = await page.request.get(base + '/system/controlling/budget/department?id=' + (Number(id801) + 1) + '&year=2027');
        assert.strictEqual(other.status(), 404, 'Foreign department hidden');
        assert.strictEqual((await page.request.get(base + '/system/settings/budget')).status(), 403, 'Settings forbidden');
        assert.strictEqual((await page.request.get(base + '/system/controlling/budget/export?year=2027')).status(), 403, 'Overall export forbidden');
        await page.goto(base + '/system/controlling/budget/department?id=' + id801 + '&year=2027');
        assert.ok(await page.locator('button[value=close]').count() === 1, 'Editor can close own department');
        await context.close();

        // Leser: alles sehen, nichts bearbeiten
        ({context, page} = await login(browser, 'budget-viewer', mobile));
        await page.goto(base + '/system/controlling/budget?year=2027');
        assert.strictEqual(await page.locator('.wc-budget-list tbody tr').count(), 2, 'Viewer sees all');
        await page.goto(base + '/system/controlling/budget/department?id=' + id801 + '&year=2027');
        assert.strictEqual(await page.locator('[data-budget-month]').count(), 0, 'Viewer read-only');
        await noHorizontalOverflow(page, 'viewer mobile');
        await shot(page, 'budget-department-readonly-390');
        await context.close();
        console.log('Budget planning browser test passed (settings, entry, live sums, validation, close/reopen, export, roles, 1440/390).');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exit(1); });
