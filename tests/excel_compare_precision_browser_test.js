const {chromium}=require('playwright');
const assert=require('node:assert/strict'),path=require('node:path');
(async()=>{
 const out=process.env.EXCEL_PRECISION_QA;if(!out)throw new Error('EXCEL_PRECISION_QA required');
 const fixed=process.env.EXCEL_EXPECT_FIXED!=='0';
 const browser=await chromium.launch({executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
 try{
  const page=await browser.newPage({acceptDownloads:true});const errors=[];page.on('pageerror',e=>errors.push(e.message));
  for(const width of [1440,390]){
   await page.setViewportSize({width,height:1000});await page.goto('http://127.0.0.1:8771/system/tools/excel-compare');
   assert.equal(await page.locator('header .wc-page-header__back').count(),1);
   await page.locator('#excel-old').setInputFiles(path.join(out,'alt.xlsx'));await page.locator('#excel-new').setInputFiles(path.join(out,'neu.xlsx'));
   await page.getByRole('button',{name:'Vergleichen',exact:true}).click();await page.waitForSelector('#excel-report-title');
   assert.equal(await page.locator('tbody tr').count(),fixed?2:4);
   const result=await page.locator('#excel-compare-result').innerText();
   if(fixed){assert.match(result,/Zahl: 155,7/);assert.match(result,/Zahl: 155,8/);assert.ok(!result.includes('B14')&&!result.includes('C14')&&!result.includes('000000000001'));}
   else assert.ok(result.includes('142.11000000000001')&&result.includes('284.20999999999998'));
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
   await page.screenshot({path:path.join(out,`${fixed?'after':'before'}-${width}.png`),fullPage:true});
   const download=page.waitForEvent('download');await page.getByRole('button',{name:'Excel-Bericht herunterladen'}).click();await(await download).saveAs(path.join(out,`${fixed?'after':'before'}-${width}.xlsx`));
  }
  assert.deepEqual(errors,[]);console.log(`${fixed?'Fixed':'Baseline'} numeric comparison: real uploads, desktop/mobile header/layout and download passed.`);
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exit(1)});
