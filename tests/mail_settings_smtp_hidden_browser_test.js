'use strict';
const assert = require('node:assert/strict');
const path = require('node:path');
const fs = require('node:fs');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
(async () => {
    const browser = await chromium.launch({headless:true,...(process.env.PLAYWRIGHT_CHANNEL?{channel:process.env.PLAYWRIGHT_CHANNEL}:{})});
    try {
        const page = await browser.newPage();
        let area='central', transport='microsoft_graph_system', access='', baseline=false;
        await page.route('**/*',route=>{
            const url=new URL(route.request().url());
            if(url.pathname==='/settings') return route.fulfill({contentType:'text/html',body:baseline?fs.readFileSync('/private/tmp/mail-settings-before-'+area+'.html','utf8'):execFileSync('php',[path.join(__dirname,'support/mail_settings_page.php'),area,transport,access],{encoding:'utf8'})});
            return route.fulfill({path:path.join(__dirname,'../public',url.pathname)});
        });
        for(area of ['central','tenant']) for(const width of [1440,390]) {
            await page.setViewportSize({width,height:900});
            let baselineExtent=null;
            const extent=()=>page.evaluate(()=>Math.max(document.documentElement.scrollWidth,document.body.scrollWidth)-innerWidth);
            if(fs.existsSync('/private/tmp/mail-settings-before-'+area+'.html')) {
                baseline=true; await page.goto('http://mail-settings.test/settings');
                await page.screenshot({path:'/private/tmp/mail-settings-before-'+area+'-'+width+'.png',fullPage:true});
                baselineExtent=await extent();
                baseline=false;
            }
            for(transport of ['microsoft_graph_system','smtp','php_mail',...(area==='tenant'?['disabled']:[])]) {
                await page.goto('http://mail-settings.test/settings');
                assert.equal(await page.locator('input[name*="smtp"],select[name*="smtp"],[name="clear_password"]').count(),0);
                assert.equal(await page.getByRole('button',{name:'SMTP-Verbindung testen'}).count(),0);
                const name=area==='central'?'offer_mail_transport':'values[transport]';
                assert.equal(await page.locator('select').filter({has:page.locator('option[value="smtp"]')}).count(),transport==='smtp'?1:0);
                assert.equal(await page.locator('[name="'+name+'"]').inputValue(),transport);
                const data=await page.locator('form').first().evaluate(form=>Object.fromEntries(new FormData(form)));
                assert.equal(data[name],transport);
                assert(!Object.keys(data).some(key=>key.includes('smtp')));
                if(transport==='microsoft_graph_system') {
                    await page.screenshot({path:'/private/tmp/mail-settings-after-'+area+'-'+width+'.png',fullPage:true});
                    const overflow=await extent();
                    console.log(area,width,'body overflow before/after:',baselineExtent,overflow);
                    if(baselineExtent!==null) assert(overflow<=baselineExtent,'SMTP removal increased existing overflow');
                }
                if(area==='central') {
                    assert.equal(await page.getByRole('button',{name:'Maileinstellungen speichern',exact:true}).count(),1);
                    assert.equal(await page.locator('[name="offer_mail_m365_client_id"]').count(),1);
                } else assert.equal(await page.locator('[name="m365_client_secret"]').count(),1);
            }
        }
        area='tenant';access='readonly';await page.reload();
        assert.equal(await page.locator('input:not([type="hidden"]):enabled,select:enabled').count(),0);
        assert.equal(await page.getByRole('button',{name:'Änderungen als Vorschau prüfen'}).count(),0);
        console.log('SMTP hidden settings browser test passed');
    } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
