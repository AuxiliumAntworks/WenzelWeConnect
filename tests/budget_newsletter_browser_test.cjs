// Nutzerauftrag 18.11.2026: Mail an Budget-Bearbeiter (Newsletter-Liste „Budget-Bearbeiter“, Budget-Modus des Kampagnen-Editors).
// Browserprüfung gegen eine isolierte lokale Webinstanz mit synthetischen Daten.
// Aufruf: WECONNECT_BASE=http://127.0.0.1:8093 WECONNECT_ACCESS=<ACCESS.txt> WECONNECT_SHOTS=<Ordner> \
//         WECONNECT_FOREIGN_CAMPAIGN=<ID einer Newsletter-Kampagne ohne Budget-Liste> NODE_PATH=<node_modules> node tests/budget_newsletter_browser_test.cjs
// Voraussetzung: Migration 506 + 512, Benutzer budget-manager (nur budget.manage), budget-viewer (budget.view, zugeordnet),
// local-admin (Sysadmin, newsletters.manage). Es wird nichts versendet: die lokale Instanz sperrt Cron und externe Transporte.
'use strict';
const assert = require('assert');
const fs = require('fs');
const {chromium} = require('playwright');
const base = process.env.WECONNECT_BASE || 'http://127.0.0.1:8093';
const password = fs.readFileSync(process.env.WECONNECT_ACCESS, 'utf8').match(/^Passwort: (.+)$/m)[1];
const shots = process.env.WECONNECT_SHOTS || '';
const foreignCampaign = process.env.WECONNECT_FOREIGN_CAMPAIGN || '0';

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
async function status(page, url) { return (await page.request.get(base + url, {maxRedirects: 0})).status(); }

(async () => {
    const browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
    try {
        const desktop = {width: 1440, height: 900}, mobile = {width: 390, height: 844};
        // 1. Budget-Verwalter ohne Newsletter-Recht
        let {context, page} = await login(browser, 'budget-manager', desktop);
        await page.goto(base + '/system/controlling/budget');
        const button = page.locator('a[href="/system/controlling/budget/mail"]');
        assert.strictEqual(await button.count(), 1, 'Budget overview shows "Mail an Bearbeiter"');
        assert.strictEqual((await button.innerText()).trim(), 'Mail an Bearbeiter', 'Button label');
        await shot(page, 'budget-overview-mail-button-1440');
        await Promise.all([page.waitForNavigation(), button.click()]);
        assert.ok(/\/system\/newsletters\/campaigns\/edit\?list_id=\d+$/.test(page.url()), 'Opens the campaign editor with the budget list: ' + page.url());
        assert.deepStrictEqual(await page.locator('input[name=design_style]').evaluateAll(n => n.map(i => i.value)), ['info_mail'], 'Only Info-Mail');
        assert.deepStrictEqual(await page.locator('input[name=recipient_mode]').evaluateAll(n => n.map(i => i.value)), ['list'], 'Only list recipients');
        const options = await page.locator('#newsletterList option').evaluateAll(n => n.map(o => [o.value, o.textContent.trim(), o.selected]));
        assert.strictEqual(options.length, 2, 'Placeholder plus the budget list only');
        assert.ok(options[1][1].startsWith('Budget-Bearbeiter · 4 Empfänger') && options[1][2], 'Budget list selected with 4 recipients: ' + JSON.stringify(options));
        assert.strictEqual(await page.locator('.wc-newsletter-template-apply, .wc-newsletter-template-save, input[name="global_attachment_ids[]"]').count(), 0, 'No templates or global attachments');
        assert.strictEqual(await page.locator('.wc-page-header__back').getAttribute('href'), '/system/controlling/budget', 'Back to budget planning');
        assert.ok((await page.locator('span[data-personalization-fields]').innerText()).includes('{budget_link}'), 'Variable {budget_link} offered');
        await page.fill('input[name=title]', 'Einladung Budgetplanung 2027');
        await page.fill('input[name=subject]', 'Bitte Budgetplanung 2027 beginnen');
        await page.click('[data-add-block="button"]');
        const block = page.locator('[data-newsletter-block]:not([data-signature-block])').last();
        await block.locator('[data-block-text]').fill('Budgetplanung öffnen');
        await block.locator('[data-block-url]').fill('{budget_link}');
        await shot(page, 'budget-mail-editor-new-1440');
        await Promise.all([page.waitForURL(/campaigns\/edit\?id=\d+/), page.click('.wc-newsletter-form-actions button[type=submit]')]);
        const campaignId = new URL(page.url()).searchParams.get('id');
        const preview = await page.request.get(base + '/system/newsletters/campaigns/preview?id=' + campaignId);
        const previewHtml = await preview.text();
        assert.ok(preview.status() === 200 && /href="https?:\/\/[^"]+\/system\/controlling\/budget"/.test(previewHtml) && previewHtml.includes('Budgetplanung öffnen'), 'Preview renders the budget link button');
        assert.ok(!previewHtml.includes('/newsletter/unsubscribe'), 'No unsubscribe link');
        await noHorizontalOverflow(page, 'Editor desktop');
        await shot(page, 'budget-mail-editor-draft-1440');
        // Manipulierter POST: Newsletter-Typ wird nicht übernommen.
        const csrf = await page.locator('input[name=_csrf]').first().inputValue();
        await page.request.post(base + '/system/newsletters/campaigns/edit', {form: {_csrf: csrf, id: campaignId, title: 'Einladung Budgetplanung 2027', subject: 'Bitte Budgetplanung 2027 beginnen', design_style: 'newsletter_classic', recipient_mode: 'direct', direct_recipients: 'fremd@example.invalid', list_id: '1', content_json: await page.locator('[data-newsletter-content]').inputValue(), sender_mode: 'weconnect'}});
        await page.reload();
        assert.deepStrictEqual(await page.locator('input[name=design_style]:checked').evaluateAll(n => n.map(i => i.value)), ['info_mail'], 'Still Info-Mail after manipulated POST');
        assert.strictEqual(await page.locator('#newsletterList option:checked').count(), 1, 'Still the budget list');
        // Gesperrte Wege
        assert.strictEqual(await status(page, '/system/newsletters'), 403, 'Newsletter overview blocked');
        assert.strictEqual(await status(page, '/system/newsletters/templates'), 403, 'Templates blocked');
        assert.strictEqual(await status(page, '/system/newsletters/lists/show?id=1'), 403, 'Lists blocked');
        if (foreignCampaign !== '0') {
            assert.strictEqual(await status(page, '/system/newsletters/campaigns/edit?id=' + foreignCampaign), 403, 'Foreign campaign blocked');
            assert.strictEqual(await status(page, '/system/newsletters/campaigns/preview?id=' + foreignCampaign), 403, 'Foreign preview blocked');
        }
        // Mobil
        const mobileSession = await login(browser, 'budget-manager', mobile);
        await mobileSession.page.goto(base + '/system/controlling/budget');
        assert.ok(await mobileSession.page.locator('a[href="/system/controlling/budget/mail"]').isVisible(), 'Button visible on mobile');
        await noHorizontalOverflow(mobileSession.page, 'Budget overview mobile');
        await shot(mobileSession.page, 'budget-overview-mail-button-390');
        await mobileSession.page.goto(base + '/system/newsletters/campaigns/edit?id=' + campaignId);
        await noHorizontalOverflow(mobileSession.page, 'Editor mobile');
        await shot(mobileSession.page, 'budget-mail-editor-draft-390');
        await mobileSession.context.close();
        // Erneuter Einstieg öffnet den Entwurf.
        await page.goto(base + '/system/controlling/budget');
        await Promise.all([page.waitForNavigation(), page.locator('a[href="/system/controlling/budget/mail"]').click()]);
        assert.ok(page.url().endsWith('/system/newsletters/campaigns/edit?id=' + campaignId), 'Budget button reopens the draft');
        // Einreihen
        page.once('dialog', dialog => dialog.accept());
        const queued = page.waitForResponse(response => response.url().endsWith('/system/newsletters/campaigns/queue'));
        await page.click('.wc-newsletter-schedule-form button[type=submit]');
        await queued; await page.waitForLoadState('load');
        assert.ok(page.url().endsWith('/system/newsletters/campaigns/edit?id=' + campaignId), 'Stays on the campaign after queueing: ' + page.url());
        assert.ok((await page.locator('body').innerText()).includes('Versandwarteschlange'), 'Queue confirmation');
        assert.strictEqual(await page.locator('#kampagnen-rueckmeldungen').count(), 0, 'No feedback section in budget mode');
        await shot(page, 'budget-mail-queued-1440');
        await context.close();

        // 2. Newsletter-Verwalter sieht die Liste in der Newsletter-Übersicht.
        ({context, page} = await login(browser, 'local-admin', desktop));
        await page.goto(base + '/system/newsletters');
        const row = page.locator('tr:has(a[href*="/system/newsletters/lists/show"])', {hasText: 'Budget-Bearbeiter'}).first();
        assert.ok(await row.count() === 1 && (await row.innerText()).includes('Budget-Bearbeiter'), 'List in newsletter overview');
        await shot(page, 'newsletter-overview-budget-list-1440');
        await Promise.all([page.waitForURL(/lists\/show\?id=\d+/), row.locator('a[href*="/system/newsletters/lists/show"]').click()]);
        assert.strictEqual(await page.locator('tbody tr').count(), 4, 'List shows four recipients');
        assert.ok((await page.locator('body').innerText()).includes('Budget-Benutzer'), 'Recipient source label');
        await shot(page, 'newsletter-budget-list-1440');
        await context.close();

        // 3. Budget-Leser/Bearbeiter ohne budget.manage
        ({context, page} = await login(browser, 'budget-viewer', desktop));
        await page.goto(base + '/system/controlling/budget');
        assert.strictEqual(await page.locator('a[href="/system/controlling/budget/mail"]').count(), 0, 'No button without budget.manage');
        assert.strictEqual(await status(page, '/system/controlling/budget/mail'), 403, 'Start blocked without budget.manage');
        assert.strictEqual(await status(page, '/system/newsletters/campaigns/edit?id=' + campaignId), 403, 'Editor blocked without budget.manage');
        await context.close();
        console.log('budget_newsletter_browser_test: OK');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exit(1); });
