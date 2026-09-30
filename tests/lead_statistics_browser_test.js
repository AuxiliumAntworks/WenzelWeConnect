'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
const root=path.join(__dirname,'..');
(async()=>{
    const pages={};
    for(const scenario of ['populated','empty','error','tenant','dense']) pages[scenario]=execFileSync('php',[path.join(__dirname,'support/lead_statistics_page.php'),scenario],{encoding:'utf8'});
    const browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL||'chrome'});
    try {
        const page=await browser.newPage();
        const errors=[];
        page.on('pageerror',error=>errors.push(error.message));
        await page.route('**/*',route=>{
            const url=new URL(route.request().url());
            if(url.pathname==='/system/leads/statistics/companies') {
                const body=execFileSync('php',['-r','parse_str($argv[1],$_GET); $_SERVER["REQUEST_URI"]="/system/leads/statistics/companies"; require $argv[2];',url.search.slice(1),path.join(__dirname,'support/lead_statistics_page.php')],{encoding:'utf8'});
                return route.fulfill({contentType:'text/html; charset=utf-8',body});
            }
            if(pages[url.pathname.slice(1)]) return route.fulfill({contentType:'text/html; charset=utf-8',body:pages[url.pathname.slice(1)]});
            const file=path.join(root,'public',url.pathname);
            return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
        });
        for(const width of [1440,1200,960,800,390,320]) {
            await page.setViewportSize({width,height:1000});
            for(const scenario of Object.keys(pages)) {
                await page.goto('http://lead-statistics.test/'+scenario);
                assert.equal(await page.locator('h1').count(),1);
                assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true,`Page overflow ${width}/${scenario}`);
                assert.equal(await page.locator('input,button,a,.wc-table-wrap').evaluateAll(elements=>elements.every(el=>el.scrollWidth<=el.clientWidth+1)),true,`Element overflow ${width}/${scenario}`);
                assert.equal(await page.locator('script:not([src])').count(),0,'Names must be escaped');
                assert.equal(await page.locator('a[href*="statistics/companies"]:visible').evaluateAll(links=>links.every(link=>{
                    const rect=link.getBoundingClientRect();
                    return rect.width>=44&&rect.height>=44&&getComputedStyle(link).boxShadow==='none';
                })),true,`Flat count links retain click targets ${width}/${scenario}`);
                if(width>=1200) assert.equal(await page.locator('input[type=date]').evaluateAll(fields=>Math.abs(fields[0].getBoundingClientRect().width-fields[1].getBoundingClientRect().width)<1),true,'Equal date field widths');
                assert.equal(await page.getByRole('link',{name:'Zur Leadübersicht'}).getAttribute('href'),'/system/leads'+(scenario==='tenant'?'?tenant=7':''));
                if(scenario==='empty') assert.equal(await page.getByText('Keine Leads im Zeitraum',{exact:true}).count(),1);
                if(scenario==='error') { assert.equal(await page.getByText('Zeitraum prüfen',{exact:true}).count(),1); assert.equal(await page.locator('table').count(),0); }
                if(scenario==='populated'||scenario==='tenant') {
                    assert.equal(await page.getByText('7 Leads gesamt',{exact:true}).count(),1);
                    assert.equal(await page.locator('table').count(),4);
                }
                if(scenario==='populated') {
                    assert.equal(await page.locator('table:visible').count(),width>=1200?2:(width>=960?3:2));
                    assert.equal(await page.getByRole('list',{name:'Lead-Arten',exact:true}).isVisible(),width<960);
                    if(width>=960) assert.equal(await page.locator('th').evaluateAll(cells=>cells.every(cell=>getComputedStyle(cell).textAlign===(cell.textContent==='Lead-Art'||cell.textContent==='Mitarbeiter'?'left':'right'))),true,'Headings align with values');
                }
                if(scenario==='populated') {
                    const matrix=page.locator('table[aria-labelledby=lead-statistics-employees]');
                    assert.equal(await matrix.locator('thead th').count(),9);
                    assert.deepEqual(await matrix.locator('tbody tr').first().locator('td').allTextContents(),['Mustermitarbeiterin mit einem sehr langen Doppelnamen <script>unerlaubt</script>','4','0','0','0','0','0','1','5']);
                    assert.deepEqual(await matrix.locator('tfoot td').allTextContents(),['Gesamt','4','2','0','0','0','0','1','7']);
                }
                if(scenario==='tenant') assert.equal(await page.locator('[name=tenant]').inputValue(),'7');
                if(scenario==='populated'&&[1440,390].includes(width)) await page.screenshot({path:`/private/tmp/lead-statistics-${width}.png`,fullPage:true});
            }
        }
        for(const width of [1440,390,320]) {
            await page.setViewportSize({width,height:1000});
            await page.goto('http://lead-statistics.test/tenant');
            await page.locator('a[href*="employee=1&type=phone"]:visible').click();
            assert.equal(await page.getByText('2 Unternehmen · 4 Leads',{exact:true}).count(),1);
            assert.equal(await page.locator('tbody tr').count(),2);
            assert.equal(await page.locator('tbody tr').first().locator('td').nth(1).textContent(),'3');
            assert.equal(await page.getByRole('link',{name:'Zur Auswertung',exact:true}).getAttribute('href'),'/system/leads/statistics?from=2026-09-01&to=2026-09-30&tenant=7');
            assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true);
            assert.equal(await page.locator('tbody tr[data-row-link]').count(),2);
            await page.goto('http://lead-statistics.test/tenant');
            await page.locator('a[href*="employee=1&type=mail"]:visible').click();
            assert.equal(await page.getByText('Keine Unternehmen gefunden',{exact:true}).count(),1);
            assert.equal(await page.getByText('Muster, Anna · Mail',{exact:true}).count(),1);
        }
        await page.goto('http://lead-statistics.test/tenant');
        await page.getByLabel('Von',{exact:true}).fill('2026-08-01');
        await page.getByLabel('Bis einschließlich').fill('2026-08-31');
        await page.getByRole('button',{name:'Auswerten'}).focus();
        assert.equal(await page.evaluate(()=>document.activeElement.textContent.trim()),'Auswerten');
        const request=page.waitForRequest(req=>new URL(req.url()).pathname==='/system/leads/statistics');
        await page.keyboard.press('Enter');
        const sent=new URL((await request).url());
        assert.equal(sent.searchParams.get('from'),'2026-08-01');
        assert.equal(sent.searchParams.get('to'),'2026-08-31');
        assert.equal(sent.searchParams.get('tenant'),'7');
        assert.deepEqual(errors,[]);
        console.log('Lead statistics browser: desktop/mobile, long names, empty/error/tenant states, keyboard and date submission passed.');
    } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
