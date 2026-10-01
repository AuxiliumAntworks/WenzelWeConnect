'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
const root=path.join(__dirname,'..');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
 try{
  const context=await browser.newContext({viewport:{width:1440,height:1000}});let failNext=false;const searches=[];
  await context.route('**/*',async route=>{
   const url=new URL(route.request().url());
   if(url.pathname.startsWith('/assets/')||url.pathname.startsWith('/vendor/')){
    const file=path.join(root,'public',url.pathname);return route.fulfill({contentType:file.endsWith('.css')?'text/css':'text/javascript',body:fs.readFileSync(file)});
   }
   searches.push({url,ajax:route.request().headers()['x-requested-with']});
   if(failNext){failNext=false;return route.fulfill({status:500,body:'Simulated failure'});}
   if(url.searchParams.get('q')==='Müller')await new Promise(resolve=>setTimeout(resolve,350));
   const html=execFileSync('php',[path.join(__dirname,'support/tender_list_page.php'),url.search.slice(1)],{encoding:'utf8'});
   await route.fulfill({contentType:'text/html; charset=utf-8',body:html});
  });
  const page=await context.newPage();page.setDefaultTimeout(15000);const errors=[];page.on('pageerror',error=>errors.push(error.message));
  await page.goto('https://fixture.invalid/system/tenders?page=2&per_page=25&sort=created_desc&customer_id=42&send_reminders=1');
  assert.equal(await page.locator('[data-tender-category]').count(),await page.locator('.w-tender-list-item').count(),'Each list entry shows its tender type');
  const input=page.locator('#tenderLiveSearchInput'),status=page.locator('#tenderLiveSearchStatus'),sort=page.locator('#tenderLiveSearchSort');
  const before=searches.length;
  await input.fill('M');await input.fill('Mü');await input.fill('Özlem');
  await page.waitForFunction(()=>document.querySelector('#tenderLiveSearchFeedback').textContent==='27 Ausschreibungen gefunden');
  assert.equal(searches.length,before+1,'Typing is debounced');
  const search=searches.at(-1).url;
  assert.equal(search.searchParams.get('page'),'1');assert.equal(search.searchParams.get('per_page'),'25');assert.equal(search.searchParams.get('customer_id'),'42');assert.equal(search.searchParams.has('send_reminders'),false,'Search cannot retrigger reminder action');
  assert.equal(await page.locator('#tenderLiveSearchResults article').count(),25);
  assert.equal(await page.locator('#tenderLiveSearchResults .wc-pagination__meta').first().innerText(),'1–25 von 27','Pagination count refreshed');
  const next=new URL(await page.locator('#tenderLiveSearchResults a[rel="next"]').first().getAttribute('href'),'https://fixture.invalid');
  assert.equal(next.searchParams.get('q'),'Özlem');assert.equal(next.searchParams.get('customer_id'),'42');
  await status.selectOption('won');
  await page.waitForFunction(()=>document.querySelector('#tenderLiveSearchResults').dataset.total==='13');
  await sort.selectOption('created_asc');
  await page.waitForFunction(()=>document.querySelector('.w-tender-list-item__title').textContent==='Özlem Transport 6');
  await input.fill('Nichts gefunden');
  await page.waitForSelector('#tenderLiveSearchResults .w-empty');
  assert.equal(await page.locator('#tenderLiveSearchFeedback').innerText(),'0 Ausschreibungen gefunden');
  // A slower older search must not replace a newer response.
  await input.fill('Müller');await page.waitForTimeout(280);await input.fill('Özlem');
  await page.waitForFunction(()=>document.querySelector('#tenderLiveSearchResults').dataset.total==='13');
  await page.waitForTimeout(400);assert.ok((await page.locator('.w-tender-list-item__title').first().innerText()).startsWith('Özlem'));
  failNext=true;await input.fill('Fehler');
  await page.waitForFunction(()=>document.querySelector('#tenderLiveSearchFeedback').textContent.includes('Livesuche fehlgeschlagen'));
  assert.equal(await page.locator('#tenderLiveSearchResults').getAttribute('aria-busy'),'false');assert.equal(await page.locator('#tenderLiveSearchResults article').count(),13,'Errors retain previous results');
  await input.fill('Özlem');
  // Before the debounce fires, submit uses a normal navigation after a failure.
  await Promise.all([page.waitForNavigation(),page.locator('#tenderLiveSearchForm button[type="submit"]').click()]);
  assert.equal(searches.at(-1).ajax,undefined,'Manual submit falls back to ordinary GET');
  await page.setViewportSize({width:390,height:900});
  const heights=await page.locator('#tenderLiveSearchInput,#tenderLiveSearchStatus,#tenderLiveSearchSort').evaluateAll(fields=>fields.map(field=>field.getBoundingClientRect().height));
  assert.ok(Math.max(...heights)-Math.min(...heights)<=1,'Filter fields retain equal heights on mobile');
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Mobile filters fit viewport');
  await page.goto('https://fixture.invalid/system/tenders?status=_all');
  const types=await page.locator('[data-tender-category]').allTextContents();
  for(const label of ['Jahresausschreibungen','Projektausschreibungen','Ohne Kategorie']) assert(types.some(text=>text.includes(label)),'Tender type visible: '+label);
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Tender types fit mobile viewport');
  assert.equal(await page.locator('.w-tender-list-item > :first-child').first().getAttribute('class'),'w-tender-list-item__number','Number is the first column');
  assert.equal(await page.locator('.w-tender-list-item__number a').first().innerText(),'80');
  assert.equal(await page.locator('.w-tender-list-item__number').first().innerText(),'80','First column shows only the linked number');
  assert.equal(await page.locator('.w-tender-list-item__number a').first().getAttribute('href'),'/system/tenders/show?id=80');
  assert(!(await page.locator('.w-tender-list-item__created').first().innerText()).includes('#80'),'Number not repeated in creation date');
  assert(types.every(text=>!text.includes('Ausschreibungsart:')),'No redundant category prefix');
  await page.locator('#tenderLiveSearchCategory').selectOption('annual');
  await page.waitForFunction(()=>document.querySelector('#tenderLiveSearchResults').dataset.total==='27');
  assert((await page.locator('[data-tender-category]').allTextContents()).every(text=>text.trim()==='Jahresausschreibungen'));
  assert((await page.locator('a[rel="next"]').first().getAttribute('href')).includes('category_code=annual'),'Pagination retains category');
  await page.locator('#tenderLiveSearchCategory').selectOption('project');
  await page.waitForFunction(()=>Array.from(document.querySelectorAll('[data-tender-category]')).every(el=>el.textContent.trim()==='Projektausschreibungen'));
  assert.equal(await page.locator('#tenderLiveSearchCategory option[value="spot"]').innerText(),'Spot-Ausschreibung');
  await page.locator('#tenderLiveSearchCategory').selectOption('spot');
  await page.waitForFunction(()=>document.querySelector('#tenderLiveSearchResults').dataset.total==='0');
  await page.locator('#tenderLiveSearchCategory').selectOption('_none');
  await page.waitForFunction(()=>document.querySelector('#tenderLiveSearchResults').dataset.total==='26');
  assert((await page.locator('[data-tender-category]').allTextContents()).every(text=>text.trim()==='Ohne Kategorie'));
  await page.locator('#tenderLiveSearchCategory').selectOption('');
  await page.waitForFunction(()=>document.querySelector('#tenderLiveSearchResults').dataset.total==='80');
  await page.goto('https://fixture.invalid/system/tenders?status=_all&sales_access=1');
  assert.equal(await page.locator('form[action="/system/tenders/delete"]').count(),0,'No delete in overview even for superadmin');
  assert.equal(await page.locator('.w-tender-list-item__actions [uk-icon="pencil"]').count(),25);
  await page.locator('.w-tender-list-item__actions [uk-icon="pencil"] svg').first().waitFor({state:'visible'});
  assert.equal(await page.locator('.w-tender-list-item__actions').first().innerText(),'','Icon-only action');
  assert.equal(await page.locator('.w-tender-list-potential').first().innerText(),'€ 300T pro Jahr | 25%');
  for (const width of [1440,1024,768,390]) {
    await page.setViewportSize({width,height:1000});
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'List fits '+width);
    const positions=await page.locator('.w-tender-list-item').first().evaluate(row=>({row:row.getBoundingClientRect().toJSON(),action:row.querySelector('.w-tender-list-item__actions a').getBoundingClientRect().toJSON(),title:row.querySelector('.w-tender-list-item__main').getBoundingClientRect().toJSON()}));
    assert.ok(positions.action.right>positions.row.right-40,'Pencil stays right aligned');
    assert.ok(positions.action.width<=46,'Compact icon button');
    if(width>=1024)assert.ok(positions.title.width<400,'Narrow title column');
  }
  await page.screenshot({path:'/tmp/weconnect-tender-planning-mobile.png'});
  await page.setViewportSize({width:1440,height:1000});
  await page.screenshot({path:'/tmp/weconnect-tender-planning-desktop.png'});
  await page.goto('https://fixture.invalid/system/tenders?status=_all');
  assert.equal(await page.locator('.w-tender-list-potential').count(),0,'No planning without permission');
  await page.goto('https://fixture.invalid/system/tenders');
  for (const [label,signal] of [['Kritisch','red'],['Demnächst','yellow'],['Im Zeitplan','green'],['Abgeschlossen','grey']]) {
    await page.getByRole('link',{name:label,exact:true}).click();
    await page.waitForFunction(value=>new URL(location.href).searchParams.get('signal')===value,signal);
    assert.ok(await page.locator('.w-tender-list-item').count()>0);
    assert.equal(await page.locator('.w-tender-list-item:not(.signal-'+signal+')').count(),0,'Correct signal across results');
    assert.equal(await page.getByRole('link',{name:label,exact:true}).getAttribute('aria-current'),'true');
    if(signal==='grey')assert.equal(await page.locator('#tenderLiveSearchStatus').inputValue(),'_all','Completed includes won');
    const nextLink=page.locator('#tenderLiveSearchResults a[rel="next"]').first();
    if(await nextLink.count())assert.equal(new URL(await nextLink.getAttribute('href'),'https://fixture.invalid').searchParams.get('signal'),signal);
  }
  await page.getByRole('link',{name:'Abgeschlossen',exact:true}).click();
  await page.waitForFunction(()=>new URL(location.href).searchParams.get('signal')==='');
  assert.equal(await page.getByRole('link',{name:'Alle',exact:true}).getAttribute('aria-current'),'true','Second click clears signal');
  await page.getByRole('link',{name:'Kritisch',exact:true}).click();
  await page.waitForFunction(()=>new URL(location.href).searchParams.get('signal')==='red');
  await page.locator('#tenderLiveSearchCategory').selectOption('project');
  await page.waitForFunction(()=>new URL(location.href).searchParams.get('category_code')==='project');
  assert.equal(new URL(page.url()).searchParams.get('signal'),'red','Signal retained during other filters');
  const rowList='https://fixture.invalid/system/tenders?tenant=7&status=_all&long=1';
  for(const width of [1440,390]) {
    await page.setViewportSize({width,height:1000});
    for(const selector of ['.w-tender-list-item__customer','.w-tender-list-item__deadline strong','.w-tender-list-item__metrics','.wc-owner-avatar']) {
      await page.goto(rowList);
      const row=page.locator('.w-tender-list-item').first();
      const target=new URL(await row.locator('.w-tender-list-item__actions a').getAttribute('href'),page.url()).href;
      await row.locator(selector).first().click();
      await page.waitForURL(target);
    }
    await page.goto(rowList);
    const row=page.locator('.w-tender-list-item').first();
    assert.equal(await row.getAttribute('role'),'link');
    await row.hover({position:{x:5,y:5}});
    assert.equal(await row.evaluate(el=>getComputedStyle(el).cursor),'pointer');
    await page.waitForFunction(()=>getComputedStyle(document.querySelector('.w-tender-list-item')).backgroundColor==='rgb(231, 242, 255)');
    assert.equal(await row.evaluate(el=>getComputedStyle(el).backgroundColor),'rgb(231, 242, 255)','Shared blue hover');
    await page.screenshot({path:'/tmp/weconnect-tender-row-hover-'+width+'.png'});
    await row.click({position:{x:5,y:5}});
    await page.waitForURL(url=>url.pathname==='/system/tenders/show'&&url.searchParams.get('tenant')==='7'&&url.searchParams.get('id')==='80');
    for(const key of ['Enter','Space']) {
      await page.goto(rowList);
      await row.focus();
      assert.equal(await row.evaluate(el=>getComputedStyle(el).outlineStyle),'solid','Visible keyboard focus');
      await page.keyboard.press(key);
      await page.waitForURL(url=>url.pathname==='/system/tenders/show'&&url.searchParams.get('tenant')==='7'&&url.searchParams.get('id')==='80');
    }
    await page.goto(rowList);
    // A distinct direct action must keep its own destination.
    await row.locator('.w-tender-list-item__actions a').evaluate(el=>el.href='/system/tenders/edit?tenant=7&id=80');
    await row.locator('.w-tender-list-item__actions a').click();
    await page.waitForURL('**/system/tenders/edit?tenant=7&id=80');
  }
  await page.goto(rowList);
  await page.locator('#tenderLiveSearchInput').fill('Özlem');
  await page.waitForFunction(()=>document.querySelector('#tenderLiveSearchFeedback').textContent==='40 Ausschreibungen gefunden');
  assert.equal(await page.locator('article.w-row-link-enabled').count(),25,'Live-search replacements retain row navigation');
  await page.locator('.w-tender-list-item__deadline').first().click();
  await page.waitForURL(url=>url.pathname==='/system/tenders/show'&&url.searchParams.get('tenant')==='7'&&url.searchParams.get('id')==='80');
  assert.deepEqual(errors,[]);
  console.log('tender list browser tests passed');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
