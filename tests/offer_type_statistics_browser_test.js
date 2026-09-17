const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('playwright');
(async () => {
    const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
    try {
        const page = await browser.newPage({viewport:{width:1440,height:1000}});
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.route('**/*', route => {
            const url = new URL(route.request().url());
            if (url.pathname === '/admin/offers/statistik') {
                return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[path.join(__dirname,'support/offer_type_statistics_page.php'),url.searchParams.toString()])});
            }
            const file = path.join(__dirname,'../public',url.pathname);
            return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path:file}) : route.abort();
        });
        await page.goto('http://offer-types.test/admin/offers/statistik');
        assert.equal(await page.locator('[data-offer-type-total]').innerText(),'10');
        assert.equal(await page.locator('.ots-line circle').count(),6);
        assert.equal(await page.locator('.ots-column-label').count(),11);
        assert(await page.locator('.ots-column-label').evaluateAll(labels => labels.every(label => getComputedStyle(label).writingMode === 'vertical-rl' && getComputedStyle(label).whiteSpace === 'nowrap')), 'Category metric headings are vertical and unbroken');
        for (const width of [1440,900,390]) {
            await page.setViewportSize({width,height:1000});
            await page.screenshot({path:'/private/tmp/offer-types-'+width+'.png',fullPage:true});
            const overflow = await page.evaluate(() => [...document.querySelectorAll('body *')].filter(el => el.getBoundingClientRect().right > innerWidth + 1 && !el.closest('.ots-table,.ots-line-scroll')).map(el => [el.tagName,el.className,el.getBoundingClientRect().right]));
            assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),'No page overflow at '+width+': '+JSON.stringify(overflow));
            assert(await page.locator('.ots-donut').isVisible());
            assert(await page.locator('.ots-table th').evaluateAll(cells => cells.every(cell => cell.scrollWidth <= cell.clientWidth + 1)), 'Table headings fit their cells at '+width);
            await page.screenshot({path:'/private/tmp/offer-types-'+width+'.png',fullPage:true});
        }
        await page.locator('#ots-created_by').selectOption('2');
        await Promise.all([page.waitForNavigation(), page.getByRole('button',{name:'Auswerten',exact:true}).click()]);
        assert.equal(await page.locator('[data-offer-type-total]').innerText(),'3');
        assert.equal(await page.locator('#ots-created_by').inputValue(),'2');
        await page.locator('#ots-customer_id').selectOption('1');
        await Promise.all([page.waitForNavigation(), page.getByRole('button',{name:'Auswerten',exact:true}).click()]);
        assert(await page.getByText('Keine Angebote im gewählten Zeitraum.').isVisible());
        await page.goto('http://offer-types.test/admin/offers/statistik');
        await page.locator('#ots-period').selectOption('month');
        await page.locator('#ots-from').fill('2026-03-15');
        await page.locator('#ots-to').fill('2020-01-01');
        await Promise.all([page.waitForNavigation(), page.getByRole('button',{name:'Auswerten',exact:true}).click()]);
        assert.equal(await page.locator('#ots-from').inputValue(),'2026-03-01');
        assert.equal(await page.locator('#ots-to').inputValue(),'2026-03-31');
        assert.equal(await page.locator('[data-offer-type-total]').innerText(),'5');
        assert.equal(await page.locator('.ots-line text[y="280"]').count(),12);
        assert.equal(await page.locator('.ots-line text[y="280"]').first().textContent(),'01.2026');
        assert.equal(await page.locator('.ots-line text[y="280"]').last().textContent(),'12.2026');
        assert.equal(await page.locator('.ots-line circle').count(),6, 'Month filter retains full-year trend data');
        await page.getByText('Monatswerte und beide Quoten anzeigen').click();
        assert(await page.getByRole('region',{name:'Monatliche Quoten',exact:true}).isVisible());
        await page.locator('#ots-created_by').selectOption('2');
        await page.locator('#ots-customer_id').selectOption('2');
        const year = Number(new Intl.DateTimeFormat('en', {year:'numeric',timeZone:'Europe/Vienna'}).format(new Date()));
        const presets = [
            ['previous_year', year-1, '01-01', '12-31'], ['current_year', year, '01-01', '12-31'],
            ['q1', year, '01-01', '03-31'], ['q2', year, '04-01', '06-30'],
            ['q3', year, '07-01', '09-30'], ['q4', year, '10-01', '12-31'],
            ['h1', year, '01-01', '06-30'], ['h2', year, '07-01', '12-31'],
        ];
        assert.equal(await page.locator('.ots-presets button').count(),9);
        for (const [preset, rangeYear, from, to] of presets) {
            await Promise.all([page.waitForNavigation(), page.locator('.ots-presets button[value="'+preset+'"]').click()]);
            assert.equal(await page.locator('#ots-from').inputValue(),rangeYear+'-'+from);
            assert.equal(await page.locator('#ots-to').inputValue(),rangeYear+'-'+to);
            assert.equal(await page.locator('#ots-created_by').inputValue(),'2');
            assert.equal(await page.locator('#ots-customer_id').inputValue(),'2');
            assert.equal(await page.locator('.ots-presets button[value="'+preset+'"]').getAttribute('aria-pressed'),'true');
            assert.equal(await page.locator('.ots-line text[y="280"]').count(),12);
        }
        for (const [preset, rangeYear, from, to] of [
            ['previous_year',year-1,'07-01','12-31'],
            ['q1',year-1,'01-01','03-31'],
            ['current_year',year,'01-01','03-31'],
            ['previous_year',year-1,'01-01','03-31'],
            ['h1',year-1,'01-01','06-30'],
            ['full_year',year-1,'01-01','12-31'],
        ]) {
            await Promise.all([page.waitForNavigation(), page.locator('.ots-presets button[value="'+preset+'"]').click()]);
            assert.equal(await page.locator('#ots-from').inputValue(),rangeYear+'-'+from);
            assert.equal(await page.locator('#ots-to').inputValue(),rangeYear+'-'+to);
            assert.equal(await page.locator('.ots-presets button[aria-pressed="true"]').count(),2);
            assert.equal(await page.locator('#ots-created_by').inputValue(),'2');
            assert.equal(await page.locator('#ots-customer_id').inputValue(),'2');
            assert.equal(await page.locator('.ots-line text[y="280"]').first().textContent(),'01.'+rangeYear);
        }
        await page.goto('http://offer-types.test/admin/offers/statistik?from=2026-01-01&to=2026-03-31');
        await page.locator('#ots-compare').selectOption('previous_year');
        await Promise.all([page.waitForNavigation(), page.getByRole('button',{name:'Auswerten',exact:true}).click()]);
        assert(await page.locator('[data-offer-comparison]').isVisible());
        assert.equal(await page.locator('#ots-compare-from').inputValue(),'2025-01-01');
        assert.equal(await page.locator('#ots-compare-to').inputValue(),'2025-03-31');
        assert.deepEqual(await page.locator('[data-comparison-category="overall"] td').allTextContents(),['10','0','+10','40,0 %','–','–']);
        await page.locator('#ots-compare').selectOption('custom');
        await page.locator('#ots-compare-from').fill('2026-01-01');
        await page.locator('#ots-compare-to').fill('2026-01-31');
        await Promise.all([page.waitForNavigation(), page.getByRole('button',{name:'Auswerten',exact:true}).click()]);
        assert.deepEqual((await page.locator('[data-comparison-category="overall"] td').allTextContents()).slice(0,3),['10','4','+6']);
        await page.locator('.ots-comparison details').first().locator('summary').click();
        assert(await page.locator('.ots-comparison-details').first().isVisible());
        for (const width of [1440,390]) {
            await page.setViewportSize({width,height:1000});
            assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),'Comparison fits viewport '+width);
            await page.screenshot({path:'/private/tmp/offer-comparison-'+width+'.png',fullPage:true});
        }
        await page.locator('#ots-compare').selectOption('none');
        await Promise.all([page.waitForNavigation(), page.getByRole('button',{name:'Auswerten',exact:true}).click()]);
        assert.equal(await page.locator('[data-offer-comparison]').count(),0);
        await page.goto('http://offer-types.test/admin/offers/statistik?from=broken');
        assert(await page.getByRole('alert').isVisible());
        assert.equal(await page.locator('[data-offer-type-total]').count(),0);
        assert.deepEqual(errors,[]);
        console.log('offer type statistics browser tests passed');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exit(1); });
