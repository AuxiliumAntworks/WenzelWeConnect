const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const base=process.env.NEWS_TEST_BASE||'http://127.0.0.1:8157';
assert(/^http:\/\/127\.0\.0\.1:\d+$/.test(base));
const out='_docs/pruefnachweise/news-link';fs.mkdirSync(out,{recursive:true});
(async()=>{
 const browser=await chromium.launch({channel:'chrome',headless:true});
 try{for(const width of [1440,390]){
  const context=await browser.newContext({viewport:{width,height:900}});
  await context.route('https://example.test/**',route=>route.fulfill({contentType:'text/html',body:'<h1>Synthetisches Linkziel</h1>'}));
  const page=await context.newPage(),errors=[];page.setDefaultNavigationTimeout(10000);page.on('response',r=>{if(r.url().includes('/system/news/save'))console.log('save response',r.status());});page.on('pageerror',e=>errors.push(e.message));
  const shot=async name=>{if(!await page.locator('.uk-modal.uk-open').count())await page.evaluate(()=>scrollTo(0,0));await page.screenshot({animations:'disabled',path:`${out}/${name}-${width}.png`,fullPage:true});};
  const viewport=async()=>assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'No page overflow');
  const back=async()=>{assert.equal(await page.locator('.wc-page-header .wc-page-header__back').count(),1);assert.equal(await page.locator('.wc-page-header__back').count(),1);};
  await page.goto(base+'/system/news/edit?test_actor=1');await page.locator('.jodit-wysiwyg').waitFor();await back();await viewport();
  assert.equal(await page.locator('#news-link').inputValue(),'');await shot('form-empty');
  const title='News-Link: '+('Langer Nachrichtentitel für Desktop und Mobilgeräte ').repeat(3).trim();
  const url='https://example.test/news?first=1&second='+('lange-adresse-'.repeat(30))+'#details';
  await page.locator('#news-title').fill(title);await page.locator('#news-link').fill(url);await page.locator('#news-status').selectOption('published');
  await page.locator('.jodit-wysiwyg').pressSequentially('Eine Meldung mit einem optionalen Link.');
  const boxes=await page.locator('#news-title,#news-tenant,#news-date,#news-time').evaluateAll(es=>es.map(e=>{const r=e.getBoundingClientRect();return {top:r.top,height:r.height,left:r.left};}));
  if(width>800){assert.equal(boxes[0].top,boxes[1].top);assert.equal(boxes[0].height,boxes[1].height);assert.equal(boxes[2].top,boxes[3].top);}else assert.equal(boxes[0].left,boxes[1].left);
  await shot('form-filled');await page.getByRole('button',{name:'Speichern',exact:true}).click();await page.waitForURL(/saved=1/).catch(async e=>{await shot('save-failure');console.log(await page.locator('main').innerText());throw e;});await page.locator('.jodit-wysiwyg').waitFor();assert.equal(await page.locator('#news-link').inputValue(),url);
  const id=new URL(page.url()).searchParams.get('id');
  // Force the browser past native URL validation to exercise server-side errors.
  await page.locator('#news-link').fill('javascript:alert(1)');await page.locator('form[data-news-editor]').evaluate(f=>f.noValidate=true);
  await page.getByRole('button',{name:'Speichern',exact:true}).click();await page.getByText('Bitte einen gültigen Link',{exact:false}).waitFor();assert.equal(await page.locator('#news-link').inputValue(),'javascript:alert(1)');assert.equal(await page.locator('#news-title').inputValue(),title);await page.locator('.jodit-wysiwyg').waitFor();await viewport();await shot('form-error');
  for(const route of ['/system','/system/news','/system/news/show?id='+id]){
   await page.goto(base+route);await viewport();const isModal=!route.includes('/show');
   if(isModal){await page.locator(`a[aria-controls="news-detail-${id}"]`).click();await page.locator(`#news-detail-${id}.uk-open`).waitFor();}
   else await back();
   const link=isModal?page.locator(`#news-detail-${id} a[target="_blank"]`):page.locator('article a[target="_blank"]');
   assert.equal(await link.getAttribute('href'),url);assert.equal(await link.getAttribute('rel'),'noopener noreferrer');
   await link.click({trial:true});await page.waitForTimeout(350);await shot(route==='/system'?'dashboard-link':isModal?'modal-link':'detail-link');
   const popupPromise=page.waitForEvent('popup');await link.click();const popup=await popupPromise;await popup.waitForLoadState();assert.equal(popup.url(),url);assert.equal(await popup.evaluate(()=>window.opener),null);await popup.close();
   if(isModal){assert(await page.locator(`#news-detail-${id}`).isVisible());await page.locator(`#news-detail-${id} .wc-actions button`).click();}
  }
  await page.goto(base+'/system/news/edit?id='+id);await page.locator('.jodit-wysiwyg').waitFor();await page.locator('#news-link').fill('');await page.getByRole('button',{name:'Speichern',exact:true}).click();await page.waitForURL(/saved=1/).catch(async e=>{await shot('save-failure');console.log(await page.locator('main').innerText());throw e;});assert.equal(await page.locator('#news-link').inputValue(),'');
  await page.goto(base+'/system/news/show?id='+id);assert.equal(await page.locator('article a[target="_blank"]').count(),0);await shot('detail-no-link');
  assert.deepEqual(errors,[]);console.log('PASS',width,'layout, create/reload, URL validation, new tab in dashboard/list/detail, opener isolation, clear link');await context.close();
 }}finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
