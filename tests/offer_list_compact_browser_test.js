'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
 try {
  const page=await browser.newPage({viewport:{width:1440,height:1000}});
  await page.route('**/*',route=>{
   const url=new URL(route.request().url());
   if(url.pathname==='/system/offers')return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[path.join(__dirname,'support/offer_list_filters_page.php'),url.search.slice(1)])});
   const file=path.join(__dirname,'../public',url.pathname);
   return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  for(const approval of [false,true]) {
   await page.goto('http://offers.test/system/offers?layout_rows=1'+(approval?'&approval=1':''));
   assert.equal(await page.locator('.wc-company-picker__hint').isVisible(),false,'No idle hint in offer filters');
   assert.equal(await page.locator('.w-offer-list-table thead th').count(),7);
   assert.equal(await page.locator('.w-offer-list-table thead th').nth(1).textContent(),'Inh.');
   assert.equal(await page.locator('#offer-1 > td').count(),7);
   assert.deepEqual(await page.locator('#offer-1 .w-offer-list-description > div').allTextContents(),['Musterkunde Logistik GmbH','Herbstprojekt | Transportangebot']);
   for(const width of [1440,1024,768]) {
    await page.setViewportSize({width,height:1000});
    const data=await page.locator('#offer-1').evaluate(row=>{
     const status=row.querySelector('.w-offer-list-status > .uk-label').getBoundingClientRect();
     const buttons=[...row.querySelectorAll('.w-offer-list-actions a')].map(e=>e.getBoundingClientRect().toJSON());
     const validity=row.querySelector('.w-offer-list-valid-until');
     const range=document.createRange();range.selectNodeContents(validity);
     const pdf=row.querySelector('.w-offer-list-status-row > a[href*="/offers/pdf?"]').getBoundingClientRect().toJSON();
     return {pdf,statusTop:status.top,statusBottom:status.bottom,statusLeft:status.left,statusRight:status.right,buttons,padding:[...row.querySelectorAll('td.wc-owner-cell')].map(e=>[getComputedStyle(e).paddingLeft,getComputedStyle(e).paddingRight]),date:validity.textContent,dateLines:range.getClientRects().length};
    });
    assert.equal(data.buttons.length,approval?3:2,'PDF nicht mehr in der Aktionszeile');
    // Nutzerauftrag 12.11.2026: PDF-Icon links vom Status, vertikal mit dem Status überlappend.
    assert.ok(data.pdf.right<=data.statusLeft,'PDF links vom Status at '+width);
    assert.ok(data.pdf.y<data.statusBottom && data.pdf.y+data.pdf.height>data.statusTop,'PDF auf Höhe des Status at '+width);
    assert.ok(data.pdf.y+data.pdf.height<=Math.min(...data.buttons.map(b=>b.y))+1,'PDF über der Aktionszeile at '+width);
    assert.ok(data.buttons.every(b=>Math.abs(b.y-data.buttons[0].y)<1),'Buttons share one row at '+width);
    assert.ok(data.buttons.every(b=>b.y>=data.statusBottom),'Status is above buttons');
    assert.ok(Math.abs(data.buttons[0].left-data.statusLeft)<1 && Math.abs(data.buttons.at(-1).right-data.statusRight)<1,'Buttons align with badge edges');
    assert.ok(data.buttons.every(b=>Math.abs(b.width-data.buttons[0].width)<1),'Buttons have equal width');
    assert.deepEqual(data.padding,[['5px','5px'],['5px','5px'],['5px','5px']]);
    assert.equal(data.date,'gültig bis 05.10.2026');assert.equal(data.dateLines,1,'Validity stays on one line');
   }
   await page.setViewportSize({width:1440,height:1000});
   if(!approval)await page.screenshot({path:'/tmp/weconnect-offer-list-compact.png'});
   await page.setViewportSize({width:390,height:1000});
   assert.equal(await page.locator('.w-mobile-offer-summary').isVisible(),true);
   assert.equal(await page.locator('.w-mobile-list-summary__subtitle').innerText(),'Herbstprojekt | Transportangebot');
   assert.equal(await page.locator('.w-mobile-list-action-cell').isVisible(),false);
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'Mobile has no overflow');
  }
  for(const width of [1440,390,320]) {
   await page.setViewportSize({width,height:1000});
   const badge=page.locator(width>760?'.w-offer-list-status > .uk-label':'.w-mobile-offer-summary__status > .uk-label');
   for(const label of ['Entwurf','Versendet','Angenommen','Freigabe ausständig','Änderung angefordert','Sehr lange individuelle Statusbezeichnung']) {
    await badge.evaluate((el,text)=>{el.textContent=text;},label);
    assert.equal((await badge.boundingBox()).width,150,'Equal badge width: '+label+' at '+width);
    assert.equal(await badge.evaluate(el=>el.scrollWidth<=el.clientWidth),true,'Long status remains inside badge');
    if(width<=760)assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'No mobile overflow');
   }
  }
  for(const allowed of [false,true]) {
   await page.goto('http://offers.test/system/offers?layout_rows=1'+(allowed?'&sales_access=1':''));
   assert.equal(await page.locator('.w-offer-list-table thead th').count(),allowed?8:7);
   assert.equal(await page.locator('.w-offer-list-potential').count(),allowed?2:0);
   if(allowed) {
    for(const width of [1440,390]) {
     await page.setViewportSize({width,height:1000});
     const potential=page.locator('.w-offer-list-potential:visible');
     assert.match(await potential.innerText(),/€ 25T pro Monat \| 75%/);
     assert.equal(await potential.locator('strong').count(),0,'Potential is not bold');
     assert.equal(await potential.locator('span').evaluate(el=>getComputedStyle(el).fontWeight),'400');
    }
   } else assert.doesNotMatch(await page.content(),/€ 25T|75%/,'No hidden financial values');
  }
  for(const length of [49,50,51,80]) {
   await page.goto('http://offers.test/system/offers?layout_rows=1&title_length='+length);
   const expected='Herbstprojekt | '+(length>50?'Ä'.repeat(49)+'…':'Ä'.repeat(length));
   for(const selector of ['.w-offer-list-title','.w-mobile-list-summary__subtitle']) {
    assert.equal(await page.locator(selector).textContent(),expected,'Title limit '+length);
    if(length>50)assert.equal(await page.locator(selector+' [title]').getAttribute('title'),'Ä'.repeat(length),'Full title available in tooltip');
   }
  }
  // Widerrufszusatz (06.11.2026) als eigene Zeile: darf die Datumsspalte nicht verbreitern und die Karte nicht überlaufen.
  for(const text of ['und bis auf Widerruf','Widerruf bei veränderter Marktlage, Treibstoffpreisen oder Mautänderungen ausdrücklich vorbehalten']) {
   await page.goto('http://offers.test/system/offers?layout_rows=1&sales_access=1&revocation='+encodeURIComponent(text));
   for(const width of [1440,1280]) {
    await page.setViewportSize({width,height:1000});
    const r=await page.locator('#offer-1').evaluate(row=>{const card=row.closest('.w-table-card'),v=row.querySelector('.w-offer-list-valid-until'),range=document.createRange();range.selectNodeContents(v);
     return {fits:card.scrollWidth<=card.clientWidth,valid:v.textContent,lines:range.getClientRects().length,rev:row.querySelector('.w-offer-list-valid-until-revocation')?.textContent};});
    assert.equal(r.valid,'gültig bis 05.10.2026','Date line unchanged');assert.equal(r.lines,1,'Date stays one line');
    assert.equal(r.rev,text,'Revocation shown below date');assert.ok(r.fits,'Offer table fits its card with revocation at '+width);
   }
   await page.setViewportSize({width:390,height:1000});
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'Mobile has no overflow with revocation');
  }
  await page.goto('http://offers.test/system/offers?layout_rows=1&no_project=1');
  assert.deepEqual(await page.locator('#offer-1 .w-offer-list-description > div').allTextContents(),['Musterkunde Logistik GmbH','Transportangebot']);
  await page.goto('http://offers.test/system/offers');
  assert.equal(await page.locator('td[colspan]').getAttribute('colspan'),'7');
  console.log('Compact offer list: team spacing, stacked status, single action row, one-line date, approval/mobile/empty states passed.');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
