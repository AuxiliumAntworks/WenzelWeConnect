'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
 try{
  const page=await browser.newPage({viewport:{width:1440,height:1200}}),fixture=path.join(__dirname,'support/lead_report_design_page.php');let saved;
  await page.route('**/*',route=>{
   const url=new URL(route.request().url());
   if(url.pathname==='/save'){saved=JSON.parse(execFileSync('php',[fixture,'normalize'],{input:route.request().postData()}));return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[fixture,JSON.stringify(saved)])});}
   if(url.pathname==='/design')return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[fixture])});
   const file=path.join(__dirname,'../public',url.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  await page.goto('http://lead-design.test/design');
  assert.equal(await page.getByLabel('Oben (mm)',{exact:true}).inputValue(),'15');
  await page.getByLabel('Oben (mm)',{exact:true}).fill('12.5');
  await page.getByLabel('Leadbericht (pt)',{exact:true}).fill('24');
  await page.getByLabel('Schriftart',{exact:true}).selectOption('Helvetica');
  await page.getByRole('button',{name:'Layout speichern'}).click();await page.waitForURL('**/save');
  assert.equal(saved.margin_top_mm,12.5);assert.equal(saved.title_size_pt,24);assert.equal(saved.font_family,'Helvetica');
  assert.equal(await page.getByLabel('Oben (mm)',{exact:true}).inputValue(),'12.5');
  const toggle=page.getByLabel('Seitenumbruch nach den Teilnehmern',{exact:true});await toggle.check();assert.equal(await toggle.isChecked(),true);await toggle.uncheck();
  for(const width of [1440,900,390]){
   await page.setViewportSize({width,height:1200});
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'No overflow at '+width);
   if(width===1440){const boxes=await Promise.all(['Oben (mm)','Unten (mm)','Links (mm)','Rechts (mm)'].map(label=>page.getByLabel(label,{exact:true}).boundingBox()));for(const box of boxes)assert.ok(Math.abs(box.y-boxes[0].y)<2&&Math.abs(box.height-boxes[0].height)<2,'Margin fields align');}
   if(process.env.LEAD_LAYOUT_SCREENSHOT_DIR)await page.screenshot({path:path.join(process.env.LEAD_LAYOUT_SCREENSHOT_DIR,'design-'+width+'.png'),fullPage:true});
  }
  console.log('Lead design browser layout, submission, saved values, checkbox and responsive alignment passed');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
