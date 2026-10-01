'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
 try {
  const page=await browser.newPage();
  await page.route('http://header.test/**',route=>{
   const pathname=new URL(route.request().url()).pathname;
   return pathname==='/'?route.fulfill({contentType:'text/html',body:'<!doctype html>'}):route.fulfill({path:'public'+pathname});
  });
  await page.goto('http://header.test/');
  const cases=[{title:'Angebote',subtitle:''},{title:'Angebot AN26-01234',subtitle:'Transportangebot',actions:true},{title:'Kunde mit einer ausführlichen Firmenbezeichnung',subtitle:'Unternehmensdetails und Ansprechpartner',actions:true},{title:'Langer Titel '.repeat(30),subtitle:'Langer beschreibender Text. '.repeat(30),actions:true}];
  await page.setContent('<body class="wc-design-system">'+cases.map(c=>`<main class="uk-container w-container"><header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="w-page-kicker wc-page-header__kicker">Verwaltung</div><h1 class="w-page-title wc-page-header__title">${c.title}</h1>${c.subtitle?`<p class="w-page-subtitle wc-page-header__subtitle">${c.subtitle}</p>`:''}</div>${c.actions?'<div class="wc-page-header__actions"><a class="wc-button" href="#">In neuem Tab öffnen</a><button class="wc-button">Schließen</button></div>':''}</header></main>`).join('')+'</body>');
  for(const file of ['public/vendor/uikit/uikit.min.css','public/assets/admin/admin-pro.css','public/assets/design-system/wc-design-system.css'])await page.addStyleTag({url:'http://header.test/'+file.slice(7)});
  assert.equal(await page.evaluate(async()=>{const image=new Image();image.src='/assets/branding/wenzel-icon-watermark.svg';await image.decode();return image.naturalWidth>0;}),true,'Watermark asset loads');
  for(const width of [1920,1280,960,768,390,320]) {
   await page.setViewportSize({width,height:1000});
   const watermark=await page.locator('main > header').first().evaluate(el=>{const s=getComputedStyle(el);return {image:s.backgroundImage,size:s.backgroundSize,repeat:s.backgroundRepeat};});
   assert.ok(watermark.image.includes('wenzel-icon-watermark.svg'),'Wenzel watermark at '+width);
   assert.equal(watermark.size,'auto 280px','Oversized icon preserves its proportions');
   assert.equal(watermark.repeat,'no-repeat');
   const headers=await page.locator('main > header').evaluateAll(nodes=>nodes.map(el=>({height:el.getBoundingClientRect().height,scroll:el.scrollHeight,client:el.clientHeight,wide:el.scrollWidth>el.clientWidth+1,overflow:getComputedStyle(el).overflowY})));
   assert.deepEqual(headers.map(h=>h.height),cases.map(()=>width>960?160:220),'Equal page header heights at '+width);
   assert.ok(headers.every(h=>!h.wide),'No horizontal header overflow at '+width);
   if(width>960) assert.ok(headers.at(-1).scroll>headers.at(-1).client&&headers.at(-1).overflow==='auto','Desktop long content remains scrollable');
   else assert.ok(headers.every(h=>h.scroll<=h.client+1&&h.overflow==='clip'),'Mobile headers have no internal scroll area at '+width);
   const last=page.locator('main > header').last();
   await last.locator('button').evaluate(el=>el.blur());
   await last.locator('button').focus();
   const reachable=await last.evaluate(el=>{const header=el.getBoundingClientRect(),button=el.querySelector('button').getBoundingClientRect();return button.top>=header.top&&button.bottom<=header.bottom;});
   assert.ok(reachable,'Keyboard focus exposes actions even with long content at '+width);
   if(width===1280||width===390)await page.locator('main > header').first().screenshot({path:'/tmp/weconnect-header-watermark-'+width+'.png'});
  }
  console.log('Global page headers: identical heights, long content and keyboard access checked from 320 to 1920 px.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
