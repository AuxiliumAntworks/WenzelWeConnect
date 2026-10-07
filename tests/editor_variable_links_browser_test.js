const {chromium}=require('playwright');
const assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch({headless:true});
 try{
 const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
 const select=async locator=>{await locator.click();await locator.evaluate(el=>{const r=document.createRange();r.selectNodeContents(el);const s=getSelection();s.removeAllRanges();s.addRange(r);el.dispatchEvent(new MouseEvent('mouseup',{bubbles:true}));});};
 for(const width of [1280,390]){
  await page.setViewportSize({width,height:1000});await page.goto('http://127.0.0.1:8948');await page.waitForSelector('.ce-paragraph');
  for(const [index,target]of [[0,'{company.url}'],[1,'tel:{user.mobile}']]){
   await select(page.locator('.ce-paragraph').nth(index));
   await page.locator('.ce-inline-tool--link').click();
   const input=page.locator('.ce-inline-tool-input');await input.fill(target);
   await page.screenshot({path:`/private/tmp/weconnect-variable-links-20261006/block-link-${index}-${width}.png`});
   await input.press('Enter');
   await page.waitForFunction(({index,target})=>document.querySelectorAll('.ce-paragraph')[index].querySelector('a')?.getAttribute('href')===target,{index,target});
  }
  const blocks=await page.evaluate(async()=>document.querySelector('#blocks')._wenzelEditorJS.save());
  assert.ok(blocks.blocks[0].data.text.includes('href="{company.url}"'));
  assert.ok(blocks.blocks[1].data.text.includes('href="tel:{user.mobile}"'));
  // Reload stored document into the same real editor.
  await page.evaluate(async blocks=>document.querySelector('#blocks')._wenzelEditorJS.render(blocks),blocks);
  const reloaded=await page.evaluate(async()=>document.querySelector('#blocks')._wenzelEditorJS.save());assert.deepEqual(reloaded.blocks.map(b=>b.data),blocks.blocks.map(b=>b.data));
  for(const [index,target]of [[0,'{company.url}'],[1,'tel:{user.mobile}']]){
   await select(page.locator('.jodit-wysiwyg p').nth(index));
   await page.locator('.jodit-toolbar-button_link button').click();
   const url=page.locator('input[ref="url_input"]');await url.fill(target);
   await page.screenshot({path:`/private/tmp/weconnect-variable-links-20261006/html-link-${index}-${width}.png`});
   await page.getByRole('button',{name:'Einfügen',exact:true}).click();
   assert.equal(await page.locator('.jodit-wysiwyg p').nth(index).locator('a').getAttribute('href'),target);
  }
  for(const template of [JSON.stringify(blocks),await page.evaluate(()=>rich.value)]){
   const response=await page.request.post('http://127.0.0.1:8948',{form:{template}});assert.equal(response.status(),200);const result=await response.json();
   assert.equal(result.saved,template);assert.ok(result.html.includes('href="https://www.example.test/path?a=1&amp;b=2"'));assert.ok(result.html.includes('href="tel:+4366412345"'));assert.ok(!result.html.includes('{company.'));
   await page.locator('#output').evaluate((el,html)=>el.innerHTML=html,result.html);
  }
  await page.locator('#output').screenshot({path:`/private/tmp/weconnect-variable-links-20261006/links-output-${width}.png`});
 }
 for(const width of [1280,390])for(const view of ['user','newsletter']){
  await page.setViewportSize({width,height:1000});await page.goto('http://127.0.0.1:8948/signature-links?view='+view);await page.waitForSelector('.jodit-container');
  const preview=view==='user'?page.locator('#signatureLivePreview'):page.frameLocator('[data-newsletter-preview-frame]').locator('body');
  await preview.locator('a[href="tel:+436640001234"]').waitFor();assert.equal(await preview.locator('a').filter({hasText:'www.example.test'}).getAttribute('href'),'https://www.example.test/path?a=1&b=2');
  await preview.screenshot({path:`/private/tmp/weconnect-variable-links-20261006/${view}-links-${width}.png`});
 }
 assert.deepEqual(errors,[]);console.log('Native Editor.js/Jodit link dialogs, variable hrefs, save/reload and PHP output at 1280/390: passed');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
