// Nutzerauftrag 18.11.2026: Newsletter-Absender – weitere versandfähige Postfächer des angemeldeten Benutzers wählbar
// (Migration 516). Browserprüfung gegen eine isolierte lokale Webinstanz mit synthetischen Daten, ohne Versand.
// Aufruf: WECONNECT_BASE=http://127.0.0.1:8093 WECONNECT_ACCESS=<ACCESS.txt> WECONNECT_SHOTS=<Ordner> \
//         WECONNECT_DB_CHECK=<Befehl, der "SELECT sender_mailbox_id FROM newsletter_campaigns WHERE id=?" beantwortet; optional> \
//         NODE_PATH=<node_modules> node tests/newsletter_sender_mailbox_browser_test.cjs
// Voraussetzung: Benutzer budget-manager (budget.manage) mit Microsoft-Verbindung und den Postfächern
// 1 = persönlich (Standard-Absender), 2 = Shared „Controlling“ (versandfähig), 3 = Shared ohne Versandrecht.
'use strict';
const assert = require('assert');
const fs = require('fs');
const {execFileSync} = require('child_process');
const {chromium} = require('playwright');
const base = process.env.WECONNECT_BASE || 'http://127.0.0.1:8093';
const password = fs.readFileSync(process.env.WECONNECT_ACCESS, 'utf8').match(/^Passwort: (.+)$/m)[1];
const shots = process.env.WECONNECT_SHOTS || '';
const dbCheck = process.env.WECONNECT_DB_CHECK || '';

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
async function shot(page, name) { if (shots) await page.screenshot({path: shots + '/' + name + '.png', fullPage: true}); }
function stored(id) { return dbCheck ? execFileSync('/bin/bash', ['-c', dbCheck, '_', String(id)]).toString().trim() : null; }

(async () => {
    const browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
    try {
        let {context, page} = await login(browser, 'budget-manager', {width: 1440, height: 900});
        await page.goto(base + '/system/controlling/budget/mail');
        const panel = page.locator('[data-sender-mailbox-panel]');
        await page.check('input[name=sender_mode][value=user]');
        assert.ok(await panel.isVisible(), 'Mailbox field visible for "Angemeldeter Benutzer"');
        const options = await page.locator('#newsletterSenderMailbox option').evaluateAll(n => n.map(o => [o.value, o.textContent.trim(), o.selected]));
        assert.deepStrictEqual(options.map(o => o[0]), ['1', '2'], 'Only send-capable mailboxes: ' + JSON.stringify(options));
        assert.ok(options[0][2] && options[0][1].includes('Persönliches Postfach') && options[1][1].startsWith('Controlling <controlling@example.invalid> · Shared Mailbox'), 'Automatic choice preselected, labels: ' + JSON.stringify(options));
        await page.check('input[name=sender_mode][value=weconnect]');
        assert.ok(await panel.isHidden() && await page.locator('#newsletterSenderMailbox').isDisabled(), 'Hidden/disabled for other senders');
        await page.check('input[name=sender_mode][value=user]');
        await page.selectOption('#newsletterSenderMailbox', '2');
        await page.fill('input[name=title]', 'Absender-Postfach');
        await page.fill('input[name=subject]', 'Absender-Postfach');
        await Promise.all([page.waitForURL(/campaigns\/edit\?id=\d+/), page.click('.wc-newsletter-form-actions button[type=submit]')]);
        const id = new URL(page.url()).searchParams.get('id');
        assert.strictEqual(await page.locator('#newsletterSenderMailbox').inputValue(), '2', 'Chosen mailbox kept after save');
        if (dbCheck) assert.strictEqual(stored(id), '2', 'Stored sender_mailbox_id');
        await shot(page, 'newsletter-sender-mailbox-1440');
        // Nicht versandfähiges Postfach per manipuliertem POST wird abgewiesen.
        const csrf = await page.locator('input[name=_csrf]').first().inputValue();
        const rejected = await page.request.post(base + '/system/newsletters/campaigns/edit', {form: {_csrf: csrf, id, title: 'Absender-Postfach', subject: 'Absender-Postfach', content_json: await page.locator('[data-newsletter-content]').inputValue(), sender_mode: 'user', sender_mailbox_id: '3'}});
        assert.ok((await rejected.text()).includes('Das gewählte Postfach ist für Sie nicht zum Versand freigegeben.'), 'Rejected mailbox message');
        await page.goto(base + '/system/newsletters/campaigns/edit?id=' + id);
        assert.strictEqual(await page.locator('#newsletterSenderMailbox').inputValue(), '2', 'Rejected mailbox not stored');
        if (dbCheck) assert.strictEqual(stored(id), '2', 'Still mailbox 2 in DB');
        // Anderer Absender: gespeicherte Postfachwahl entfällt.
        await page.check('input[name=sender_mode][value=weconnect]');
        await Promise.all([page.waitForURL(/campaigns\/edit\?id=\d+/), page.click('.wc-newsletter-form-actions button[type=submit]')]);
        if (dbCheck) assert.strictEqual(stored(id), 'NULL', 'No mailbox for WeConnect sender');
        await context.close();
        ({context, page} = await login(browser, 'budget-manager', {width: 390, height: 844}));
        await page.goto(base + '/system/newsletters/campaigns/edit?id=' + id);
        await page.check('input[name=sender_mode][value=user]');
        assert.ok(await page.locator('[data-sender-mailbox-panel]').isVisible(), 'Mailbox field on mobile');
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
        assert.ok(overflow <= 1, 'Mobile horizontal overflow ' + overflow);
        await page.locator('[data-sender-mailbox-panel]').scrollIntoViewIfNeeded();
        if (shots) await page.screenshot({path: shots + '/newsletter-sender-mailbox-390.png'});
        await context.close();
        console.log('newsletter_sender_mailbox_browser_test: OK');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exit(1); });
