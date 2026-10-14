const {chromium}=require('playwright');
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
(async()=>{
 const out=process.env.EXCEL_QA_DIR;if(!out)throw new Error('EXCEL_QA_DIR required, containing alt.xlsx, neu.xlsx, lang.xlsx');
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
 try{
  const page=await browser.newPage({acceptDownloads:true});const errors=[];page.on('pageerror',e=>errors.push(e.message));
  for(const width of [1440,390]){
   await page.setViewportSize({width,height:1000});await page.goto('http://127.0.0.1:8768/system/tools/excel-compare');
   assert.equal(await page.locator('h1').count(),1);assert.equal(await page.locator('header .wc-page-header__back').count(),1);
   const pos=await page.locator('input[type=file]').evaluateAll(es=>es.map(e=>{const r=e.getBoundingClientRect();return {x:r.x,y:r.y,height:r.height,width:r.width}}));
   if(width>800){assert.equal(pos[0].y,pos[1].y);assert.equal(pos[0].height,pos[1].height);}else assert.ok(pos[1].y>pos[0].y);
   await page.screenshot({path:path.join(out,`empty-${width}.png`),fullPage:true});
   await page.locator('#excel-old').setInputFiles(path.join(out,'alt.xlsx'));
   await page.locator('#excel-new').setInputFiles(path.join(out,'neu.xlsx'));
   await page.getByRole('button',{name:'Vergleichen',exact:true}).click();
   await page.waitForSelector('#excel-report-title');
   assert.match(await page.locator('#excel-compare-result').innerText(),/251 Unterschiede/);
   assert.equal(await page.locator('tbody tr').count(),200);
   if(width<800){const cells=await page.locator('tbody tr').first().locator('td').evaluateAll(es=>es.map(e=>{const r=e.getBoundingClientRect();return {x:r.x,y:r.y,right:r.right}}));assert.ok(cells[3].y>cells[2].y&&cells.every(c=>c.x>=0&&c.right<=width),'Complete stacked mobile rows');}
   assert.equal(await page.locator('#excel-old').evaluate(e=>e.files.length),1,'Upload retained for report download');
   const downloadPromise=page.waitForEvent('download');await page.getByRole('button',{name:'Excel-Bericht herunterladen'}).click();
   const download=await downloadPromise;await download.saveAs(path.join(out,`report-${width}.xlsx`));
   assert.equal(download.suggestedFilename(),'Excel-Vergleich.xlsx');
   await page.screenshot({path:path.join(out,`report-${width}.png`),fullPage:true});
   await page.locator('#excel-new').setInputFiles(path.join(out,'alt.xlsx'));
   assert.equal(await page.locator('#excel-compare-result').innerText(),'');
   await page.getByRole('button',{name:'Vergleichen',exact:true}).click();await page.waitForSelector('.uk-alert-success');
   await page.screenshot({path:path.join(out,`identical-${width}.png`),fullPage:true});
   await page.locator('#excel-new').setInputFiles({name:'Firmenvergleich-'+'LangerName'.repeat(15)+'.xlsx',mimeType:'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',buffer:fs.readFileSync(path.join(out,'lang.xlsx'))});
   await page.getByRole('button',{name:'Vergleichen',exact:true}).click();await page.waitForSelector('#excel-report-title');
   assert.equal(await page.locator('#excel-compare-result script').count(),0);
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Page overflow');
   await page.screenshot({path:path.join(out,`long-${width}.png`),fullPage:true});
   await page.locator('#excel-new').setInputFiles({name:'bad.xlsx',mimeType:'application/octet-stream',buffer:Buffer.from('broken')});
   await page.getByRole('button',{name:'Vergleichen',exact:true}).click();await page.waitForSelector('[role=alert]');
   await page.screenshot({path:path.join(out,`error-${width}.png`),fullPage:true});
  }
  const url='http://127.0.0.1:8768/system/tools/excel-compare';
  assert.equal((await page.request.post(url,{multipart:{_csrf:'wrong',output:'preview'}})).status(),403);
  assert.equal((await page.request.get(url,{headers:{'X-Test-Access':'inactive'}})).status(),403);
  assert.equal((await page.request.post(url,{headers:{'X-Test-Access':'revoked'},multipart:{_csrf:'synthetic-token'}})).status(),403);
  assert.deepEqual(errors,[]);console.log('Browser: desktop/mobile uploads, report, full download, identical files, long content/XSS, errors, clearing stale report, header back, grid alignment and no overflow passed; local auth/CSRF boundary exercised.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
