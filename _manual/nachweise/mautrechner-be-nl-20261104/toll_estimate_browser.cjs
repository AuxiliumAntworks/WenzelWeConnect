const {chromium}=require(process.env.PLAYWRIGHT_MODULE),assert=require('node:assert/strict'),fs=require('node:fs');
const S=process.env.S,out=S+'/ui';
(async()=>{
 const browser=await chromium.launch({channel:'chrome',headless:true});const page=await browser.newPage({viewport:{width:1440,height:1000}});const errors=[];page.on('pageerror',e=>errors.push(e.message));page.on('console',m=>{if(m.type()==='error')errors.push(m.text());});
 let response=null;await page.route('**/route-distance/calculate',r=>r.fulfill({json:response}));
 const base='http://127.0.0.1:8126/system/tools/route-distance';
 const positions=()=>page.locator('.w-route-address-grid,[data-toll-vehicle],.wc-page-header__back,[data-route-calculate]').evaluateAll(els=>els.map(e=>{const r=e.getBoundingClientRect();return {x:Math.round(r.x),y:Math.round(r.y),w:Math.round(r.width),h:Math.round(r.height)};}));
 const calc=async()=>{await page.locator('[data-route-calculate]').click();await page.waitForFunction(()=>!document.querySelector('[data-route-calculate]').disabled);};
 const fill=async(date)=>{await page.locator('[data-vehicle-field="travel_date"]').fill(date);await page.locator('[data-vehicle-field="combination_weight_t"]').fill('40');await page.locator('[data-vehicle-field="euro_class"]').selectOption('6');await page.locator('[data-vehicle-field="co2_class"]').selectOption('1');};
 const report=[];
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:1000});
  await page.goto(base+'?baseline=1');const beforeVehicle=await positions();
  await page.goto(base);const after=await positions();
  // Hinweistext im Fahrzeugbereich ist bewusst geändert; Höhe darf um eine Zeile abweichen, Positionen davor nicht.
  assert.deepEqual(after.slice(0,2),beforeVehicle.slice(0,2),'Kopf/Adressen unverändert '+width);
  assert.equal(await page.locator('.wc-page-header__back').count(),1,'genau ein Rücksprung im Kopf');
  for(const f of ['de-be-fr','brussels-city','reference']){
   response=JSON.parse(fs.readFileSync(S+'/resp_'+f+'.json','utf8'));await fill('2026-11-12');await calc();
   const box=page.locator('[data-toll-estimate]');assert.ok(await box.isVisible(),'Mautbereich sichtbar '+f);
   const text=await box.textContent();
   if(f==='de-be-fr'){assert.match(text,/Summe \(unvollständig\)/);assert.match(text,/Wallonien/);assert.match(text,/offen/);assert.match(text,/zzgl\. MwSt\./);assert.match(text,/39,14/);}
   if(f==='brussels-city'){assert.match(text,/Brüssel/);assert.match(text,/Autobahnen|Stadtstraßen/);}
   if(f==='reference'){assert.match(text,/31,43/);assert.match(text,/01\.07\.2026/);assert.match(text,/Kalkulationssumme/);assert.match(text,/Spanne/);}
   const overflow=await page.evaluate(()=>document.documentElement.scrollWidth-document.documentElement.clientWidth);
   const tableOverflow=await box.locator('.uk-overflow-auto').evaluate(e=>e.scrollWidth-e.clientWidth);
   report.push({width,f,pageOverflow:overflow,tableOverflow});assert.ok(overflow<=0,'keine horizontale Seitenverschiebung '+width+' '+f);
   await box.screenshot({path:out+'/estimate-'+f+'-'+width+'.png'});
  }
  response=JSON.parse(fs.readFileSync(S+'/resp_reference.json','utf8'));response.toll_estimate={status:'unavailable',rows:[],total_cents:null,message:'Für die Mautberechnung bitte das Fahrtdatum angeben.'};
  await calc();const t=await page.locator('[data-toll-estimate]').textContent();assert.match(t,/Fahrtdatum/);assert.ok(await page.locator('[data-toll-estimate] table').isHidden(),'leerer Zustand ohne Tabelle');
  await page.locator('[data-toll-estimate]').screenshot({path:out+'/estimate-unavailable-'+width+'.png'});
  await page.screenshot({path:out+'/page-'+width+'.png',fullPage:true});
 }
 console.log('ERRORS',JSON.stringify(errors));console.log(JSON.stringify(report));console.log('OK browser');await browser.close();
})().catch(e=>{console.error(e);process.exit(1);});
