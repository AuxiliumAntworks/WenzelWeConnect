const {chromium} = require('playwright');
const assert = require('node:assert/strict');
const path = require('node:path');
(async () => {
 const browser = await chromium.launch({headless:true, channel:'chrome'});
 try {
  for (const width of [1440,390]) {
   const page = await browser.newPage({viewport:{width,height:900}});
   const errors=[];page.on('pageerror',e=>errors.push(e.message));
   for (const route of ['/system/news','/system']) {
    await page.goto('http://127.0.0.1:8146'+route);
    await page.waitForFunction(()=>document.querySelector('[data-news-modal-content] img[role="button"]'));
    assert.equal(await page.locator('script[src*="news-image-modal.js"]').count(),1);
    assert.equal(await page.locator('[data-news-image-modal]').count(),1);
    if(route==='/system/news')assert.equal(await page.locator('.wc-page-header__back').count(),1);
    const id=await page.locator('[data-news-modal-content]').filter({has:page.locator('img')}).first().locator('xpath=../..').getAttribute('id');
    const parent=page.locator('#'+id);const content=parent.locator('[data-news-modal-content]');
    const card=page.locator('a[aria-controls="'+id+'"]');await card.click();
    await parent.waitFor({state:'visible'});
    await page.waitForFunction(id=>Array.from(document.querySelectorAll('#'+id+' [data-news-modal-content] img')).some(el=>el.naturalWidth>40),id);
    const imageId=await content.locator('img').evaluateAll(els=>els.find(el=>el.naturalWidth>40).dataset.newsImageId);
    const source=content.locator('img[data-news-image-id="'+imageId+'"]');await source.waitFor({state:'visible'});
    await page.waitForFunction(id=>getComputedStyle(document.querySelector('#'+id+' .uk-modal-dialog')).opacity==='1',id);
    await page.waitForFunction(el=>el.naturalWidth>0,await source.elementHandle());
    const before=await source.boundingBox();
    await page.screenshot({path:path.join(__dirname,'../image-news-'+width+(route==='/system' ? '-dashboard':'')+'.png'),fullPage:true});
    await source.click();
    const modal=page.locator('#news-image-modal');await modal.waitFor({state:'visible'});
    await page.waitForFunction(()=>document.querySelector('#news-image-modal img').naturalWidth>0);
    await page.waitForFunction(()=>getComputedStyle(document.querySelector('#news-image-modal .uk-modal-dialog')).opacity==='1');
    const preview=modal.locator('img');const after=await preview.boundingBox();
    assert(after.width>before.width+10,'Image should enlarge at '+width);
    assert.equal(await preview.getAttribute('src'),await source.evaluate(el=>el.currentSrc));
    assert(await parent.evaluate(el=>el.classList.contains('uk-open')),'News stays open');
    const closeBox=await modal.locator('.wc-actions button').boundingBox();
    assert(closeBox.x>=0 && closeBox.x+closeBox.width<=width,'Close action fits viewport');
    for(let n=0;n<4;n++){await page.keyboard.press('Tab');assert(await modal.evaluate(el=>el.contains(document.activeElement)),'Focus stays in image modal');}
    assert(after.x>=0 && after.x+after.width<=width,'Image fits viewport');
    assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'No horizontal overflow');
    await page.screenshot({path:path.join(__dirname,'../image-enlarged-'+width+(route==='/system' ? '-dashboard':'')+'.png'),fullPage:true});
    await page.keyboard.press('Escape');await modal.waitFor({state:'hidden'});
    assert(await source.evaluate(el=>document.activeElement===el),'Focus returns to source image');
    assert(await parent.evaluate(el=>el.classList.contains('uk-open')),'Escape only closes image');
    for (const key of ['Enter','Space']) {
     await source.press(key);await modal.waitFor({state:'visible'});
     await modal.locator('.wc-actions button').click();await modal.waitFor({state:'hidden'});
     assert(await source.evaluate(el=>document.activeElement===el));
    }
    const second=content.locator('img').nth(1);
    if(await second.count()){
     await second.click();await modal.waitFor({state:'visible'});
     assert.equal(await preview.getAttribute('src'),await second.evaluate(el=>el.currentSrc));
     await modal.locator('.uk-modal-close-default').click();await modal.waitFor({state:'hidden'});
    }
    await parent.locator('.wc-actions button').click();await parent.waitFor({state:'hidden'});
    assert(await card.evaluate(el=>document.activeElement===el),'Focus returns to card');
    assert.deepEqual(errors,[]);
    console.log('PASS',width,route,'enlargement',before.width,'→',after.width,'stack, keys, focus, viewport, shared back action');
   }
   await page.close();
  }
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
