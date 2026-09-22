'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({headless:true});try{
 const page=await browser.newPage();
 await page.route('**/*',route=>{const url=new URL(route.request().url());if(url.pathname==='/fixture')return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[path.join(__dirname,'support/lead_list_filters_page.php')])});const file=path.join(__dirname,'../public',url.pathname);return fs.existsSync(file)?route.fulfill({path:file}):route.abort();});
 for(const width of [1440,1298,1024,780,390]){
  await page.setViewportSize({width,height:900});await page.goto('http://lead.test/fixture');
  await page.locator('.wc-company-picker__selected:not([hidden])').waitFor();
  const result=await page.evaluate(()=>{
   const box=s=>document.querySelector(s).getBoundingClientRect();
   const card=document.querySelector('.wc-company-picker__selected');
   const action=document.querySelector('.w-lead-list-actions-bar button');
   return {overflow:document.documentElement.scrollWidth>innerWidth,firstActionOffset:action.getBoundingClientRect().left-box('.w-lead-list-actions-bar').left,searchTop:box('#leadLiveSearch').top,typeTop:box('#leadTypeFilter').top,pickerWidth:box('.wc-company-picker').width,cardColor:getComputedStyle(card).color,inputPadding:parseFloat(getComputedStyle(document.querySelector('#leadLiveSearch')).paddingLeft)};
  });
  assert.equal(result.overflow,false,'No overflow at '+width);assert.equal(result.firstActionOffset,0,'Alle Leads flush left at '+width);assert.ok(result.inputPadding>=40,'Search icon has room');assert.notEqual(result.cardColor,'rgb(255, 255, 255)','Selection text readable');
  if(width>1040){assert.ok(Math.abs(result.searchTop-result.typeTop)<2,'First row aligned');assert.ok(result.pickerWidth>350,'Responsible picker has adequate width');}
  if(width===1298||width===390)await page.screenshot({path:'/tmp/lead-list-filters-'+width+'.png',fullPage:true});
 }
 await page.getByRole('button',{name:'Ansprechpartner entfernen'}).click();
 assert.equal(await page.locator('#leadResponsibleFilter').inputValue(),'','Clearing preserves filter semantics');
 console.log('Lead list filter layout and picker regression tests passed');
}finally{await browser.close();}})().catch(error=>{console.error(error);process.exitCode=1;});
