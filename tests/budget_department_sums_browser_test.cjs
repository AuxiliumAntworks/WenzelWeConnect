// Nutzerauftrag 18.11.2026: Summen-Abteilungen mit Sub-Abteilungen – Browserprüfung gegen eine isolierte lokale Webinstanz
// mit synthetischen Daten (Budgetdaten vorher leeren, Migration 506 + 509 + 514).
// Aufruf: WECONNECT_BASE=http://127.0.0.1:8091 WECONNECT_ACCESS=/private/tmp/weconnect-web-501/ACCESS.txt \
//         WECONNECT_SHOTS=<Ordner> NODE_PATH=<node_modules> node tests/budget_department_sums_browser_test.cjs
// Benutzer: local-admin (Sysadmin), budget-sum-editor (ohne Rechte, Bearbeiterin der Summe; synthetischer Benutzer), budget-editor (Bearbeiterin einer Sub-Abteilung).
'use strict';
const assert = require('assert');
const fs = require('fs');
const {chromium} = require('playwright');
const base = process.env.WECONNECT_BASE || 'http://127.0.0.1:8091';
const password = fs.readFileSync(process.env.WECONNECT_ACCESS, 'utf8').match(/^Passwort: (.+)$/m)[1];
const shots = process.env.WECONNECT_SHOTS || '';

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
async function openAll(page) { await page.evaluate(() => document.querySelectorAll('details.wc-accordion').forEach(d => { d.open = true; })); }
async function department(page, fields) {
    await page.goto(base + '/system/settings/budget?new=1#budget-department-editor');
    for (const [selector, value] of Object.entries(fields.inputs)) await page.fill(selector, value);
    if (fields.kind) await page.selectOption('#budgetDeptKind', fields.kind);
    if (fields.parent) await page.selectOption('#budgetDeptParent', {label: fields.parent});
    if (fields.user) {
        const picker = page.locator('[data-budget-user-choices] .wc-company-picker input').first();
        await picker.click(); await picker.fill(fields.user);
        await page.locator('.wc-company-picker__results [role=option]').first().click();
    }
    await Promise.all([page.waitForNavigation(), page.click('[data-budget-department-form] button[type=submit]:has-text("Speichern")')]);
    assert.ok(page.url().includes('#budget-department-'), 'Department saved: ' + JSON.stringify(fields.inputs));
    return Number(page.url().split('#budget-department-')[1]);
}
async function enter(page, id, domestic, cost) {
    await page.goto(base + '/system/controlling/budget/department?id=' + id + '&year=2027');
    await openAll(page);
    await page.fill('[name="lines[revenue_domestic:0][m][1]"]', String(domestic));
    await page.fill('[name="lines[cost_sub_domestic:0][m][1]"]', String(cost));
    await Promise.all([page.waitForNavigation(), page.click('button[type=submit][value=save]')]);
}

(async () => {
    const browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
    try {
        const desktop = {width: 1440, height: 900}, mobile = {width: 390, height: 844};
        let {context, page} = await login(browser, 'local-admin', desktop);
        await page.goto(base + '/system/settings/budget');
        await page.fill('#budgetNewYear', '2027'); await page.fill('#budgetNewDeadline', '2027-01-15');
        await Promise.all([page.waitForNavigation(), page.click('#budget-years button[type=submit]:has-text("Planjahr anlegen")')]);

        // Formular: Art „Summe“ macht die Kostenstelle optional und sperrt „Gehört zu Summe“
        await page.goto(base + '/system/settings/budget?new=1#budget-department-editor');
        assert.ok(await page.locator('#budgetDeptCost_center').evaluate(el => el.required), 'KST required for entry');
        await page.selectOption('#budgetDeptKind', 'sum');
        assert.ok(!(await page.locator('#budgetDeptCost_center').evaluate(el => el.required)), 'KST optional for sum');
        assert.ok(await page.locator('#budgetDeptParent').isDisabled(), 'Parent disabled for sum');
        assert.strictEqual((await page.locator('[data-budget-cost-center-help]').textContent()).trim(), 'Bei Summen-Abteilungen optional.');
        await page.selectOption('#budgetDeptKind', 'entry');
        assert.ok(await page.locator('#budgetDeptCost_center').evaluate(el => el.required) && !(await page.locator('#budgetDeptParent').isDisabled()), 'Back to entry');
        // Feldpaare fluchten (Art | Gehört zu Summe)
        const top = sel => page.locator(sel).evaluate(el => Math.round(el.getBoundingClientRect().top));
        assert.strictEqual(await top('#budgetDeptKind'), await top('#budgetDeptParent'), 'Kind and parent aligned');
        assert.strictEqual(await top('#budgetDeptManager_name'), await top('#budgetDeptCost_center'), 'Manager and KST aligned');
        await shot(page, 'sums-settings-editor-1440');

        const sum = await department(page, {inputs: {'#budgetDeptNumber': '2000', '#budgetDeptName': 'Lager gesamt mit sehr langer Bezeichnung für alle Lagerstandorte', '#budgetDeptManager_name': 'Pink Michael', '#budgetDeptSort': '5'}, kind: 'sum', user: 'Sabine'});
        const a = await department(page, {inputs: {'#budgetDeptNumber': '1014', '#budgetDeptName': 'Lager PREMSTÄTTEN', '#budgetDeptCost_center': '1014', '#budgetDeptSort': '10'}, parent: '2000 Lager gesamt mit sehr langer Bezeichnung für alle Lagerstandorte', user: 'Erika'});
        const b = await department(page, {inputs: {'#budgetDeptNumber': '1015', '#budgetDeptName': 'Lager ZIEGELWERK', '#budgetDeptCost_center': '1015', '#budgetDeptSort': '10'}, parent: '2000 Lager gesamt mit sehr langer Bezeichnung für alle Lagerstandorte'});
        const c = await department(page, {inputs: {'#budgetDeptNumber': '1000', '#budgetDeptName': 'Strassenverkehre WIEN WEST', '#budgetDeptCost_center': '1000', '#budgetDeptSort': '1'}});
        await page.goto(base + '/system/settings/budget#budget-departments');
        assert.ok((await page.locator('#budget-department-' + sum).textContent()).includes('Summe'), 'Sum badge in settings');
        // Nutzerauftrag 25.11.2026: Sub-Abteilung eingerückt direkt unter ihrer Summe statt Hinweis „Gehört zu …“.
        assert.ok(await page.locator('#budget-department-' + a).evaluate(el => el.classList.contains('is-sub-department') && el.previousElementSibling?.id === 'budget-department-' + sum), 'Sub row indented below sum in settings');
        assert.ok(!(await page.locator('#budget-department-' + a + ' td').first().textContent()).includes('Gehört zu'), 'No parent hint for indented row');
        await shot(page, 'sums-settings-list-1440');

        await enter(page, a, '100.000', '60.000');
        await enter(page, b, '50.000', '45.000');
        await enter(page, c, '10.000', '1.000');
        // Summe hat keine Erfassung
        await page.goto(base + '/system/controlling/budget/department?id=' + sum + '&year=2027');
        assert.strictEqual(await page.locator('input.wc-budget-input, button[value=save], button[value=close]').count(), 0, 'Sum page read-only');
        assert.strictEqual(await page.locator('details.wc-accordion').count(), 5, 'Five areas like the entry page');
        assert.ok((await page.locator('.uk-alert, .wc-alert').first().textContent()).includes('0 von 2 final abgeschlossen'), 'Sum info with status');
        await openAll(page);
        const domestic = page.locator('#budget-revenue_domestic tbody tr');
        assert.strictEqual(await domestic.count(), 3, 'Two subs plus sum row');
        assert.strictEqual((await page.locator('#budget-revenue_domestic [data-budget-region="revenue_domestic"] [data-month="year"]').textContent()).trim(), '150.000', 'Domestic sum');
        assert.strictEqual((await page.locator('#budget-result [data-budget-total="db1"] [data-month="year"]').textContent()).trim(), '45.000', 'DB 1 of the sum');
        // Nutzerentscheidung 25.11.2026: Aufwendungen in der Ergebnistabelle und in der Sub-Liste negativ und rot.
        assert.ok((await page.locator('#budget-result [data-budget-total="cost_total"] [data-month="year"]').textContent()).trim().startsWith('-'), 'Sum page result costs negative');
        assert.ok(await page.locator('#budget-sub-departments td.wc-budget-negative[data-label="Aufwendungen"]').count() >= 1, 'Sub list costs negative and red');
        assert.strictEqual(await page.locator('#budget-sub-departments tbody tr').count(), 2, 'Sub list');
        assert.ok(await page.locator('.wc-page-header__back').count() === 1, 'Back action in header');
        await noHorizontalOverflow(page, 'sum page 1440');
        await shot(page, 'sums-page-1440');

        // Übersicht und Gesamtsicht
        await page.goto(base + '/system/controlling/budget?year=2027');
        const ids = await page.locator('.wc-budget-list tbody tr').evaluateAll(rows => rows.map(r => Number(r.id.replace('budget-department-', ''))));
        assert.deepStrictEqual(ids, [c, sum, a, b], 'Order: sum at its position, subs below');
        assert.ok(await page.locator('#budget-department-' + sum).evaluate(el => el.classList.contains('is-sum-department')), 'Sum row class');
        assert.ok(await page.locator('#budget-department-' + a).evaluate(el => el.classList.contains('is-sub-department')), 'Sub row class');
        const indent = await page.locator('#budget-department-' + a + ' td').first().evaluate(el => parseFloat(getComputedStyle(el).paddingLeft));
        const plain = await page.locator('#budget-department-' + c + ' td').first().evaluate(el => parseFloat(getComputedStyle(el).paddingLeft));
        assert.ok(indent > plain, 'Sub indented on desktop');
        assert.ok((await page.locator('#budget-department-' + sum).textContent()).includes('0 von 2 final abgeschlossen'), 'Sum status');
        assert.strictEqual((await page.locator('#budget-department-' + sum + ' td[data-label="DB 1"]').textContent()).trim(), '45.000', 'Sum DB 1 in overview');
        assert.strictEqual((await page.locator('#budget-total-title ~ * [data-budget-total="db1"] [data-month="year"], [aria-labelledby="budget-total-title"] [data-budget-total="db1"] [data-month="year"]').first().textContent()).trim(), '54.000', 'Overall DB 1 counts subs once');
        // Keine eigenen Zeilen je Summe in der Gesamtsicht (Nutzerentscheidung 18.11.2026).
        assert.strictEqual(await page.locator('[aria-labelledby="budget-total-title"] tbody tr').count(), 10, 'Overall view: standard rows only');
        assert.ok(!(await page.locator('[aria-labelledby="budget-total-title"]').textContent()).includes('Lager gesamt'), 'No sum row in overall view');
        assert.strictEqual(await page.locator('[data-budget-mine]').count(), 0, 'Sysadmin without assignment: nothing highlighted');
        await noHorizontalOverflow(page, 'overview 1440');
        await shot(page, 'sums-overview-1440');
        const exportResponse = await page.request.get(base + '/system/controlling/budget/export?year=2027');
        assert.strictEqual(exportResponse.status(), 200, 'Export all');
        assert.strictEqual((await page.request.get(base + '/system/controlling/budget/export?year=2027&department=' + sum)).status(), 404, 'No export for a sum');
        await context.close();

        ({context, page} = await login(browser, 'local-admin', mobile));
        await page.goto(base + '/system/controlling/budget?year=2027');
        await noHorizontalOverflow(page, 'overview 390');
        const cardIndent = await page.locator('#budget-department-' + a).evaluate(el => el.getBoundingClientRect().left);
        const cardPlain = await page.locator('#budget-department-' + c).evaluate(el => el.getBoundingClientRect().left);
        assert.ok(cardIndent > cardPlain, 'Sub card indented on mobile');
        await shot(page, 'sums-overview-390');
        await page.goto(base + '/system/controlling/budget/department?id=' + sum + '&year=2027');
        await openAll(page);
        await noHorizontalOverflow(page, 'sum page 390');
        await shot(page, 'sums-page-390');
        await page.goto(base + '/system/settings/budget?edit=' + a + '#budget-department-editor');
        await noHorizontalOverflow(page, 'settings 390');
        await shot(page, 'sums-settings-editor-390');
        await context.close();

        // Bearbeiter der Summe ohne Rechte: Summe + Subs lesend, andere Abteilungen nicht
        ({context, page} = await login(browser, 'budget-sum-editor', desktop));
        await page.goto(base + '/system/controlling/budget?year=2027');
        const visible = await page.locator('.wc-budget-list tbody tr').evaluateAll(rows => rows.map(r => Number(r.id.replace('budget-department-', ''))));
        assert.deepStrictEqual(visible, [sum, a, b], 'Sum editor sees sum and subs');
        // Hervorhebung „Meine Abteilung“ nur für eigene Zuordnungen (Nutzerentscheidung 18.11.2026)
        assert.deepStrictEqual(await page.locator('.wc-budget-list tbody tr[data-budget-mine]').evaluateAll(rows => rows.map(r => Number(r.id.replace('budget-department-', '')))), [sum], 'Sum editor: only the sum is highlighted');
        assert.ok(await page.locator('#budget-department-' + sum).evaluate(el => el.classList.contains('wc-record-highlight') && el.textContent.includes('Meine Abteilung')), 'Highlight class and badge');
        assert.strictEqual(await page.locator('#budget-department-' + sum + ' td').first().evaluate(el => getComputedStyle(el).backgroundColor), 'rgb(231, 242, 255)', 'Highlight colour');
        await shot(page, 'sums-overview-mine-1440');
        assert.strictEqual(await page.locator('#budget-department-' + a + ' a:has-text("Bearbeiten")').count(), 0, 'Subs not editable for sum editor');
        await page.goto(base + '/system/controlling/budget/department?id=' + a + '&year=2027');
        assert.strictEqual(await page.locator('input.wc-budget-input, button[value=save]').count(), 0, 'Sub read-only for sum editor');
        assert.strictEqual((await page.goto(base + '/system/controlling/budget/department?id=' + c + '&year=2027')).status(), 404, 'Other department hidden');
        await context.close();

        // Bearbeiterin einer Sub-Abteilung: nur ihre Abteilung, keine Summe
        ({context, page} = await login(browser, 'budget-editor', desktop));
        await page.goto(base + '/system/controlling/budget?year=2027');
        const own = await page.locator('.wc-budget-list tbody tr').evaluateAll(rows => rows.map(r => Number(r.id.replace('budget-department-', ''))));
        assert.deepStrictEqual(own, [a], 'Sub editor sees only her department');
        assert.ok(await page.locator('#budget-department-' + a).evaluate(el => el.classList.contains('wc-record-highlight') && el.textContent.includes('Meine Abteilung')), 'Own department highlighted');
        await context.close();
        ({context, page} = await login(browser, 'budget-editor', mobile));
        await page.goto(base + '/system/controlling/budget?year=2027');
        assert.ok((await page.locator('#budget-department-' + a).textContent()).includes('Meine Abteilung'), 'Badge on mobile');
        await noHorizontalOverflow(page, 'overview mine 390');
        await shot(page, 'sums-overview-mine-390');
        assert.strictEqual((await page.goto(base + '/system/controlling/budget/department?id=' + sum + '&year=2027')).status(), 404, 'Sum hidden for sub editor');
        await context.close();
        console.log('Budget sums browser test passed (settings form, sum page, overview order/indent/status, overall view without sum rows, export, rights, 1440/390).');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exit(1); });
