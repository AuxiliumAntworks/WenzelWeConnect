'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
(async () => {
 const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
 try {
  const page = await browser.newPage();
  await page.route('**/*', route => {
   const url = new URL(route.request().url());
   if (url.pathname === '/system/settings/design-patterns') return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[path.join(__dirname,'support/design_patterns_page.php')])});
   const file = path.join(__dirname,'../public',url.pathname);
   return fs.existsSync(file) ? route.fulfill({path:file}) : route.abort();
  });
  for (const width of [1920,1440,1024,768,390]) {
   await page.setViewportSize({width,height:1000});
   await page.goto('http://patterns.test/system/settings/design-patterns');
   assert.equal((await page.locator('main.w-container').boundingBox()).x, 0, `Page stays left aligned at ${width}px`);
   for (const selector of ['.w-design-patterns__top', '.w-public-hero-pattern', '.wc-filter-surface', '.wc-focus-surface']) {
   if (!await page.locator(selector).count()) await page.evaluate(className => {
    const surface = document.createElement('div'); surface.className = className.slice(1); document.body.append(surface);
   }, selector);
   const designBackground = await page.locator(selector).evaluate(el => {
    const reference = document.querySelector('[aria-label="Muster Aktionsbereich"]');
    const actual = getComputedStyle(el).backgroundImage;
    const expected = getComputedStyle(reference).backgroundImage;
    return {actual, expected};
   });
   assert.match(designBackground.actual, /radial-gradient/, selector+' has the blue action light accent');
   assert.match(designBackground.actual, /145deg/, selector+' has the reference gradient direction');
   assert.ok(!designBackground.actual.includes('130, 188, 33'), selector+' has no green gradient');
   assert.match(designBackground.actual, /linear-gradient/, selector+' has an action gradient');
   assert.equal(designBackground.actual, designBackground.expected, selector+' uses the shared action background');
   }
   const dimensions = await page.evaluate(() => {
    const header = document.querySelector('main > header').getBoundingClientRect();
    return Array.from(document.querySelector('.w-design-patterns').children).map(el => {const r=el.getBoundingClientRect(); return {id:el.id || el.className,left:r.left,right:r.right,expectedLeft:header.left,expectedRight:header.right};});
   });
   for (const box of dimensions) assert.ok(Math.abs(box.left-box.expectedLeft)<=1 && Math.abs(box.right-box.expectedRight)<=1,`${width}px: ${JSON.stringify(box)}`);
   const overflow = await page.evaluate(() => {
    const right = document.querySelector('main > header').getBoundingClientRect().right;
    return Array.from(document.querySelectorAll('.w-design-patterns *')).filter(el => {
     for (let parent=el.parentElement; parent && parent.closest('.w-design-patterns'); parent=parent.parentElement) { if (['auto','scroll'].includes(getComputedStyle(parent).overflowX)) return false; }
     return el.getBoundingClientRect().right > right + 1;
    }).map(el=>({element:el.className || el.tagName,text:el.textContent,parent:el.parentElement.outerHTML,section:el.closest('section')?.id})).slice(0,8);
   });
   assert.deepEqual(overflow,[],`Content overflow at ${width}px`);
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'No page overflow');
   await page.screenshot({path:require('node:os').tmpdir()+`/weconnect-design-patterns-${width}.png`});
  }
  console.log('Design patterns: global content width respected at 1920, 1440, 1024, 768 and 390 px');
 } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
