'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});try{
 let saved=null,pdfRows=null,failPdf=false,pdfCustomerId=null,pdfMapId=null;const saveIds=[];
 const page=await browser.newPage({viewport:{width:1440,height:1000}}),errors=[],countries=[];page.on('pageerror',e=>errors.push(e.message));
 await page.route('**/*',route=>{const url=new URL(route.request().url());
  if(url.hostname==='tile.openstreetmap.org')return route.fulfill({contentType:'image/png',body:Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a9N8AAAAASUVORK5CYII=','base64')});
  if(url.pathname==='/system/tools/address-map')return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/address_map_page.php')])});
  if(url.pathname.endsWith('/customers'))return route.fulfill({json:{items:[{id:1,name:'Müller & Söhne',subline:'K00130 · 1010 Wien'}]}});
  if(url.pathname.endsWith('/saved'))return route.fulfill({json:url.searchParams.has('id')?{map:saved}:{items:saved?[saved]:[]}});
  if(url.pathname.endsWith('/save')||url.pathname.endsWith('/pdf')){
   const data={};const pattern=/name="([^"]+)"\r\n\r\n([\s\S]*?)\r\n--/g;let m;while((m=pattern.exec(route.request().postData())))data[m[1]]=m[2];
   if(url.pathname.endsWith('/save')){saveIds.push(Number(data.map_id));saved={id:19,customer_id:Number(data.customer_id),customer_name:'Müller & Söhne',title:data.title,rows:JSON.parse(data.rows),source:JSON.parse(data.source_json),created_at:'2026-09-14 12:00:00'};return route.fulfill({json:{id:19}});}
   pdfRows=JSON.parse(data.rows);pdfMapId=Number(data.map_id);pdfCustomerId=Number(data.customer_id);
   return failPdf?route.fulfill({status:422,json:{error:'Kartengrundlage nicht erreichbar'}}):route.fulfill({contentType:'application/pdf',body:Buffer.from('%PDF-1.4\n%%EOF')});
  }
  if(url.pathname.endsWith('/prepare')||url.pathname.endsWith('/locate')){
   const data={};const body=route.request().postData();const pattern=/name="([^"]+)"\r\n\r\n([\s\S]*?)\r\n--/g;let m;while((m=pattern.exec(body)))data[m[1]]=m[2];
   const action=url.pathname.split('/').pop();if(action==='locate')countries.push(data.country);
   return route.fulfill({contentType:'application/json',body:execFileSync('php',[path.join(__dirname,'support/address_map_api.php'),action],{input:JSON.stringify(data)})});
  }
  const file=path.join(__dirname,'../public',url.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
 });
 await page.goto('http://map.test/system/tools/address-map');assert.equal(await page.locator('[name=country]').inputValue(),'AT');
 await page.locator('[name=list]').fill('PLZ\tOrt\tLand\tName des Standortes\n1010\tWien\tAT\tZentrale\n80331\tMünchen\tDE\tLager\n1010\tWien\t\tZweite Adresse\n1010\tFalsch\tAT\tPrüfen');
 await page.locator('[type=submit]').click();await page.waitForFunction(()=>document.querySelector('[data-map-status]').textContent.startsWith('Fertig.'));
 assert.equal(await page.locator('[data-country-filter] option[value=AT]').textContent(),'Österreich');
 assert.equal(await page.locator('[data-country-filter] option[value=DE]').textContent(),'Deutschland');
 const markerCanvas=page.locator('[data-map-canvas] .leaflet-overlay-pane canvas');
 async function assertVisiblePoints(){
  await page.waitForFunction(()=>{const c=document.querySelector("[data-map-canvas] .leaflet-overlay-pane canvas");return c&&Math.abs(c.getBoundingClientRect().width-parseFloat(c.style.width))<.01;});
  const geometry=await markerCanvas.evaluate(canvas=>({width:canvas.getBoundingClientRect().width,expected:parseFloat(canvas.style.width),maxWidth:getComputedStyle(canvas).maxWidth}));
  assert.ok(geometry.width>0,'Marker canvas must have a visible width with admin styles');
  assert.equal(geometry.width,geometry.expected,'Leaflet marker canvas must keep its calculated width');
  assert.equal(geometry.maxWidth,'none','Responsive media rules must not constrain the marker canvas');
  await page.waitForFunction(()=>{const c=document.querySelector('[data-map-canvas] .leaflet-overlay-pane canvas');const pixels=c.getContext('2d').getImageData(0,0,c.width,c.height).data,xs=new Set();for(let i=0;i<pixels.length;i+=4)if(pixels[i+3]>100 && pixels[i+1]>pixels[i] && pixels[i+1]>pixels[i+2])xs.add((i/4)%c.width);let groups=0,last=-10;for(const x of Array.from(xs).sort((a,b)=>a-b)){if(x-last>3)groups++;last=x;}return groups===2;});
 }
 await assertVisiblePoints();
 assert.deepEqual(countries,['AT','DE']);assert.match(await page.locator('[data-map-status]').innerText(),/4 Einträge · 3 eingezeichnet · 1 zu prüfen/);
 assert.equal(await page.locator('[data-result-rows] tr').count(),4);await page.locator('[data-result-rows] button').first().click();await page.locator('.leaflet-popup-content').waitFor();assert.match(await page.locator('.leaflet-popup-content').innerText(),/2 Einträge/);assert.match(await page.locator('.leaflet-popup-content').innerText(),/Zweite Adresse/);
 await page.locator('.leaflet-popup-close-button').click();
 await page.locator('[data-country-filter]').selectOption('DE');assert.equal(await page.locator('[data-result-rows] tr').count(),1);
 await page.locator('[data-country-filter]').selectOption('');await page.locator('[data-result-filter]').selectOption('problem');assert.match(await page.locator('[data-result-rows]').innerText(),/Ortsname stimmt nicht/);
 await page.locator('[data-result-filter]').selectOption('located');
 for(const width of [1440,390]){await page.setViewportSize({width,height:1000});assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'No page overflow '+width);if(width===1440){const a=await page.locator('[data-map-title]').boundingBox(),b=await page.locator('[data-pdf]').boundingBox();assert.ok(Math.abs(a.y+a.height-b.y-b.height)<2,'Export buttons align with title field '+JSON.stringify({a,b}));}await page.locator('[data-fit]').click();await assertVisiblePoints();await page.screenshot({path:'/private/tmp/address-map-'+width+'.png',fullPage:true});}
 await page.locator('[data-save-map]').click();assert.match(await page.locator('[data-map-status]').innerText(),/Bitte den Kunden/);
 await page.locator('#address-map-customer').fill('Müll');await page.locator('.wc-company-picker__results button').click();
 await page.locator('[data-map-title]').fill('Standorte ÄÖÜ');await page.locator('[data-save-map]').click();await page.waitForFunction(()=>document.querySelector('[data-map-status]').textContent.startsWith('Gespeichert.'));
 assert.equal(await page.locator('[data-map-saved-info] a').getAttribute('href'),'/system/customers/show?id=1#customer-tab-documents');assert.equal(saved.rows.length,4,'Save includes unfiltered results');assert.equal(saved.rows[0].label,'Zentrale');assert.deepEqual(saveIds,[0]);assert.match(page.url(),/map_id=19/);
 await page.locator('[data-save-map]').click();await page.waitForFunction(()=>!document.querySelector('[data-save-map]').disabled);assert.deepEqual(saveIds,[0,19],'Repeated save updates current map');
 await page.locator('[data-saved-maps]').selectOption('19');await page.locator('[data-load-map]').click();await page.waitForFunction(()=>document.querySelector('[data-map-status]').textContent.startsWith('Gespeicherte Karte.'));
 assert.equal(await page.locator('[data-map-title]').inputValue(),'Standorte ÄÖÜ');assert.equal(await page.locator('[data-result-rows] tr').count(),4);
 const downloadPromise=page.waitForEvent('download');await page.locator('[data-pdf]').click();const download=await downloadPromise;assert.equal(download.suggestedFilename(),'adresskarte.pdf');assert.equal(pdfRows.length,4);assert.equal(pdfCustomerId,1,'Selected customer included in PDF request');assert.equal(pdfMapId,19);
 failPdf=true;await page.locator('[data-pdf]').click();await page.waitForFunction(()=>document.querySelector('[data-map-status]').textContent.includes('Kartengrundlage nicht erreichbar'));assert.equal(await page.locator('[data-pdf]').isEnabled(),true);
 assert.equal(await page.locator('[name=list]').inputValue(),saved.source.text.replace(/\r\n/g,'\n'),'Original table restored');
 assert.equal(await page.locator('[name=source]').inputValue(),'list','Loaded data editable as a list');
 const originalRows=JSON.stringify(saved.rows);await page.locator('[name=list]').fill(saved.source.text.replace('Zentrale','Büro Österreich'));
 assert.equal(await page.locator('[data-save-map]').isEnabled(),false);assert.equal(await page.locator('[data-pdf]').isEnabled(),false,'Stale map export prevented after editing');
 await page.locator('[type=submit]').click();await page.waitForFunction(()=>document.querySelector('[data-map-status]').textContent.startsWith('Fertig.'));
 assert.match(await page.locator('[data-result-rows]').innerText(),/Büro Österreich/);assert.equal(JSON.stringify(saved.rows),originalRows,'Unsaved edits leave stored map unchanged');
 failPdf=false;const editedDownload=page.waitForEvent('download');await page.locator('[data-pdf]').click();await editedDownload;assert.equal(pdfMapId,0,'Unsaved recalculated rows exported, not stale saved image');
 await page.locator('[data-save-map]').click();await page.waitForFunction(()=>document.querySelector('[data-map-status]').textContent.startsWith('Gespeichert.'));assert.match(saved.source.text,/Büro Österreich/);assert.deepEqual(saveIds,[0,19,19],'Edited map keeps original ID');
 await page.locator('[data-map-title]').fill('Umbenannte Karte');await page.locator('[data-save-map]').click();await page.waitForFunction(()=>!document.querySelector('[data-save-map]').disabled);assert.equal(saveIds.at(-1),19);assert.equal(saved.title,'Umbenannte Karte');
 await page.reload();await page.waitForFunction(()=>document.querySelector('[data-map-status]').textContent.startsWith('Gespeicherte Karte.'));assert.equal(await page.locator('[data-map-title]').inputValue(),'Umbenannte Karte');
 await page.locator('[data-new-map]').click();assert.ok(!page.url().includes('map_id='));assert.equal(await page.locator('[name=list]').inputValue(),'');assert.equal(await page.locator('[data-save-map]').isEnabled(),false);
 await page.locator('[name=source]').selectOption('customer');await page.locator('#address-map-customer').fill('Müll');await page.locator('.wc-company-picker__results button').click();await page.locator('[type=submit]').click();await page.waitForFunction(()=>document.querySelector('[data-map-status]').textContent.startsWith('Fertig.'));assert.match(await page.locator('[data-result-rows]').innerText(),/Hauptadresse/);await page.locator('[data-save-map]').click();await page.waitForFunction(()=>!document.querySelector('[data-save-map]').disabled);assert.equal(saveIds.at(-1),0,'Explicit new map creates a fresh entry');
 assert.deepEqual(errors,[]);console.log('address map mixed-country, popup, filters, customer and responsive browser tests passed');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});
