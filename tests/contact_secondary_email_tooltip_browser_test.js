'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');

(async () => {
    const browser = await chromium.launch({headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
    const hint = 'Optional: persönliche Adresse für den eindeutigen Kontaktlink, wenn die erste Adresse gemeinsam genutzt wird.';
    try {
        for (const width of [1400, 390]) {
            const context = await browser.newContext({viewport: {width, height: 1100}, hasTouch: width === 390});
            const page = await context.newPage();
            await page.route('**/*', route => {
                const url = new URL(route.request().url());
                if (url.pathname === '/system/settings/contacts/') {
                    return route.fulfill({contentType: 'text/html; charset=utf-8', body: execFileSync('php', [path.join(__dirname, 'support/contact_settings_page.php'), 'edit=contact&hierarchy=1'])});
                }
                const file = path.join(__dirname, '../public', url.pathname);
                return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path: file}) : route.abort();
            });
            await page.goto('http://contacts.test/system/settings/contacts/');
            // The isolated fixture omits the global scripts loaded by the production layout.
            await page.addScriptTag({url: '/vendor/uikit/uikit.min.js'});
            await page.addScriptTag({url: '/vendor/uikit/uikit-icons.min.js'});
            const email = page.locator('#contactEmailSecondary');
            const area = page.locator('#contactAreaDerived');
            const department = page.locator('#contactDepartment');
            await email.fill('personal@example.test');
            const phoneBox = await page.locator('#contactPhone').boundingBox();
            const mobileBox = await page.locator('#contactMobile').boundingBox();
            const emailBox = await email.boundingBox();
            if (width === 1400) {
                assert.ok(Math.abs(phoneBox.y - mobileBox.y) < 2, 'Phone and mobile share a row');
                assert.ok(phoneBox.y > emailBox.y + emailBox.height, 'Phone starts below email row');
                assert.ok(phoneBox.x < mobileBox.x, 'Phone precedes mobile');
            } else {
                assert.ok(mobileBox.y > phoneBox.y, 'Phone and mobile stack on small screens');
            }
            assert.equal(await area.isDisabled(), true, 'Derived area is disabled');
            assert.equal(await area.inputValue(), 'Lagerlogistik');
            assert.notEqual(await area.evaluate(e => getComputedStyle(e).backgroundColor), await email.evaluate(e => getComputedStyle(e).backgroundColor), 'Disabled field has distinct styling');
            await department.selectOption('');
            assert.equal(await area.inputValue(), 'Noch nicht zugeordnet', 'Disabled display still updates');
            assert.equal(await page.locator('.wc-contact-editor-form').evaluate(f => new FormData(f).get('area_id')), '1', 'Legacy area remains submitted');
            for (const [selector, name, text] of [
                ['#contactEmailSecondary', 'Hinweis zur zweiten E-Mail-Adresse', hint],
                ['#contactAreaDerived', 'Hinweis zum Bereich der Abteilung', 'Wird über die Abteilung festgelegt.'],
            ]) {
                const input = page.locator(selector);
                const info = page.getByRole('button', {name, exact: true});
                await info.locator('svg').waitFor();
                await info.scrollIntoViewIfNeeded();
                assert.equal(await input.locator('..').locator('p.wc-field__help').count(), 0);
                const fieldBox = await input.boundingBox(), iconBox = await info.boundingBox();
                assert.ok(iconBox.y + iconBox.height <= fieldBox.y, 'Icon above field at ' + width);
                assert.ok(Math.abs(iconBox.x + iconBox.width - fieldBox.x - fieldBox.width) < 2, 'Icon aligned to right field edge at ' + width);
                assert.equal(await info.getAttribute('type'), 'button', 'Info never submits the form');
                const tooltip = page.locator('.uk-tooltip');
                for (const activate of [() => info.hover(), () => info.focus()]) {
                    await activate();
                    await tooltip.waitFor({state: 'visible'});
                    assert.equal(await tooltip.innerText(), text);
                    await department.focus();
                    await page.mouse.move(0, 0);
                    await tooltip.waitFor({state: 'hidden'});
                }
                if (width === 390) {
                    await info.tap();
                    await tooltip.waitFor({state: 'visible'});
                    assert.equal(await tooltip.innerText(), text);
                    await department.focus();
                    await page.mouse.move(0, 0);
                    await tooltip.waitFor({state: 'hidden'});
                }
            }
            assert.equal(await email.inputValue(), 'personal@example.test');
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            await context.close();
        }
        console.log('Contact field tooltips: desktop/mobile position, hover, focus, touch, disabled derived area and retained values passed');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
