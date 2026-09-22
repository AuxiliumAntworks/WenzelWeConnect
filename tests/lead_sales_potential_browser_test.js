'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});try{
 const page=await browser.newPage({viewport:{width:1200,height:850}});let saved;
 const fixture=path.join(__dirname,'support/lead_sales_potential_page.php');
 await page.route('**/*',route=>{
  const url=new URL(route.request().url());
  if(url.pathname==='/save'){saved=JSON.parse(execFileSync('php',[fixture,'normalize'],{input:route.request().postData()}));return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[fixture,JSON.stringify(saved)])});}
  if(url.pathname==='/lead')return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[fixture])});
  const file=path.join(__dirname,'../public',url.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
 });
 await page.goto('http://lead.test/lead');
 assert.equal(await page.getByLabel('Zeitraum',{exact:true}).inputValue(),'year');
 const amount=page.getByLabel('Erwarteter Umsatz (EUR)',{exact:true});
 await amount.focus(); await amount.pressSequentially('123456789');
 assert.equal(await amount.inputValue(),'123.456.789','Thousands separators appear while typing');
 await amount.pressSequentially(',5'); await amount.blur();
 assert.equal(await amount.inputValue(),'123.456.789,50','Two decimal places on blur');
 await amount.fill('1234'); await amount.evaluate(el=>el.setSelectionRange(2,2)); await amount.press('Backspace');
 assert.equal(await amount.inputValue(),'234','Deleting across grouping separator deletes adjacent digit');
 await amount.fill('12345'); await amount.evaluate(el=>el.setSelectionRange(1,1)); await amount.pressSequentially('9');
 assert.equal(await amount.inputValue(),'192.345','Editing in the middle keeps digit order');
 assert.equal(await amount.evaluate(el=>el.selectionStart),2,'Caret stays next to inserted digit');
 await amount.fill(''); await amount.pressSequentially('25000.5'); await amount.blur();
 assert.equal(await amount.inputValue(),'25.000,50','Decimal point key treated as decimal comma');
 for(const pasted of ['1234567.89','1.234.567,89','1,234,567.89']){
  await amount.evaluate(el=>el.select()); await amount.evaluate((el,text)=>{const data=new DataTransfer();data.setData('text/plain',text);el.dispatchEvent(new ClipboardEvent('paste',{clipboardData:data,bubbles:true,cancelable:true}));},pasted);
  assert.equal(await amount.inputValue(),'1.234.567,89','Pasted amount '+pasted);
 }
 await amount.fill('9999999999999,99'); assert.equal(await amount.inputValue(),'9.999.999.999.999,99'); assert.equal(await amount.evaluate(el=>el.validity.valid),true);
 await amount.fill('10000000000000'); assert.equal(await amount.evaluate(el=>el.validity.valid),false,'Amount limit');
 await amount.fill('1,234'); assert.equal(await amount.evaluate(el=>el.validity.valid),false,'Fraction limit');
 await amount.fill('25000,50');
 await page.getByLabel('Zeitraum',{exact:true}).selectOption('once');
 await page.getByLabel('Als Verkaufschance kennzeichnen',{exact:true}).check();
 await page.getByLabel('Abschlusswahrscheinlichkeit',{exact:true}).selectOption('75');
 await page.getByLabel('Tagespreise',{exact:true}).check();await page.getByLabel('Ausschreibungen',{exact:true}).check();
 for(const width of [1200,390]){await page.setViewportSize({width,height:850});assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'No overflow '+width);if(width===1200){const a=await page.getByLabel('Erwarteter Umsatz (EUR)',{exact:true}).boundingBox(),b=await page.getByLabel('Zeitraum',{exact:true}).boundingBox();assert.ok(Math.abs(a.y-b.y)<2&&Math.abs(a.height-b.height)<2,'Amount and period align');}}
 await page.getByRole('button',{name:'Speichern',exact:true}).click();await page.waitForURL('**/save');
 assert.deepEqual(saved,{is_sales_opportunity:1,closing_probability:75,expected_revenue:'25000.50',expected_revenue_period:'once',offer_types:['daily_prices','tenders']});
 assert.equal(await page.locator('input[type=checkbox]:checked').count(),3);assert.match(await page.locator('body').innerText(),/25\.000,50 EUR einmalig/);
 assert.equal(await page.getByLabel('Abschlusswahrscheinlichkeit',{exact:true}).inputValue(),'75');
 await page.getByLabel('Als Verkaufschance kennzeichnen',{exact:true}).uncheck();
 await page.getByLabel('Abschlusswahrscheinlichkeit',{exact:true}).selectOption('');
 await page.getByLabel('Erwarteter Umsatz (EUR)',{exact:true}).fill('');await page.getByLabel('Tagespreise',{exact:true}).uncheck();await page.getByLabel('Ausschreibungen',{exact:true}).uncheck();await page.getByLabel('Zeitraum',{exact:true}).selectOption('week');
 await Promise.all([page.waitForNavigation(),page.getByRole('button',{name:'Speichern',exact:true}).click()]);
 assert.deepEqual(saved,{is_sales_opportunity:0,closing_probability:null,expected_revenue:null,expected_revenue_period:'week',offer_types:[]});
 console.log('Lead revenue and offer types browser form, responsive alignment, submission and clearing tests passed');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});
