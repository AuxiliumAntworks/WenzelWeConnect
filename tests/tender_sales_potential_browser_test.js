'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
 try {
  const page=await browser.newPage();
  await page.route('**/*',route=>{
   const url=new URL(route.request().url());
   if(url.pathname==='/system/tenders/sales-potential')return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[path.join(__dirname,'support/tender_sales_potential_page.php'),route.request().postData()||''])});
   const file=path.join(__dirname,'../public',url.pathname);
   return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  await page.goto('http://tenders.test/system/tenders/sales-potential?id=1');
  await page.getByLabel('Erwarteter Umsatz (EUR)').fill('25000');
  await page.getByLabel('Zeitraum',{exact:true}).selectOption('month');
  await page.getByLabel('Abschlusswahrscheinlichkeit').selectOption('75');
  assert.equal(await page.getByLabel('Erwarteter Umsatz (EUR)').inputValue(),'25.000');
  await Promise.all([page.waitForNavigation(),page.getByRole('button',{name:'Umsatzplanung speichern'}).click()]);
  assert.equal(await page.getByLabel('Erwarteter Umsatz (EUR)').inputValue(),'25.000,00');
  assert.equal(await page.getByLabel('Abschlusswahrscheinlichkeit').inputValue(),'75');
  assert.equal(await page.getByLabel('Zeitraum',{exact:true}).inputValue(),'month');
  assert.equal(await page.locator('[name="status_code"]').count(),0,'No status editing on planning form');
  await page.setViewportSize({width:390,height:844});
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
  await page.screenshot({path:'/tmp/weconnect-tender-sales-form.png'});
  console.log('Tender planning browser: formatted EUR, period/probability save and mobile passed.');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
