'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');

(async () => {
    const browser = await chromium.launch({headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
    try {
        for (const width of [1400, 390]) {
            const page = await browser.newPage({viewport: {width, height: 1100}});
            const errors = [];
            let posted = '';
            page.on('pageerror', error => errors.push(error.message));
            await page.route('**/*', route => {
                const request = route.request(), url = new URL(request.url());
                if (request.method() === 'POST') {
                    posted = request.postData();
                    return route.fulfill({contentType: 'text/html', body: 'Gespeichert'});
                }
                if (url.pathname === '/system/settings/contacts/') {
                    const html = execFileSync('php', [path.join(__dirname, 'support/contact_settings_page.php'), url.search.slice(1)]).toString();
                    return route.fulfill({contentType: 'text/html; charset=utf-8', body: html.replace('</body>', '<script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body>')});
                }
                const file = path.join(__dirname, '../public', url.pathname);
                return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path: file}) : route.abort();
            });
            const url = 'http://contacts.test/system/settings/contacts/?edit=contact&hierarchy=1#contact-editor';
            await page.goto(url);
            const editor = page.locator('#contact-editor'), pdf = page.locator('#contact-pdf-settings');
            const form = page.locator('.wc-contact-editor-form');
            const open = selector => page.locator(selector).evaluate(e => e.open);
            assert.equal(await open('#contact-editor'), true);
            assert.equal(await open('#contact-list'), false);
            assert.equal(await open('#contact-pdf-settings'), false);
            const initialData = await form.evaluate(f => [...new FormData(f)].filter(([, value]) => typeof value === 'string'));
            for (const id of ['contact-editor', 'contact-pdf-settings', 'contact-responsibilities', 'contact-list']) {
                const details = page.locator('#' + id), summary = details.locator(':scope > summary');
                assert.equal(await details.getAttribute('class').then(c => c.includes('wc-accordion')), true);
                await summary.locator('.wc-accordion__chevron svg').waitFor();
                const before = await open('#' + id);
                await summary.locator('.wc-accordion__chevron svg').click();
                assert.equal(await open('#' + id), !before, 'Chevron toggles once: ' + id);
                await summary.focus();
                await page.keyboard.press('Enter');
                assert.equal(await open('#' + id), before, 'Enter toggles: ' + id);
                await page.keyboard.press('Space');
                assert.equal(await open('#' + id), !before, 'Space toggles: ' + id);
                if (!await open('#' + id)) await summary.click();
                const style = await summary.evaluate(e => ({display: getComputedStyle(e).display, padding: parseFloat(getComputedStyle(e).paddingLeft)}));
                assert.equal(style.display, 'grid');
                assert.ok(style.padding > 0, 'Shared accordion padding');
            }
            assert.deepEqual(await form.evaluate(f => [...new FormData(f)].filter(([, value]) => typeof value === 'string')), initialData, 'Toggling preserves form fields');
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, 'No overflow at ' + width);
            await page.screenshot({path: '/private/tmp/contact-accordion-' + width + '.png', fullPage: true});
            await form.locator('[name="first_name"]').fill('Accordion-Test');
            await form.locator('[name="signature_height_mm"]').fill('60');
            await pdf.locator(':scope > summary').click();
            await form.getByRole('button', {name: 'Ansprechpartner speichern', exact: true}).click();
            assert.equal(await open('#contact-pdf-settings'), true, 'Validation reveals invalid folded input');
            assert.equal(posted, '', 'Invalid form is not submitted');
            await form.locator('[name="signature_height_mm"]').fill('12');
            await pdf.locator(':scope > summary').click();
            await form.getByRole('link', {name: 'Zur Ansprechpartnerliste', exact: true}).click();
            assert.equal(await open('#contact-list'), true, 'List anchor opens accordion');
            await Promise.all([page.waitForNavigation(), form.getByRole('button', {name: 'Ansprechpartner speichern', exact: true}).click()]);
            assert.match(posted, /name="first_name"\r\n\r\nAccordion-Test\r\n/);
            assert.match(posted, /name="signature_height_mm"\r\n\r\n12\r\n/);
            for (const suffix of ['?edit=contact&hierarchy=1#contact-responsibilities', '?edit=contact#contact-responsibilities', '?edit=contact#contactSignatureHeight']) {
                await page.goto('http://contacts.test/system/settings/contacts/' + suffix);
                assert.equal(await page.locator('#' + suffix.split('#')[1]).isVisible(), true, 'Deep link visible: ' + suffix);
                if (suffix.endsWith('contactSignatureHeight')) assert.equal(await pdf.evaluate(e => e.open), true);
                else assert.equal(await open('#contact-responsibilities'), true);
            }
            await page.goto('http://contacts.test/system/settings/contacts/');
            assert.equal(await editor.evaluate(e => e.open), false, 'List view starts with closed editor');
            assert.equal(await open('#contact-list'), true);
            assert.deepEqual(errors, [], 'No JavaScript errors');
            await page.close();
        }
        console.log('Contact accordions: shared layout, desktop/mobile, mouse, keyboard, anchors, validation and submission passed');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
