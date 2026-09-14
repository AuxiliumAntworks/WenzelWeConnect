'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright');
(async () => {
    const root = path.join(__dirname, '..');
    const scriptView = fs.readFileSync(path.join(root, 'app/Views/leads/appointment-defaults-script.php'), 'utf8');
    const controller = fs.readFileSync(path.join(root, 'app/Http/Controller/LeadController.php'), 'utf8');
    const master = fs.readFileSync(path.join(root, 'app/Admin/lead_master_details.php'), 'utf8');
    assert.ok(controller.includes("render('leads/appointment-defaults-script'"), 'Create/edit integration');
    assert.ok(master.includes('appointment-defaults-script.php'), 'Master details integration');
    const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
    try {
        for (const timezoneId of ['Europe/Vienna','America/New_York']) {
            const context = await browser.newContext({timezoneId});
            const page = await context.newPage();
            const errors = []; page.on('pageerror', error => errors.push(String(error)));
            let posted;
            await page.route('**/*', route => {
                const url = new URL(route.request().url());
                if (url.pathname === '/save') {
                    posted = Object.fromEntries(new URLSearchParams(route.request().postData()));
                    return route.fulfill({contentType:'text/html',body:'Gespeichert'});
                }
                if (url.pathname === '/form') {
                    const id = url.searchParams.get('id') || '0';
                    const start = url.searchParams.get('start') || '';
                    const end = url.searchParams.get('end') || '';
                    return route.fulfill({contentType:'text/html',body:`<!doctype html><html><meta charset="utf-8"><form id="leadEditorForm" action="/save" method="post"><input type="hidden" name="id" value="${id}"><input type="datetime-local" name="start_at" value="${start}"><input type="datetime-local" name="end_at" value="${end}"><button>Speichern</button><button type="reset">Zurücksetzen</button></form><form data-lead-master-form><input name="start_at" type="datetime-local" value="2026-09-14T09:00"><input name="end_at" type="datetime-local" value="2026-09-14T11:00"></form><form id="unrelated"><input name="start_at" type="datetime-local"><input name="end_at" type="datetime-local"></form>${scriptView}</html>`});
                }
                if (url.pathname === '/assets/admin/lead-appointment-defaults.js') return route.fulfill({path:path.join(root,'public',url.pathname)});
                return route.abort();
            });
            const start = page.locator('#leadEditorForm [name=start_at]');
            const end = page.locator('#leadEditorForm [name=end_at]');
            await page.goto('http://appointment.test/form?start=2026-09-14T09:15');
            assert.equal(await end.inputValue(),'2026-09-14T10:15','New lead defaults on opening');
            for (const [from, to] of [
                ['2026-09-15T14:45','2026-09-15T15:45'],
                ['2026-12-31T23:30','2027-01-01T00:30'],
                ['2028-02-28T23:45','2028-02-29T00:45'],
                ['2026-03-29T01:30','2026-03-29T02:30'],
            ]) {
                await start.fill(from); assert.equal(await end.inputValue(),to,'Wall-clock hour default '+timezoneId);
            }
            await end.fill('2026-03-29T05:00'); await start.fill('2026-03-29T03:00');
            assert.equal(await end.inputValue(),'2026-03-29T05:00','Manual end preserved');
            await end.fill(''); await start.fill('2026-09-16T12:00');
            assert.equal(await end.inputValue(),'2026-09-16T13:00','Clearing end restores default on next start input');
            await start.fill(''); assert.equal(await end.inputValue(),'2026-09-16T13:00','Incomplete start does not produce invalid end');
            const masterStart = page.locator('[data-lead-master-form] [name=start_at]');
            const masterEnd = page.locator('[data-lead-master-form] [name=end_at]');
            await masterStart.fill('2026-09-14T10:00'); assert.equal(await masterEnd.inputValue(),'2026-09-14T11:00','Stored custom end preserved');
            await masterEnd.fill(''); await masterStart.fill('2026-09-15T08:30');
            assert.equal(await masterEnd.inputValue(),'2026-09-15T09:30','Inline master form default');
            await page.locator('#unrelated [name=start_at]').fill('2026-09-15T08:30');
            assert.equal(await page.locator('#unrelated [name=end_at]').inputValue(),'','Other forms unaffected');
            await page.getByRole('button',{name:'Zurücksetzen'}).click();
            await start.fill('2026-09-17T11:00');
            assert.equal(await end.inputValue(),'2026-09-17T12:00','Reset restores automation');
            await Promise.all([page.waitForNavigation(), page.getByRole('button',{name:'Speichern'}).click()]);
            assert.equal(posted.start_at,'2026-09-17T11:00'); assert.equal(posted.end_at,'2026-09-17T12:00','Default is submitted');
            await page.goto('http://appointment.test/form?id=31&start=2026-09-14T09:00');
            assert.equal(await end.inputValue(),'','Existing blank end unchanged on opening');
            await start.fill('2026-09-14T10:30'); assert.equal(await end.inputValue(),'2026-09-14T11:30');
            await page.goto('http://appointment.test/form?id=31&start=2026-09-14T09:00&end=2026-09-14T10:00');
            await start.fill('2026-09-18T11:15'); assert.equal(await end.inputValue(),'2026-09-18T12:15','Existing one-hour default follows start');
            assert.deepEqual(errors,[]);
            await context.close();
        }
        console.log('Lead appointment defaults: create/edit/master, manual override, reset, calendar boundaries, timezone independence and submission passed');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode=1; });
