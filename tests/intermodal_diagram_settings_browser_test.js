'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});try{
 const page=await browser.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.route('**/*',route=>{const u=new URL(route.request().url());if(u.pathname==='/settings')return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/intermodal_diagram_settings_page.php')])});const file=path.join(__dirname,'../public',u.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();});
 await page.goto('http://icons.test/settings');
 for(const mode of ['truck','train']){
  const preview=page.locator('#preview-intermodal-'+mode+' img');await preview.evaluate(img=>img.decode());assert.ok(await preview.evaluate(img=>img.naturalWidth>0));
  const field=page.locator('[name="pdf_intermodal_'+mode+'_icon_file"]');
  await field.setInputFiles({name:mode+'.svg',mimeType:'image/svg+xml',buffer:Buffer.from('<svg xmlns="http://www.w3.org/2000/svg" width="120" height="30"><rect width="120" height="30" fill="green"/></svg>')});
  assert.match(await preview.getAttribute('src'),/^blob:/);await preview.evaluate(img=>img.decode());
 }
 await page.evaluate(()=>{window.saved=false;document.querySelector('form').addEventListener('submit',e=>{e.preventDefault();window.saved=true;});});
 await page.locator('button[type=submit]').click();assert.equal(await page.evaluate(()=>window.saved),true);
 for (const width of [1440,390]) {await page.setViewportSize({width,height:950});await page.screenshot({path:'/private/tmp/intermodal-icons-settings-'+width+'.png'});const overflow=await page.evaluate(()=>Array.from(document.querySelectorAll('body *')).filter(e=>e.getBoundingClientRect().right>innerWidth+1).map(e=>[e.tagName,e.className,Math.round(e.getBoundingClientRect().right)]));assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'No horizontal overflow: '+JSON.stringify(overflow));}
 assert.deepEqual(errors,[]);console.log('intermodal diagram settings browser tests passed');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});
