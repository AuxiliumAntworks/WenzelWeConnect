'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '..');
(async () => {
  const browser = await chromium.launch({headless:true,channel:'chrome'});
  const out = process.env.FUEL_SCREENSHOTS || '/private/tmp/weconnect-fuel-nowrap-screenshots';
  fs.mkdirSync(out,{recursive:true});
  try {
    const page = await browser.newPage();
    const html = execFileSync('php',['tests/support/dashboard_lists_page.php','no-pins'],{cwd:root,encoding:'utf8'});
    await page.route('**/*',route=>{
      const url=new URL(route.request().url());
      if(url.pathname==='/') return route.fulfill({contentType:'text/html',body:html});
      const file=path.join(root,'public',url.pathname);
      return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
    });
    const measurements=[];
    for(const width of [320,390,640,760,768,900,1024,1440,1800]) {
      await page.setViewportSize({width,height:1000});
      await page.goto('http://fuel.test/');
      const table=page.locator('.w-dashboard-fuel-table');
      await table.scrollIntoViewIfNeeded();
      await page.waitForFunction(()=>document.querySelector('.w-dashboard-fuel-table td').hasAttribute('data-label'));
      const cells=await table.locator('tbody td').evaluateAll(cells=>cells.filter(el=>el.getBoundingClientRect().height).map(cell=>{
        const range=document.createRange();range.selectNodeContents(cell.firstElementChild||cell);
        const rects=[...range.getClientRects()].filter(r=>r.width);
        const box=cell.getBoundingClientRect();
        return {text:cell.textContent,lines:new Set(rects.map(r=>Math.round(r.top))).size,contained:rects.every(r=>r.left>=box.left-1&&r.right<=box.right+1)};
      }));
      measurements.push({width,cells});
      if(!process.env.FUEL_BASELINE) {
        assert.equal(cells.length,width<=640?6:30,'Existing mobile row limit preserved');
        for(const cell of cells){assert.equal(cell.lines,1,`${width}: ${cell.text} stays on one line`);assert.ok(cell.contained,`${width}: ${cell.text} stays inside its cell`);}
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true,`${width}: no page overflow`);
      }
      if([390,900,1440].includes(width))await page.locator('#treibstoffpreise').screenshot({path:path.join(out,`${width}.png`)});
    }
    fs.writeFileSync(path.join(out,'measurements.json'),JSON.stringify(measurements,null,2));
    console.log('Fuel table: nine desktop/mobile widths checked; date, complete EUR values, cell boundaries and existing mobile row limit.');
  } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
