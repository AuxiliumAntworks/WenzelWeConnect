const {chromium}=require(process.env.PLAYWRIGHT_MODULE),assert=require('node:assert/strict'),fs=require('node:fs');
(async()=>{
 const browser=await chromium.launch({headless:true,channel:'chrome'});
 try{
 const baseline=process.argv.includes('--before');const page=await browser.newPage({viewport:{width:1440,height:1000}});const errors=[];page.on('pageerror',e=>errors.push(e.message));
 const base='http://127.0.0.1:8099/system/tools/freight-converter';
 for(const actor of baseline?[7]:[7,8,9])for(const width of [1440,390]){
  await page.setViewportSize({width,height:1000});await page.goto(base+'/templates?actor='+actor);
  const cards=page.locator('article.wc-section');assert((await cards.count())>=23);await page.locator('[data-customer-link] svg').first().waitFor();
  const names=await cards.locator('h2').allTextContents();
  if(!baseline){
   const sorted=[...names].sort(new Intl.Collator('de-AT',{sensitivity:'base'}).compare);assert.deepEqual(names,sorted,'Alphabetical overview');
   for(const card of await cards.all()){
    const a=card.locator('.wc-section__header a');assert.equal(await a.count(),1);assert.equal(await card.locator('.wc-section__body a').count(),0);
    assert.match(await a.getAttribute('aria-label'),actor===8?/^Anzeigen ·/:/^Anzeigen \/ bearbeiten ·/);assert.equal(await a.locator('svg').count(),1);
    const b=await a.boundingBox(),h=await card.locator('.wc-section__header').boundingBox(),t=await card.locator('h2').boundingBox(),badge=await card.locator('[data-customer-link]').boundingBox();
    assert(b.width>=44&&b.height>=44);assert(b.x>=t.x+t.width-1);assert(b.x>=badge.x+badge.width-1);assert(b.x+b.width<=h.x+h.width);assert(h.x+h.width-(b.x+b.width)<25);
   }
   const custom=page.locator('article a[href*="/templates/document?id="]');
   if(await custom.count()){await custom.first().click();await page.waitForURL('**/templates/document?id=*');assert.equal(await page.locator('#document-save').count(),actor===8?0:1);await page.goBack();}
   const link=page.locator('article a[href$="id=zellstoff-poels"]');await link.scrollIntoViewIfNeeded();await link.focus();assert(await link.evaluate(e=>e===document.activeElement));await page.keyboard.press('Tab');await page.keyboard.press('Shift+Tab');assert(await link.evaluate(e=>e.matches(':focus-visible')));assert.notEqual(await link.evaluate(e=>getComputedStyle(e).boxShadow),'none');await page.getByText(actor===8?'Anzeigen':'Anzeigen / bearbeiten',{exact:true}).last().waitFor();
   await link.click();await page.waitForURL('**?id=zellstoff-poels');assert.equal(await page.getByRole('button',{name:'Vorlage speichern',exact:true}).count(),actor===8?0:1);await page.goBack();
  }
  assert.equal(await page.locator('.wc-page-header__back').count(),1);assert.equal(await page.evaluate(()=>Math.max(document.documentElement.scrollWidth,document.body.scrollWidth)),width);
  await page.evaluate(()=>window.scrollTo(0,0));await page.screenshot({path:'evidence/'+(baseline?'before':'after')+'-'+actor+'-'+width+'.png',fullPage:true});
 }
 const res=await page.request.get(base+'/state?actor=7');assert.equal(res.status(),200);const state=await res.json();const order=state.templates.filter(t=>!t.custom).map(t=>t.id);
 if(baseline)fs.writeFileSync('evidence/recognition-order.json',JSON.stringify(order));else assert.deepEqual(order,JSON.parse(fs.readFileSync('evidence/recognition-order.json')));
 assert.deepEqual(errors,[]);console.log((baseline?'Before':'After')+': OK — desktop/mobile, header back, alphabetical order, links, icons, permissions, focus, overflow and recognition order');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
