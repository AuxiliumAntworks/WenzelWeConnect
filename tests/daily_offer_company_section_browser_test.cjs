'use strict';
const {chromium}=require('playwright');const assert=require('node:assert/strict');
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'});try{
 const context=await browser.newContext({viewport:{width:1440,height:1050}});const page=await context.newPage();const base='http://127.0.0.1:8846';const out=process.env.WECONNECT_COMPANY_SECTION_OUTPUT;
 await page.goto(base+'/fixture-login?actor=1');
 const url=base+'/system/offers/blocks/?edit=3&pdf_template=12';await page.goto(url);
 const field=page.locator('#pdf-company-section-12'),panel=page.locator('#block-pdf-panel-12');
 await field.waitFor();if(await field.inputValue()!=='0'){await field.selectOption('0');await panel.getByRole('button',{name:'Vorlageneinstellung speichern'}).click();await panel.locator('[role=status]').filter({hasText:'gespeichert'}).waitFor();await page.reload();}assert.equal(await field.inputValue(),'0');
 for(const width of [1440,390,320]){await page.setViewportSize({width,height:1050});await panel.scrollIntoViewIfNeeded();
 assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'overflow');
 assert.equal(await page.locator('.wc-page-header__back').count(),1);
 assert.ok((await field.boundingBox()).height>=44);
 if(out){await page.screenshot({path:out+'/settings-'+width+'.png',fullPage:true});await panel.screenshot({path:out+'/panel-'+width+'.png'});}}
 await field.selectOption('1');await panel.getByRole('button',{name:'Vorlageneinstellung speichern'}).click();await panel.locator('[role=status]').filter({hasText:'gespeichert'}).waitFor();
 await page.reload();assert.equal(await field.inputValue(),'1');
 const other=await page.context().newPage();await other.goto(url);
 await field.selectOption('0');await panel.getByRole('button',{name:'Vorlageneinstellung speichern'}).click();await panel.locator('[role=status]').filter({hasText:'gespeichert'}).waitFor();
 await other.locator('#pdf-company-section-12').selectOption('0');await other.locator('#block-pdf-panel-12 button[type=submit]').click();await other.locator('#block-pdf-panel-12 [role=status]').filter({hasText:'inzwischen geändert'}).waitFor();
 if(out)await other.screenshot({path:out+'/conflict.png',fullPage:true});
 await page.reload();assert.equal(await field.inputValue(),'0');
 await page.getByRole('tab',{name:'Jahresofferte',exact:true}).click();assert.equal(await page.locator('#pdf-company-section-11').inputValue(),'1');
 await page.getByRole('tab',{name:'Grunddaten',exact:true}).click();assert.equal(await page.locator('form input[name=action][value=save_block]').count(),1);
 console.log('PASS: full contact settings at 1440/390/320px, header back action, field size, real HTTP save/reload, stale revision, annual visibility and preserved base form.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1)});
