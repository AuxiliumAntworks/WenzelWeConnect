const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});try{
 const page=await browser.newPage({viewport:{width:1440,height:1050}}),errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.route('**/*',route=>{const url=new URL(route.request().url());
  if(url.pathname==='/system/settings/tender-categories')return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[path.join(__dirname,'support/tender_category_settings_page.php')])});
  if(url.pathname.endsWith('/analysis')){url.searchParams.set('kind',url.pathname.includes('tenders')?'tenders':'offers');return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[path.join(__dirname,'support/commercial_status_analysis_page.php'),url.searchParams.toString()])});}
  const file=path.join(__dirname,'../public',url.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
 });
 await page.goto('http://analysis.test/system/offers/analysis');
 assert.equal(await page.locator('[data-analysis-total]').innerText(),'5');
 assert.deepEqual(await page.locator('#analysisSales option').allTextContents(),['Alle Kunden','Adler, Özlem (inaktiv)','Berger, Eva','Müller, Jörg']);
 await page.locator('#analysisSales').selectOption('11');await page.getByRole('button',{name:'Auswerten',exact:true}).click();
 assert.equal(await page.locator('[data-analysis-total]').innerText(),'2');
 assert.equal(await page.locator('#analysisSales').inputValue(),'11');
 assert.equal(await page.locator('#analysisFrom').inputValue(),'2026-09-01');
 assert.equal(await page.getByText('Adler Logistik',{exact:true}).count(),0);
 await page.locator('#analysisSales').selectOption('');await page.getByRole('button',{name:'Auswerten',exact:true}).click();
 assert.equal(await page.locator('[data-analysis-total]').innerText(),'5');
 const fields=await page.locator('.wc-status-analysis-filter input,.wc-status-analysis-filter select').evaluateAll(xs=>xs.map(x=>x.getBoundingClientRect().top));
 assert(Math.max(...fields)-Math.min(...fields)<2,'Desktop inputs aligned');
 assert.equal(await page.locator('#analysisBasis option').allTextContents().then(xs=>xs.join(',')),'Angebotsdatum');
 await page.locator('#analysisFrom').fill('2025-01-01');await page.locator('#analysisTo').fill('2025-12-31');await page.getByRole('button',{name:'Auswerten',exact:true}).click();
 assert.equal(await page.locator('[data-analysis-total]').innerText(),'0');assert(await page.getByText('Keine Angebote im gewählten Zeitraum.').isVisible());
 await page.goto('http://analysis.test/system/tenders/analysis');assert.equal(await page.locator('[data-analysis-total]').innerText(),'3');
 assert.deepEqual(await page.locator('#analysisCategory option').allTextContents(),['Alle Kategorien','Jahresausschreibungen','Projektausschreibungen','Spot-Ausschreibung','Ohne Kategorie']);
 await page.locator('#analysisCategory').selectOption('annual');await page.getByRole('button',{name:'Auswerten',exact:true}).click();
 assert.equal(await page.locator('[data-analysis-total]').innerText(),'1');
 assert((await page.getByRole('link',{name:'Excel exportieren',exact:true}).first().getAttribute('href')).includes('category_code=annual'));
 await page.locator('#analysisCategory').selectOption('');await page.getByRole('button',{name:'Auswerten',exact:true}).click();
 await page.locator('#analysisBasis').selectOption('submission_deadline');await page.getByRole('button',{name:'Auswerten',exact:true}).click();assert.equal(await page.locator('[data-analysis-total]').innerText(),'2');
 for(const width of [1440,390]){await page.setViewportSize({width,height:1000});assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'No viewport overflow');await page.screenshot({path:'/private/tmp/tender-categories-'+width+'.png',fullPage:true});}
 await page.goto('http://analysis.test/system/offers/analysis');await page.screenshot({path:'/private/tmp/commercial-status-mobile.png',fullPage:true});
 await page.setViewportSize({width:1440,height:1050});await page.screenshot({path:'/private/tmp/commercial-status-desktop.png',fullPage:true});
 await page.goto('http://analysis.test/system/offers/analysis?wide=1');
 assert(await page.locator('.wc-status-analysis-months thead th').count()>15,'Exercise all statuses and a long custom heading');
 for(const width of [1440,1280,900,700,390]) {
  await page.setViewportSize({width,height:1050});
  for(const group of ['months','customers']) {
   const section=page.locator('.wc-status-analysis-'+group);
   const sizes=await section.evaluate(el=>({scroll:el.scrollWidth,width:el.clientWidth}));
   assert(sizes.scroll<=sizes.width+1,group+' table fits its container at '+width+': '+JSON.stringify(sizes));
   assert(await section.locator('tbody td,tbody th').evaluateAll(cells=>cells.every(c=>c.scrollWidth<=c.clientWidth+1)),group+' values and labels fit cells at '+width);
  }
  assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Page fits viewport at '+width);
 }
 for(const group of ['months','customers']) {
  assert(await page.locator('.wc-status-analysis-'+group+' .wc-status-analysis-cell-label').first().isVisible(),'Mobile values have labels');
  await page.locator('.wc-status-analysis-'+group).screenshot({path:'/private/tmp/commercial-status-'+group+'-mobile.png'});
 }
 assert.equal(await page.locator('.wc-status-analysis-customers tbody a').count(),3,'Customer links retained');
 await page.setViewportSize({width:1440,height:1050});
 for(const group of ['months','customers']) {
  assert.equal(await page.locator('.wc-status-analysis-'+group+' .wc-status-analysis-column-label').first().textContent(),'Gesamt');
  assert(await page.locator('.wc-status-analysis-'+group+' .wc-status-analysis-column-label').evaluateAll(xs=>xs.every(el=>getComputedStyle(el).writingMode==='vertical-rl')),'All headings including Gesamt are vertical');
  await page.locator('.wc-status-analysis-'+group).screenshot({path:'/private/tmp/commercial-status-'+group+'-desktop.png'});
 }
 await page.goto('http://analysis.test/system/settings/tender-categories');
 assert.equal(await page.locator('form').count(),4,'Three categories and an add form');
 assert.equal(await page.locator('#category-name-spot').inputValue(),'Spot-Ausschreibung');
 assert(await page.locator('#category-name-new').isEditable());
 for(const width of [1440,390]) { await page.setViewportSize({width,height:1000});assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Category settings fit '+width);await page.screenshot({path:'/private/tmp/tender-category-settings-'+width+'.png',fullPage:true}); }
 assert.deepEqual(errors,[]);console.log('commercial status analysis browser tests passed');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1);});
