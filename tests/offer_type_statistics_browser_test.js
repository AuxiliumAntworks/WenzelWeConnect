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
            if (url.pathname === '/system/offers/statistik' || url.pathname === '/system/offers/statistik/angebote') {
                if (url.pathname.endsWith('/angebote')) { url.searchParams.set('detail_page','1'); }
                return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[path.join(__dirname,'support/offer_type_statistics_page.php'),url.searchParams.toString()])});
            }
            const file = path.join(__dirname,'../public',url.pathname);
            return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path:file}) : route.abort();
        });
        async function selectCustomer(id) {
            const label=await page.locator('#ots-customer_id option[value="'+id+'"]').innerText();
            await page.locator('#ots-customer_id-search').fill(label);
            await page.locator('.wc-company-picker__result').filter({hasText:label}).click();
        }
        await page.goto('http://offer-types.test/system/offers/statistik');
        assert.equal(await page.locator('[data-offer-type-total]').innerText(),'10');
        assert.equal(await page.locator('.ots-line circle').count(),6);
        assert.equal(await page.locator('.ots-customers tbody tr').count(),3);
        assert.deepEqual(await page.locator('[data-offer-customer="1"] td').allTextContents(),['6','3','2','1','0','1']);
        assert.deepEqual(await page.locator('.ots-customers tfoot td').allTextContents(),['10','3','2','2','1','3']);
        assert.equal(await page.getByRole('region',{name:'Kennzahlen je Kategorie',exact:true}).locator('.ots-column-label').count(),11);
        assert(await page.locator('.ots-column-label').evaluateAll(labels => labels.every(label => getComputedStyle(label).writingMode === 'vertical-rl' && getComputedStyle(label).whiteSpace === 'nowrap')), 'Category metric headings are vertical and unbroken');
        assert(await page.locator('.ots-column-label').evaluateAll(labels => labels.every(label => label.tabIndex === 0 && label.title === label.textContent.trim() && label.hasAttribute('uk-tooltip'))), 'Every rotated heading has an accessible tooltip');
        await page.addScriptTag({url:'http://offer-types.test/vendor/uikit/uikit.min.js'});
        const heading = page.getByRole('region',{name:'Kennzahlen je Kategorie',exact:true}).locator('.ots-column-label').first();
        await heading.hover();
        await page.locator('.uk-tooltip.uk-active').waitFor({state:'visible'});
        assert.equal(await page.locator('.uk-tooltip.uk-active').innerText(), 'Erstellt');
        assert.equal(await page.locator('.uk-tooltip.uk-active').evaluate(el => getComputedStyle(el).writingMode), 'horizontal-tb');
        await page.mouse.move(0,0);
        await heading.focus();
        await page.locator('.uk-tooltip.uk-active').waitFor({state:'visible'});
        assert.equal(await page.locator('.uk-tooltip.uk-active').innerText(), 'Erstellt');
        await page.keyboard.press('Escape');
        await page.locator('.uk-tooltip.uk-active').waitFor({state:'hidden'});
        await heading.evaluate(el => el.blur());
        for (const width of [1440,900,390]) {
            await page.setViewportSize({width,height:1000});
            await page.screenshot({path:'/private/tmp/offer-types-'+width+'.png',fullPage:true});
            const overflow = await page.evaluate(() => [...document.querySelectorAll('body *')].filter(el => el.getBoundingClientRect().right > innerWidth + 1 && !el.closest('.ots-table,.ots-line-scroll')).map(el => [el.tagName,el.className,el.getBoundingClientRect().right]));
            assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),'No page overflow at '+width+': '+JSON.stringify(overflow));
            assert(await page.locator('.ots-donut').isVisible());
            assert(await page.locator('.ots-table th').evaluateAll(cells => cells.every(cell => cell.scrollWidth <= cell.clientWidth + 1)), 'Table headings fit their cells at '+width);
            await page.screenshot({path:'/private/tmp/offer-types-'+width+'.png',fullPage:true});
        }
        const seaCount = page.getByRole('link',{name:'Seefracht · Erstellt: 2 Angebote anzeigen',exact:true});
        await Promise.all([page.waitForNavigation(), seaCount.click()]);
        assert.equal(await page.locator('[data-offer-detail-total]').innerText(),'2');
        assert.deepEqual(await page.locator('[data-detail-offer]').evaluateAll(rows => rows.map(row => row.dataset.detailOffer)),['7','1']);
        assert.equal(await page.locator('[data-detail-offer="1"] a').getAttribute('href'),'/system/offers/show?id=1');
        assert(await page.getByRole('columnheader',{name:'Gültig bis',exact:true}).isVisible());
        assert((await page.locator('[data-detail-offer="1"]').innerText()).includes('31.12.2026'));
        assert.equal(await page.locator('[data-detail-offer="7"] td').nth(2).innerText(),'–');
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),'Detail list fits mobile viewport');
        await Promise.all([page.waitForNavigation(), page.getByRole('link',{name:'Zurück zur Auswertung',exact:true}).click()]);
        await Promise.all([page.waitForNavigation(), page.getByRole('link',{name:'Intermodal · Storniert: 1 Angebote anzeigen',exact:true}).click()]);
        assert.equal(await page.locator('[data-detail-offer]').getAttribute('data-detail-offer'),'5');
        await Promise.all([page.waitForNavigation(), page.getByRole('link',{name:'Zurück zur Auswertung',exact:true}).click()]);
        await page.locator('#ots-created_by').selectOption('2');
        await Promise.all([page.waitForNavigation(), page.getByRole('button',{name:'Auswerten',exact:true}).click()]);
        assert.equal(await page.locator('[data-offer-type-total]').innerText(),'3');
        assert.equal(await page.locator('.ots-customers tbody tr').count(),1);
        assert.equal(await page.locator('.ots-customers tbody tr').getAttribute('data-offer-customer'),'2');
        assert.equal(await page.locator('#ots-created_by').inputValue(),'2');
        await selectCustomer('1');
        await Promise.all([page.waitForNavigation(), page.getByRole('button',{name:'Auswerten',exact:true}).click()]);
        assert(await page.getByText('Keine Angebote im gewählten Zeitraum.').isVisible());
        await page.goto('http://offer-types.test/system/offers/statistik');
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
        await selectCustomer('2');
        const year = Number(new Intl.DateTimeFormat('en', {year:'numeric',timeZone:'Europe/Vienna'}).format(new Date()));
        const presets = [
            ['previous_year', year-1, '01-01', '12-31'], ['current_year', year, '01-01', '12-31'],
            ['q1', year, '01-01', '03-31'], ['q2', year, '01-01', '06-30'],
            ['q3', year, '01-01', '09-30'], ['q4', year, '01-01', '12-31'],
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
            ['q1',year-1,'01-01','12-31'],
            ['current_year',year,'01-01','12-31'],
            ['previous_year',year-1,'01-01','12-31'],
            ['h1',year-1,'01-01','06-30'],
            ['full_year',year-1,'01-01','12-31'],
        ]) {
            await Promise.all([page.waitForNavigation(), page.locator('.ots-presets button[value="'+preset+'"]').click()]);
            assert.equal(await page.locator('#ots-from').inputValue(),rangeYear+'-'+from);
            assert.equal(await page.locator('#ots-to').inputValue(),rangeYear+'-'+to);
            assert.equal(await page.locator('.ots-presets[aria-label="Jahr-Vorauswahl"] button[aria-pressed="true"]').count(),1);
            assert.equal(await page.locator('#ots-created_by').inputValue(),'2');
            assert.equal(await page.locator('#ots-customer_id').inputValue(),'2');
            assert.equal(await page.locator('.ots-line text[y="280"]').first().textContent(),'01.'+rangeYear);
        }
        await page.goto('http://offer-types.test/system/offers/statistik?from=2026-01-01&to=2026-12-31&period=year');
        await page.locator('#ots-created_by').selectOption(['1','2']);
        for (const quarter of ['q1','q3']) {
            await Promise.all([page.waitForNavigation(), page.locator('.ots-presets button[value="'+quarter+'"]').click()]);
        }
        assert.equal(await page.locator('[data-offer-type-total]').innerText(),'10','Q2 offer excluded between Q1 and Q3');
        assert.deepEqual(await page.locator('#ots-created_by').evaluate(el => Array.from(el.selectedOptions, o => o.value).sort()),['1','2']);
        assert.deepEqual(await page.locator('input[name="quarters[]"]').evaluateAll(inputs => inputs.map(input => input.value)),['1','3']);
        assert.equal(await page.locator('.ots-presets button[value="q1"]').getAttribute('aria-pressed'),'true');
        assert.equal(await page.locator('.ots-presets button[value="q3"]').getAttribute('aria-pressed'),'true');
        await page.locator('#ots-compare').selectOption('previous_year');
        await Promise.all([page.waitForNavigation(), page.getByRole('button',{name:'Auswerten',exact:true}).click()]);
        assert(await page.getByText('B: Q1 + Q3 / 2025',{exact:true}).isVisible());
        await page.locator('#ots-created_by').selectOption(['2']);
        await Promise.all([page.waitForNavigation(), page.getByRole('button',{name:'Auswerten',exact:true}).click()]);
        assert.equal(await page.locator('[data-offer-type-total]').innerText(),'3');
        await page.locator('#ots-created_by').selectOption([]);
        await Promise.all([page.waitForNavigation(), page.getByRole('button',{name:'Auswerten',exact:true}).click()]);
        assert.equal(await page.locator('[data-offer-type-total]').innerText(),'10');
        await Promise.all([page.waitForNavigation(), page.locator('.ots-presets button[value="q1"]').click()]);
        assert.deepEqual(await page.locator('input[name="quarters[]"]').evaluateAll(inputs => inputs.map(input => input.value)),['3']);
        await page.goto('http://offer-types.test/system/offers/statistik?from=2026-01-01&to=2026-03-31');
        await page.locator('#ots-compare').selectOption('previous_year');
        await Promise.all([page.waitForNavigation(), page.getByRole('button',{name:'Auswerten',exact:true}).click()]);
        assert(await page.locator('[data-offer-comparison]').isVisible());
        assert(await page.locator('[data-offer-comparison] .ots-column-label').evaluateAll(labels => labels.length === 6 && labels.every(label => label.tabIndex === 0 && label.title === label.textContent.trim() && label.hasAttribute('uk-tooltip'))), 'Comparison headings have tooltips');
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
        await page.goto('http://offer-types.test/system/offers/statistik?from=broken');
        assert(await page.getByRole('alert').isVisible());
        assert.equal(await page.locator('[data-offer-type-total]').count(),0);
        assert.deepEqual(errors,[]);
        console.log('offer type statistics browser tests passed');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exit(1); });
