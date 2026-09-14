const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});try{
 const page=await browser.newPage({viewport:{width:1440,height:1050}}),errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.route('**/*',route=>{const url=new URL(route.request().url());
  if(url.pathname.endsWith('/analysis')){url.searchParams.set('kind',url.pathname.includes('tenders')?'tenders':'offers');return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[path.join(__dirname,'support/commercial_status_analysis_page.php'),url.searchParams.toString()])});}
  const file=path.join(__dirname,'../public',url.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
 });
 await page.goto('http://analysis.test/admin/offers/analysis');
 assert.equal(await page.locator('[data-analysis-total]').innerText(),'5');
 const fields=await page.locator('.wc-status-analysis-filter input,.wc-status-analysis-filter select').evaluateAll(xs=>xs.map(x=>x.getBoundingClientRect().top));
 assert(Math.max(...fields)-Math.min(...fields)<2,'Desktop inputs aligned');
 assert.equal(await page.locator('#analysisBasis option').allTextContents().then(xs=>xs.join(',')),'Angebotsdatum');
 await page.locator('#analysisFrom').fill('2025-01-01');await page.locator('#analysisTo').fill('2025-12-31');await page.getByRole('button',{name:'Auswerten',exact:true}).click();
 assert.equal(await page.locator('[data-analysis-total]').innerText(),'0');assert(await page.getByText('Keine Angebote im gewählten Zeitraum.').isVisible());
 await page.goto('http://analysis.test/admin/tenders/analysis');assert.equal(await page.locator('[data-analysis-total]').innerText(),'3');
 await page.locator('#analysisBasis').selectOption('submission_deadline');await page.getByRole('button',{name:'Auswerten',exact:true}).click();assert.equal(await page.locator('[data-analysis-total]').innerText(),'2');
 for(const width of [1440,390]){await page.setViewportSize({width,height:1000});assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'No viewport overflow');}
 await page.goto('http://analysis.test/admin/offers/analysis');await page.screenshot({path:'/private/tmp/commercial-status-mobile.png',fullPage:true});
 await page.setViewportSize({width:1440,height:1050});await page.screenshot({path:'/private/tmp/commercial-status-desktop.png',fullPage:true});
 assert.deepEqual(errors,[]);console.log('commercial status analysis browser tests passed');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1);});
