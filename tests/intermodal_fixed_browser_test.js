'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});try{
 const page=await browser.newPage({viewport:{width:1440,height:1100}}),errors=[];page.on('pageerror',e=>errors.push(e.message));let result;
 const fixture=path.join(__dirname,'support/intermodal_fixed_page.php');
 await page.route('**/*',route=>{const r=route.request(),u=new URL(r.url());
 if(u.pathname==='/save'){result=JSON.parse(execFileSync('php',[fixture,'save'],{input:r.postData()}));return route.fulfill({contentType:'text/html',body:'Gespeichert'});}
 if(u.pathname==='/fixture')return route.fulfill({contentType:'text/html',body:execFileSync('php',[fixture,u.searchParams.get('mode')||'offer'])});
 if(u.pathname==='/admin/intermodal/road-route')return route.fulfill({json:{ok:true,coords:[[+u.searchParams.get('from_lat'),+u.searchParams.get('from_lng')],[+u.searchParams.get('to_lat'),+u.searchParams.get('to_lng')]]}});
 if(u.pathname==='/admin/intermodal/place-search')return route.fulfill({json:{ok:true,results:[{name:'Übergabe <Test>',label:'Straße 9, Deutschland',street:'Straße 9',zip:'12345',city:'Berlin',country:'DE'}]}});
 if(u.pathname==='/admin/settings/intermodal/proposal')return route.fulfill({json:{coords:[[48,14],[48.04,14.02],[48.1,14.1]]}});
 if(u.hostname==='tile.openstreetmap.org')return route.fulfill({contentType:'image/png',body:Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=','base64')});
 const file=path.join(__dirname,'../public',u.pathname);
 if(fs.existsSync(file)&&fs.statSync(file).isFile()){
  if(u.pathname==='/vendor/leaflet/leaflet.js')return route.fulfill({contentType:'application/javascript',body:fs.readFileSync(file,'utf8')+'\nwindow.drawnLines=[];const originalPolyline=L.polyline;L.polyline=function(c,o){window.drawnLines.push({coords:c,options:o});return originalPolyline(c,o);};'});
  return route.fulfill({path:file});}
 return route.abort();
 });
 await page.goto('http://intermodal.test/fixture');await page.waitForFunction(()=>window.drawnLines?.filter(x=>x.options.color==='#111429').length===2);
 const rails=await page.evaluate(()=>window.drawnLines.filter(x=>x.options.color==='#111429').map(x=>x.coords));assert.deepEqual(rails.map(line=>[line[0],line[20],line[line.length-1]]),[[[48,14],[48.04,14.02],[48.1,14.1]],[[48.1,14.1],[48.13,14.18],[48.2,14.2]]],'Actual stored bends drawn, no straight rail substitutes');
 assert.equal(await page.locator('input[name$="_latitude"],input[name$="_longitude"]').count(),0);
 await page.locator('[name=intermodal_connection_id]').selectOption('2');assert.match(await page.locator('[data-terminal-summary=rail_to_road]').textContent(),/Terminal Mitte/);
 await page.locator('[name=intermodal_connection_id]').selectOption('1');assert.match(await page.locator('[data-intermodal-itinerary]').textContent(),/Süd → Terminal Mitte → Terminal Nord/);
 await page.screenshot({path:'/tmp/weconnect-intermodal-form-desktop.png',fullPage:true,animations:'disabled'});
 const pickup=page.locator('[data-intermodal-address=pickup]');await pickup.locator('[data-address-search]').fill('Straße 9');await pickup.locator('[data-address-search]').press('Enter');await pickup.locator('[data-address-results] button').click();assert.equal(await pickup.locator('[data-address-field=name]').inputValue(),'Übergabe <Test>');assert.equal(await pickup.locator('[data-address-field=country]').inputValue(),'DE');
 await page.locator('[name=intermodal_show_map_pdf]').uncheck();await page.setViewportSize({width:390,height:900});assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'Offer mobile without horizontal overflow');
 await page.screenshot({path:'/tmp/weconnect-intermodal-form-mobile.png',fullPage:true,animations:'disabled'});
 await page.getByRole('button',{name:'Baustein speichern'}).click();await page.waitForURL('**/save');assert.equal(result.data.show_map_pdf,false);assert.ok(result.pdf.includes('Terminal Mitte'));assert.ok(!result.pdf.includes('<svg'));assert.equal(result.data.stops.pickup.country,'DE');
 await page.setViewportSize({width:1440,height:1100});await page.goto('http://intermodal.test/fixture?mode=settings');await page.locator('[data-rail-preview] .leaflet-container').count();await page.waitForFunction(()=>window.drawnLines?.length>0);
 const list=page.locator('[data-connection-legs]');await list.locator('[data-leg-down]').first().click();assert.deepEqual(await list.locator('select').evaluateAll(els=>els.map(e=>e.value)),['2','1']);await list.locator('[data-leg-up]').last().click();assert.deepEqual(await list.locator('select').evaluateAll(els=>els.map(e=>e.value)),['1','2']);
 await page.locator('[data-leg-add]').click();assert.equal(await list.locator('select').count(),3);await list.locator('[data-leg-remove]').last().click();assert.equal(await list.locator('select').count(),2);
 await page.locator('[data-rail-proposal]').click();await page.waitForFunction(()=>document.querySelector('[data-rail-generated]').value!=='');assert.equal(await page.locator('[name=is_verified]').isChecked(),false,'Generated proposals require review');
 await page.locator('[data-rail-file]').setInputFiles({name:'rail.geojson',mimeType:'application/json',buffer:Buffer.from(JSON.stringify({type:'LineString',coordinates:[[14,48],[14.05,48.04],[14.1,48.1]]}))});await page.waitForFunction(()=>document.querySelector('[data-rail-generated]').value==='');
 assert.match(await page.locator('[data-rail-preview-status]').textContent(),/unvollständig/,'Uploaded missing geometry is called out');assert.equal(await page.locator('[name=is_verified]').isChecked(),false);
 await page.screenshot({path:'/tmp/weconnect-intermodal-settings-desktop.png',fullPage:true,animations:'disabled'});
 await page.setViewportSize({width:390,height:900});assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'Settings mobile without horizontal overflow');
 await page.screenshot({path:'/tmp/weconnect-intermodal-settings-mobile.png',fullPage:true,animations:'disabled'});
 await page.setViewportSize({width:1440,height:1000});await page.goto('http://intermodal.test/fixture?mode=rail');await page.waitForFunction(()=>window.drawnLines?.some(line=>line.coords.length>6000));
 assert.match(await page.locator('[data-rail-preview-status]').textContent(),/ohne große Geometrielücken/);
 await page.locator('[data-rail-preview]').screenshot({path:'/tmp/weconnect-intermodal-graz-wels-corrected.png',animations:'disabled'});
 assert.deepEqual(errors,[]);console.log('intermodal fixed browser tests passed');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});
