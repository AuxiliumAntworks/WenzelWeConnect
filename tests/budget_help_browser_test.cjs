// Nutzerauftrag 18.11.2026: Hilfedokument Budgetplanung – Browserprüfung gegen eine isolierte lokale Webinstanz.
// Aufruf: WECONNECT_BASE=http://127.0.0.1:8093 WECONNECT_ACCESS=<ACCESS.txt> WECONNECT_SHOTS=<Ordner> NODE_PATH=<node_modules> \
//         node tests/budget_help_browser_test.cjs
// Voraussetzung: Migrationen 506/509/511, globaler Hilfemodus „nur Sysadmins“, Benutzer local-admin (Sysadmin),
// budget-viewer (budget.view) und budget-editor (nur einer Budget-Abteilung zugeordnet), Planjahr 2027 angelegt.
'use strict';
const assert = require('assert');
const fs = require('fs');
const zlib = require('zlib');
const {chromium} = require('playwright');
const base = process.env.WECONNECT_BASE || 'http://127.0.0.1:8093';
const password = fs.readFileSync(process.env.WECONNECT_ACCESS, 'utf8').match(/^Passwort: (.+)$/m)[1];
const shots = process.env.WECONNECT_SHOTS || '';
const desktop = {width: 1440, height: 900}, mobile = {width: 390, height: 844};

function png(width, height) {
    const crcTable = Array.from({length: 256}, (_, n) => { let c = n; for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1; return c >>> 0; });
    const crc = buf => { let c = 0xffffffff; for (const b of buf) c = crcTable[(c ^ b) & 0xff] ^ (c >>> 8); return (c ^ 0xffffffff) >>> 0; };
    const chunk = (type, data) => { const len = Buffer.alloc(4); len.writeUInt32BE(data.length); const td = Buffer.concat([Buffer.from(type), data]); const c = Buffer.alloc(4); c.writeUInt32BE(crc(td)); return Buffer.concat([len, td, c]); };
    const ihdr = Buffer.alloc(13); ihdr.writeUInt32BE(width, 0); ihdr.writeUInt32BE(height, 4); ihdr[8] = 8; ihdr[9] = 2;
    const rows = []; for (let y = 0; y < height; y++) { rows.push(Buffer.from([0])); for (let x = 0; x < width; x++) rows.push(Buffer.from(x < width / 2 ? [130, 188, 33] : [17, 20, 41])); }
    return Buffer.concat([Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]), chunk('IHDR', ihdr), chunk('IDAT', zlib.deflateSync(Buffer.concat(rows))), chunk('IEND', Buffer.alloc(0))]);
}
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
async function openDrawer(page) {
    await page.click('[data-help-context-open]');
    await page.waitForFunction(() => !document.querySelector('[data-help-drawer-body] .w-help-loading'));
}
async function imagesLoaded(page, selector) {
    await page.waitForFunction(sel => { const list = [...document.querySelectorAll(sel)]; return list.length > 0 && list.every(img => img.complete); }, selector, {timeout: 10000}).catch(() => {});
    return page.$$eval(selector, images => images.length > 0 && images.every(img => img.complete && img.naturalWidth > 0));
}

(async () => {
    const browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
    try {
        // Leser vor dem ersten Speichern: Hinweis, kein Bearbeiten, nur der Budgetartikel im Hilfe-Center
        let {context, page} = await login(browser, 'budget-viewer', desktop);
        await page.goto(base + '/system/controlling/budget?year=2027');
        assert.strictEqual(await page.locator('[data-help-context-open]').count(), 1, 'Viewer: help icon on budget page');
        await openDrawer(page);
        assert.ok((await page.textContent('[data-help-drawer-body]')).includes('Für die Budgetplanung ist noch keine Hilfe hinterlegt.'), 'Empty hint in drawer');
        assert.ok(await page.locator('[data-help-edit]').isHidden(), 'Viewer: no edit link in drawer');
        await page.goto(base + '/system/profile');
        assert.strictEqual(await page.locator('[data-help-context-open]').count(), 0, 'Viewer: no help icon outside the budget area');
        assert.ok(await page.locator('a[href="/system/help"]').count() >= 1, 'Viewer: menu entry Hilfe & Handbuch');
        await page.goto(base + '/system/help');
        assert.deepStrictEqual(await page.$$eval('.w-help-results .w-help-result strong', n => n.map(e => e.textContent)), ['Budgetplanung'], 'Viewer: only the budget article');
        const response = await page.goto(base + '/system/controlling/budget/help/edit');
        assert.strictEqual(response.status(), 403, 'Viewer: edit page forbidden');
        await context.close();

        // Sysadmin: aus den Budget-Einstellungen bearbeiten, Bild hochladen, Variablen einfügen, speichern
        ({context, page} = await login(browser, 'local-admin', desktop));
        await page.goto(base + '/system/settings/budget');
        assert.strictEqual(await page.locator('#budget-help').count(), 1, 'Settings: help section');
        await shot(page, 'budget-help-settings-1440');
        await Promise.all([page.waitForNavigation(), page.click('#budget-help a:has-text("Hilfe bearbeiten")')]);
        assert.ok(page.url().endsWith('/system/controlling/budget/help/edit?from=settings'), 'Edit page opened from settings');
        const back = page.locator('.wc-page-header__back');
        assert.strictEqual(await back.count(), 1, 'Back action in header');
        assert.strictEqual(await back.getAttribute('href'), '/system/settings/budget#budget-help', 'Back to settings');
        await page.waitForSelector('.jodit-wysiwyg');
        await page.click('.jodit-wysiwyg');
        await page.keyboard.type('Bitte das Budget für {budget.year} bis {budget.deadline} abschließen. Fragen an {budget.notify_email}. Hallo {user.name}!');
        await page.keyboard.press('Enter');
        await page.setInputFiles('[data-news-file]', {name: 'screenshot.png', mimeType: 'image/png', buffer: png(640, 360)});
        await page.waitForFunction(() => document.querySelector('[data-news-upload-status]').textContent.includes('Bilder eingefügt'));
        assert.ok(await imagesLoaded(page, '.jodit-wysiwyg img[data-budget-help-image-id]'), 'Uploaded image previewed in editor');
        assert.ok(await page.locator('.wc-editor-variable-trigger, [data-editor-variable-trigger], .jodit-toolbar-button_variables, [aria-label*="Variable"]').count() >= 1, 'Variable selection available');
        await shot(page, 'budget-help-edit-1440');
        await noHorizontalOverflow(page, 'edit desktop');
        await Promise.all([page.waitForNavigation(), page.click('button[type=submit]:has-text("Speichern")')]);
        assert.ok(page.url().endsWith('/system/controlling/budget/help/edit?from=settings'), 'Saved and back on edit page: ' + page.url());
        assert.ok((await page.content()).includes('Hilfe gespeichert.'), 'Saved message');
        assert.ok(await imagesLoaded(page, '.jodit-wysiwyg img[data-budget-help-image-id]'), 'Image reloaded after save');
        await page.goto(base + '/system/help/article?slug=controlling%2Fbudget');
        assert.strictEqual(await page.locator('main a:has-text("Hilfe bearbeiten")').count(), 1, 'Manager: edit button on article');
        await page.goto(base + '/system/controlling/budget?year=2027');
        await openDrawer(page);
        assert.ok(await page.locator('[data-help-edit]').isVisible(), 'Manager: edit link in drawer');
        assert.strictEqual(await page.locator('[data-help-edit]').getAttribute('href'), '/system/controlling/budget/help/edit', 'Edit link target');
        await context.close();

        // Leser nach dem Speichern: Text mit ersetzten Variablen, Bild, Vergrößern, Desktop und Mobil
        for (const [user, name] of [['budget-viewer', 'Viktor Leser'], ['budget-editor', 'Erika Bearbeiterin-Langname von Musterhausen']]) {
            for (const viewport of [desktop, mobile]) {
                ({context, page} = await login(browser, user, viewport));
                await page.goto(base + '/system/controlling/budget/department?id=64&year=2027');
                if (user === 'budget-viewer' || viewport === desktop) {
                    await openDrawer(page);
                    const text = await page.textContent('[data-help-drawer-body]');
                    assert.ok(text.includes('Bitte das Budget für 2027 bis 15.01.2027 abschließen.') && text.includes('Hallo ' + name + '!'), user + ': variables replaced: ' + text);
                    assert.ok(!text.includes('{budget.'), user + ': no raw variable');
                    assert.ok(await imagesLoaded(page, '[data-help-drawer-body] img'), user + ': image in drawer');
                    assert.ok(await page.locator('[data-help-edit]').isHidden(), user + ': no edit link');
                    await shot(page, 'budget-help-drawer-' + user + '-' + viewport.width);
                    await page.click('[data-help-drawer-close]');
                }
                await page.goto(base + '/system/help/article?slug=controlling%2Fbudget');
                assert.strictEqual(await page.locator('main a:has-text("Hilfe bearbeiten")').count(), 0, user + ': no edit button');
                assert.ok(await imagesLoaded(page, '.w-help-article img'), user + ': image on article page');
                await page.click('.w-help-article [data-help-image-open]');
                assert.ok(await page.locator('.w-help-image-modal.is-open').isVisible(), user + ': image enlarges');
                await page.keyboard.press('Escape');
                await noHorizontalOverflow(page, user + ' article ' + viewport.width);
                await shot(page, 'budget-help-article-' + user + '-' + viewport.width);
                await context.close();
            }
        }

        // Mobil: Bearbeitungsseite
        ({context, page} = await login(browser, 'local-admin', mobile));
        await page.goto(base + '/system/controlling/budget/help/edit');
        await page.waitForSelector('.jodit-wysiwyg');
        assert.strictEqual(await page.locator('.wc-page-header__back').getAttribute('href'), '/system/help/article?slug=controlling%2Fbudget', 'Back to help article by default');
        await noHorizontalOverflow(page, 'edit mobile');
        await shot(page, 'budget-help-edit-390');
        // Regression News-Editor (gemeinsames Skript): Standardwerte unverändert, Bild-Upload an /system/news/image-upload
        await page.setViewportSize(desktop);
        await page.goto(base + '/system/news/edit');
        await page.waitForSelector('.jodit-wysiwyg');
        assert.strictEqual(await page.getAttribute('.jodit-wysiwyg', 'aria-label'), 'News-Text', 'News editor label unchanged');
        const upload = page.waitForResponse(r => r.url().endsWith('/system/news/image-upload'));
        await page.setInputFiles('[data-news-file]', {name: 'news.png', mimeType: 'image/png', buffer: png(40, 20)});
        assert.strictEqual((await upload).status(), 200, 'News upload endpoint unchanged');
        await page.waitForFunction(() => document.querySelector('.jodit-wysiwyg img[data-news-image-id]'));
        assert.ok(await imagesLoaded(page, '.jodit-wysiwyg img[data-news-image-id]'), 'News image previewed with data-news-image-id');
        await context.close();
        console.log('budget_help_browser_test: OK');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exit(1); });
