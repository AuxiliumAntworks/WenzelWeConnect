'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
const {chromium} = require('playwright');
(async () => {
 const browser = await chromium.launch({headless:true, ...(process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE ? {executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE} : {})});
 try {
  const page = await browser.newPage();
  await page.route('**/*', route => route.abort());
  for (const file of ['_error/500.html','_error/internal_server_error.html','public/errors/500.html','public/error-500.html']) {
   const template = await fs.readFile(path.join(__dirname,'..',file),'utf8');
   for (const width of [1440,390,320]) {
    await page.setViewportSize({width,height:850});
    await page.setContent(template.replace('<!-- WENZEL_ERROR_REFERENCE -->','<p class="w-error-reference">Fehlerreferenz: <strong>ERR-20260922-061000-8be4e229</strong></p>'));
    const result = await page.evaluate(() => {
     const card = document.querySelector('.w-error-card').getBoundingClientRect();
     const ref = document.querySelector('.w-error-reference').getBoundingClientRect();
     const logo = document.querySelector('svg.w-logo');
     return {overflow:document.documentElement.scrollWidth>innerWidth, inside:ref.left>=card.left && ref.right<=card.right && ref.bottom<=card.bottom, logo:logo.getBoundingClientRect().width>100 && logo.querySelectorAll('path').length>0};
    });
    assert.deepEqual(result,{overflow:false,inside:true,logo:true},file+' at '+width);
    if (file==='_error/500.html' && width!==320) await page.screenshot({path:'/tmp/weconnect-error-'+width+'.png'});
   }
  }
  console.log('Error page browser tests passed: all templates, offline logo, reference containment, desktop/mobile.');
 } finally { await browser.close(); }
})().catch(error => {console.error(error);process.exit(1);});
