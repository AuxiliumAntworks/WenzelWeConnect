'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {execFileSync}=require('node:child_process');const {chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL||undefined});
try{const page=await browser.newPage();await page.route('**/*',route=>{const url=new URL(route.request().url());
if(url.pathname==='/')return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/tender_detail_page.php'),url.search.slice(1)],{encoding:'utf8'})});
const asset=path.resolve(__dirname,'../public',url.pathname.slice(1));return fs.existsSync(asset)&&fs.statSync(asset).isFile()?route.fulfill({path:asset}):route.fulfill({status:404,body:''});});
for(const width of [1440,390]){await page.setViewportSize({width,height:1000});await page.goto('http://upload.test/?guided=1&step=2');
const form=page.locator('form[data-tender-document-upload]');await form.waitFor();assert.match(await form.innerText(),/Bis 64 MiB je Datei/);
assert.equal(await page.locator('.wc-page-header .wc-page-header__back').count(),1);
await form.locator('input[type=file]').setInputFiles({name:'Ausschreibungsunterlagen_mit_langem_Dateinamen.pdf',mimeType:'application/pdf',buffer:Buffer.from('%PDF-1.4\nSynthetic')});
console.log(width,await form.evaluate(e=>({width:e.clientWidth,scroll:e.scrollWidth})));await page.screenshot({path:'/private/tmp/weconnect-tender-64mb-20261008/guide-'+width+'.png',fullPage:true});}
console.log('64 MiB hint, file selection, header return: 1440/390 px passed.');}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1)});
