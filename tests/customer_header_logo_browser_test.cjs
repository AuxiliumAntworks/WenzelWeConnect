'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
(async()=>{
 const root=process.env.HEADER_ROOT||path.resolve(__dirname,'..'),evidence=process.env.HEADER_EVIDENCE||'/private/tmp/weconnect-customer-header-evidence';fs.mkdirSync(evidence,{recursive:true});
 const browser=await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
 try{
 const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.route('**/*',route=>{
  const u=new URL(route.request().url());
  if(u.pathname.startsWith('/system/workspace/'))return route.fulfill({json:{items:[],revision:'0',unavailable:[],date:'15.10.2026'}});
  if(u.pathname==='/synthetic-logo.svg')return route.fulfill({contentType:'image/svg+xml',body:'<svg xmlns="http://www.w3.org/2000/svg" width="440" height="72" viewBox="0 0 440 72"><rect width="440" height="72" fill="white"/><text x="8" y="46" fill="#4eae78" font-family="Arial" font-size="34" font-weight="bold">MUSTERUNTERNEHMEN</text></svg>'});
  if(u.pathname==='/system/customers/show')return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/customer_header_preview.php')],{env:{...process.env,HEADER_ROOT:root,HEADER_LOGO:u.searchParams.get('logo'),HEADER_LONG:u.searchParams.get('long'),HEADER_HELP:u.searchParams.get('help')}}).toString()});
  const f=process.env.HEADER_BEFORE && u.pathname==='/assets/design-system/wc-design-system.css' ? path.join(process.env.HEADER_BASELINE,'public',u.pathname) : path.join(root,'public',u.pathname);return fs.existsSync(f)&&fs.statSync(f).isFile()?route.fulfill({path:f}):route.abort();
 });
 const report=[];
 for(const width of [1920,1440,1024,960,768,390,320])for(const logo of [0,1])for(const long of [0,1])for(const help of [0,1]){
  await page.setViewportSize({width,height:800});await page.goto(`http://header.test/system/customers/show?id=1&logo=${logo}&long=${long}&help=${help}`);await page.locator('header .wc-pin-action').waitFor();await page.evaluate(()=>document.fonts.ready);
  const h=page.locator('header.wc-page-header');
  const g=await h.evaluate(h=>{const rect=e=>{const r=e.getBoundingClientRect();return{x:r.x,y:r.y,right:r.right,bottom:r.bottom,width:r.width,height:r.height}};return{header:rect(h),scroll:h.scrollHeight,client:h.clientHeight,wide:h.scrollWidth>h.clientWidth+1,items:[...h.querySelectorAll('.wc-page-header__kicker,.wc-page-header__title,.wc-page-header__subtitle,.w-page-header-logo,.wc-page-header__back,.wc-pin-action,.w-help-context-button')].map(e=>({name:e.className,...rect(e)}))}});
  const context=JSON.stringify({width,logo,long,help,g});
  assert.equal(g.header.height,width>960?160:220,context);if(!process.env.HEADER_BEFORE)assert.equal(g.wide,false,context);
  if(width<=960&&!process.env.HEADER_BEFORE)assert.ok(g.scroll<=g.client+1,context);
  if(!process.env.HEADER_BEFORE){
   assert.equal(await h.locator('.wc-page-header__actions img').count(),0,context);
   for(let i=0;i<g.items.length;i++){
    const a=g.items[i];assert.ok(a.x>=g.header.x&&a.right<=g.header.right+1&&a.y>=g.header.y&&(a.bottom<=g.header.bottom+1||(width>960&&(a.name.includes("__title")||a.name.includes("__subtitle")))),context);
    for(const b of g.items.slice(i+1)) {if(!logo)continue;if(width<=960&&(a.name.includes('__kicker')||b.name.includes('__kicker')))continue;assert.ok(a.right<=b.x+1||b.right<=a.x+1||a.bottom<=b.y+1||b.bottom<=a.y+1,context);}
   }
  }
  assert.equal(await h.locator('.wc-page-header__back').count(),1);assert.equal(await h.locator('.wc-page-header__back').getAttribute('href'),'/system/customers');
  await h.locator('.wc-page-header__back').focus();assert.ok(await h.locator('.wc-page-header__back').evaluate(e=>document.activeElement===e));
  assert.equal(await h.locator('img').count(),logo);
  if(logo){assert.ok(await h.locator('img').evaluate(e=>e.complete&&e.naturalWidth>0));assert.ok((await h.locator('img').getAttribute('alt')).endsWith(' \"Logo\"'));}
  if(logo&&long&&width<=960)assert.equal(await h.locator('.wc-page-header__title[data-header-title-tooltip]').count(),1);
  await h.locator('.wc-page-header__back').evaluate(e=>e.blur());
  if([1440,390,320].includes(width)&&help&&(!long||width===320))await h.screenshot({animations:'disabled',path:path.join(evidence,`header-${width}-logo${logo}-long${long}.png`)});
  report.push({width,logo,long,help});
 }
 assert.deepEqual(errors,[]);fs.writeFileSync(path.join(evidence,'cases.json'),JSON.stringify(report,null,2));console.log(`${report.length} customer header cases passed; actual Layout::pageStart, workspace pin, assets and responsive tooltip code.`);
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1});
