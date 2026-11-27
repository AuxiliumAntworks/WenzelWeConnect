'use strict';
// Nutzerauftrag 10.11.2026: Abschnitt „Lagerverwaltung“ in „Interne Ansprechpartner“ und PDF-Schalter.
// Desktop/Mobil, leer/befüllt/lange Namen, Livesuche, Mehrfachauswahl, Entfernen, Speichern und Neuladen.
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
 const shots=process.env.WAREHOUSE_SCREENSHOTS;
 try{for(const width of [1400,390]){
  const page=await browser.newPage({viewport:{width,height:1100}});const errors=[];
  page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',route=>{
   const request=route.request(),url=new URL(request.url());
   if(url.pathname==='/offer'){
    const args=[path.join(__dirname,'support','offer_contact_warehouse_page.php'),url.search.slice(1)];
    if(request.method()==='POST'){
     const body=execFileSync('php',['-r','parse_str(stream_get_contents(STDIN),$_POST);$_SERVER["REQUEST_METHOD"]="POST";parse_str($argv[2]??"",$_GET);require $argv[1];',...args],{input:request.postData()||''});
     return route.fulfill({contentType:'text/html; charset=utf-8',body});
    }
    return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',['-r','parse_str($argv[2]??"",$_GET);require $argv[1];',...args])});
   }
   const file=path.join(__dirname,'../public',url.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  for(const variant of ['','empty=1','long=1']){
   await page.goto('http://warehouse.test/offer'+(variant?'?'+variant:''));
   const groups=page.locator('[data-offer-contact-group]');
   const titles=await groups.locator('h4').allTextContents();
   assert.deepEqual(titles,['Innendienst *','Kundenbetreuer','Disponenten','Lagerverwaltung'],'Section order '+variant);
   const warehouse=groups.filter({has:page.locator('#offer-role-warehouse')}),dispatcher=groups.filter({has:page.locator('#offer-role-dispatcher')});
   // Nutzerauftrag 26.11.2026: zweispaltig – Desktop Disponenten | Lagerverwaltung nebeneinander, mobil untereinander.
   assert.equal(await warehouse.evaluate(e=>e.classList.contains('wc-form-grid__full')),false,'Not full-width');
   const [wb,db]=[await warehouse.boundingBox(),await dispatcher.boundingBox()];
   if(width>=800)assert.ok(Math.abs(wb.y-db.y)<1&&Math.abs(wb.width-db.width)<1&&wb.x>db.x+db.width-1,'Beside Disponenten '+variant);
   else assert.ok(Math.abs(wb.x-db.x)<1&&Math.abs(wb.width-db.width)<1&&wb.y>db.y,'Below Disponenten on mobile '+variant);
   assert.equal(await warehouse.locator('[data-offer-contact-picker]').isVisible(),true,'Live search visible');
   assert.equal(await warehouse.locator('[name="wenzel_contacts[warehouse][]"][value="42"]').count(),0,'Inactive contact offered');
   assert.equal(await warehouse.locator('[data-offer-contact-empty]').isVisible(),variant==='empty=1','Empty state '+variant);
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'No horizontal scroll '+variant+' '+width);
   const pdf=page.locator('#offer-contact-pdf [name="offer_contact_pdf[warehouse]"]');
   assert.equal(await pdf.isChecked(),true,'PDF switch default on');
   assert.deepEqual(await page.locator('#offer-contact-pdf [name^="offer_contact_pdf["]').evaluateAll(es=>es.map(e=>e.closest('label').textContent.trim())),['Innendienst','Kundenbetreuer','Disponent','Bereichsleitung','Lagerverwaltung']);
   if(shots)await page.screenshot({path:path.join(shots,'lagerverwaltung-'+(variant.replace('=1','')||'befuellt')+'-'+width+'.png'),fullPage:true});
  }
  // Mehrfachauswahl über die gemeinsame Livesuche, Entfernen, Speichern und Neuladen.
  await page.goto('http://warehouse.test/offer');
  const warehouse=page.locator('[data-offer-contact-group]').filter({has:page.locator('#offer-role-warehouse')});
  const search=warehouse.locator('[data-offer-contact-search]');
  await search.fill('leo.lager');
  await warehouse.getByRole('option').first().waitFor();
  assert.equal(await warehouse.getByRole('option').count(),1,'Search filters on email');
  await search.press('ArrowDown');await search.press('Enter');
  assert.deepEqual(await warehouse.locator('[name="wenzel_contacts[warehouse][]"]:checked').evaluateAll(es=>es.map(e=>e.value)),['40','41'],'Multiple selection');
  await warehouse.getByRole('button',{name:'Lager, Lara entfernen',exact:true}).click();
  assert.deepEqual(await warehouse.locator('[name="wenzel_contacts[warehouse][]"]:checked').evaluateAll(es=>es.map(e=>e.value)),['41'],'Remove');
  const fields=await page.locator('#offer-form').evaluate(f=>[...new FormData(f)]);
  assert.ok(fields.some(([k,v])=>k==='wenzel_contacts[warehouse][]'&&v==='41')&&!fields.some(([k,v])=>k==='wenzel_contacts[warehouse][]'&&v==='40'),'Posted warehouse values');
  assert.ok(fields.some(([k,v])=>k==='wenzel_contacts[dispatcher][]'&&v==='3'),'Dispatcher unchanged');
  await Promise.all([page.waitForNavigation(),page.getByRole('button',{name:'Speichern'}).click()]);
  await page.getByText('Testzuordnung gespeichert und aus isolierter Datenbank geladen.').waitFor();
  assert.deepEqual(await page.locator('[name="wenzel_contacts[warehouse][]"]:checked').evaluateAll(es=>es.map(e=>e.value)),['41'],'Saved and reloaded');
  assert.deepEqual(await page.locator('[name="wenzel_contacts[dispatcher][]"]:checked').evaluateAll(es=>es.map(e=>e.value)),['3'],'Dispatcher reloaded');
  if(shots)await page.screenshot({path:path.join(shots,'lagerverwaltung-gespeichert-'+width+'.png'),fullPage:true});
  assert.deepEqual(errors,[],'Page errors');
  await page.close();
 }}finally{await browser.close();}
 console.log('PASS: Lagerverwaltung section order/width/alignment, empty/filled/long names, live search, multiple selection, remove, save/reload, PDF switch, desktop and mobile.');
})().catch(error=>{console.error(error);process.exit(1);});
