const assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path'),{spawn,execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
(async()=>{
 const root=path.resolve(__dirname,'..');assert(root.startsWith('/private/tmp/'),'Run in isolated copy');
 const db='wc_transport_browser_'+require('node:crypto').randomBytes(6).toString('hex');
 const artifacts=process.env.WC_TRANSPORT_ARTIFACTS || path.join(root,'tmp/transport-order-qa');fs.mkdirSync(artifacts,{recursive:true});
 const fixture=path.join(root,'tests/support/transport_order_fixture.php');
 const php=code=>execFileSync('php',['-r',`require ${JSON.stringify(fixture)}; ${code}`],{cwd:root,encoding:'utf8'});
 php(`$p=transportPdo();$p->exec('CREATE DATABASE ${db} CHARACTER SET utf8mb4');$p->exec('USE ${db}');transportSchema($p);$p->exec("UPDATE customer_request_access_tokens SET access_type='document_order' WHERE id=1");transportPdf(${JSON.stringify(path.join(artifacts,'synthetic.pdf'))});`);
 const server=spawn('php',['-d','upload_max_filesize=16M','-d','post_max_size=30M','-S','127.0.0.1:18762','tests/support/transport_order_http.php'],{cwd:root,env:{...process.env,WC_TRANSPORT_BROWSER_ROOT:root,WC_TRANSPORT_BROWSER_DB:db},stdio:['ignore','ignore','pipe']});let logs='',browser;server.stderr.on('data',d=>logs+=d);
 try {
  for(let i=0;i<50;i++){try{if((await fetch('http://127.0.0.1:18762')).ok)break;}catch{}await new Promise(r=>setTimeout(r,100));}
  browser=await chromium.launch({headless:true,...(process.env.WC_CHROMIUM_EXECUTABLE?{executablePath:process.env.WC_CHROMIUM_EXECUTABLE}:{})});const page=await browser.newPage({baseURL:'http://127.0.0.1:18762',viewport:{width:1440,height:1000}}),errors=[];page.on('pageerror',e=>errors.push(String(e)));
  await page.route('**/*',r=>r.request().url().startsWith('http://127.0.0.1:18762')?r.continue():r.abort());
  await page.goto('http://127.0.0.1:18762');await page.locator('.codex-editor').first().waitFor();
  assert.equal((await page.request.get('/fixture/disabled')).status(),404);
  assert.equal((await page.request.get('/transportauftrag?code=invalid')).status(),403);
  const start=await page.request.get('/transportauftrag?code=WZL-AAAA-BBBB-CCCC-DDDD',{maxRedirects:0});assert.equal(start.status(),303);assert(!start.headers().location.includes('code='));
  const actualForm=await page.request.get(start.headers().location);assert.equal(actualForm.status(),200);assert((await actualForm.text()).includes('Transportauftrag mit Dokumenten'));assert(!(await actualForm.text()).includes('transportBookingLink'),'Public booking choice must be absent');
  await page.screenshot({path:path.join(artifacts,'desktop-empty.png'),fullPage:true});
  await page.click('#submitTransportOrder');await page.waitForTimeout(100);assert.equal(await page.locator('input[type=file][aria-invalid=true]').count(),2);
  const pdf=path.join(artifacts,'synthetic.pdf');
  async function upload(index){const p=page.locator('#transportParts details').nth(index);await p.locator('input[type=file]').nth(0).setInputFiles(pdf);await p.locator('input[type=file]').nth(1).setInputFiles(pdf);await p.getByRole('button',{name:'Dokumente hochladen und auslesen'}).click();await p.getByRole('link',{name:'Hochgeladenes PDF öffnen'}).first().waitFor();return p;}
  const first=await upload(0);
  assert.equal(await first.locator('[data-field=pickup_city]').inputValue(),'Graz','Upload did not fill pickup address');
  assert.equal(await first.locator('[data-field=delivery_city]').inputValue(),'Hamburg','Upload did not fill delivery address');
  const storedHref=await first.getByRole('link',{name:'Hochgeladenes PDF öffnen'}).first().getAttribute('href');
  await first.locator('[data-field=pickup_company]').fill('Manuell korrigierter Lieferant');
  await first.locator('[data-field=delivery_city]').fill('');
  await first.getByRole('button',{name:'Dokumente hochladen und auslesen'}).click();
  await page.waitForFunction(()=>document.querySelector('[data-field=delivery_city]').value==='Hamburg');
  assert.equal(await first.locator('[data-field=pickup_company]').inputValue(),'Manuell korrigierter Lieferant');
  assert.equal(await first.getByRole('link',{name:'Hochgeladenes PDF öffnen'}).first().getAttribute('href'),storedHref,'Reread replaced original');
  assert.equal(await first.locator('input[type=file][aria-invalid]').count(),0,'Stored PDFs marked missing');
  // A partial replacement must still require the second file; its error must not overlap the saved filename.
  await first.locator('input[type=file]').nth(0).setInputFiles(pdf);
  await first.getByRole('button',{name:'Dokumente hochladen und auslesen'}).click();
  for(const width of [1440,390]) {
    await page.setViewportSize({width,height:1000});
    const delivery=first.locator('.transport-documents > .wc-field').nth(1);
    const error=await delivery.locator('.transport-error').boundingBox(),name=await delivery.locator('.transport-document-name').boundingBox();
    assert(error.y+error.height<=name.y+1,'File error overlaps stored filename');
    await delivery.scrollIntoViewIfNeeded();await page.screenshot({path:path.join(artifacts,'stored-pdf-error-'+width+'.png')});
  }
  await first.locator('input[type=file]').nth(0).setInputFiles([]);
  await first.getByRole('button',{name:'Dokumente hochladen und auslesen'}).click();
  await page.waitForFunction(()=>document.querySelector('#transportStatus').textContent.startsWith('Dokumente gespeichert'));
  assert.equal(await first.locator('input[type=file][aria-invalid]').count(),0);
  await page.setViewportSize({width:1440,height:1000});

  const documentUrl=await first.getByRole('link',{name:'Hochgeladenes PDF öffnen'}).first().getAttribute('href');
  const download=await page.request.get(documentUrl);assert.equal(download.status(),200);assert((download.headers()['content-disposition']||'').startsWith('attachment'));assert((await download.body()).subarray(0,5).equals(Buffer.from('%PDF-')));
  const foreign=await browser.newContext();assert.equal((await foreign.request.get('http://127.0.0.1:18762'+documentUrl)).status(),404);await foreign.close();
  const draft=await page.locator('#transportOrder').getAttribute('data-draft'),csrf=await page.locator('[name=_csrf]').inputValue();
  const badCsrf=await page.request.post('/transportauftrag/remove',{form:{draft,part:'bad'}});assert.equal(badCsrf.status(),419);
  const badPdf=await page.request.post('/transportauftrag/upload',{multipart:{draft,_csrf:csrf,order:{name:'fake.pdf',mimeType:'application/pdf',buffer:Buffer.from('not pdf')},delivery:{name:'real.pdf',mimeType:'application/pdf',buffer:fs.readFileSync(pdf)}}});assert.equal(badPdf.status(),422);
  const oldHref=documentUrl;
  await first.locator('input[type=file]').nth(0).setInputFiles(pdf);await first.locator('input[type=file]').nth(1).setInputFiles(pdf);await first.getByRole('button',{name:'Dokumente hochladen und auslesen'}).click();
  await page.waitForFunction(old=>document.querySelector('#transportParts a').getAttribute('href')!==old,oldHref);assert.equal((await page.request.get(oldHref)).status(),404);
  await page.click('#addTransportPart');const removable=await upload(1),removedHref=await removable.getByRole('link',{name:'Hochgeladenes PDF öffnen'}).first().getAttribute('href');page.once('dialog',d=>d.accept());await removable.getByRole('button',{name:'Teilauftrag entfernen'}).click();await page.waitForFunction(()=>document.querySelectorAll('#transportParts details').length===1);assert.equal((await page.request.get(removedHref)).status(),404);

  // Fill known values to cover manual fallback and corrections, independent of local PDF fonts.
  async function fill(p,i){for(const [k,v] of Object.entries({reference:'TEIL-'+i,pickup_company:'Lieferant mit einem besonders langen Unternehmensnamen GmbH',pickup_street:'Langer Testweg 123 / Halle 4',pickup_zip:'8010',pickup_city:'Graz',delivery_company:'Empfänger GmbH',delivery_street:'Testweg 2',delivery_zip:'20095',delivery_city:'Hamburg'}))await p.locator('[data-field="'+k+'"]').fill(v);
    for(const [key,label] of [['pickup_country','Österreich'],['delivery_country','Deutschland']]) {const combo=p.locator('[data-field='+key+']').locator('..');await combo.getByRole('combobox').fill(label);await combo.getByRole('option',{name:label,exact:true}).click();}await p.locator('input[type=checkbox]').check();}
  await fill(first,1);
  const labelPositions=await first.locator('[data-field=pickup_company],[data-field=delivery_company]').evaluateAll(es=>es.map(e=>e.getBoundingClientRect().top));assert(Math.abs(labelPositions[0]-labelPositions[1])<2,'Unaligned address fields');
  await page.click('#addTransportPart');await upload(1);await fill(page.locator('#transportParts details').nth(1),2);
  await page.click('#addTransportPart');await upload(2);await fill(page.locator('#transportParts details').nth(2),3);
  await page.screenshot({path:path.join(artifacts,'desktop-filled.png'),fullPage:true});
  await page.setViewportSize({width:390,height:844});await page.screenshot({path:path.join(artifacts,'mobile-filled.png'),fullPage:true});
  assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Mobile overflow');
  await first.locator('[data-field=delivery_city]').fill('');await first.locator('summary').click();await page.click('#submitTransportOrder');await page.waitForTimeout(100);
  assert(await first.evaluate(el=>el.open),'Invalid collapsed section not opened');assert(await first.locator('[data-field=delivery_city]').evaluate(el=>el===document.activeElement),'First invalid field not focused');
  await page.screenshot({path:path.join(artifacts,'mobile-error.png'),fullPage:true});
  await first.locator('[data-field=delivery_city]').scrollIntoViewIfNeeded();await page.screenshot({path:path.join(artifacts,'mobile-error-detail.png')});
  await first.locator('[data-field=delivery_city]').fill('Hamburg');await first.locator('input[type=checkbox]').check();
  // Shared variable chooser is present and responsive, including dynamic part editors.
  assert.equal(await page.locator('[data-editor-variable-button]').count(),4);
  await first.locator('.ce-paragraph').first().fill('Zusatzhinweis für {order.reference}');
  await page.click('#submitTransportOrder');await page.getByRole('heading',{name:'Transportauftrag erhalten'}).waitFor();
  await page.screenshot({path:path.join(artifacts,'mobile-success.png'),fullPage:true});
  const counts=php(`$p=transportPdo();$p->exec('USE ${db}');echo json_encode([$p->query('SELECT COUNT(*) FROM public_transport_orders')->fetchColumn(),$p->query('SELECT COUNT(*) FROM public_transport_order_parts')->fetchColumn(),$p->query('SELECT COUNT(*) FROM lead_documents')->fetchColumn()]);`);assert.deepEqual(JSON.parse(counts).map(Number),[1,3,6]);assert.deepEqual(errors,[]);
  const savedNotes=php(`$p=transportPdo();$p->exec('USE ${db}');echo $p->query('SELECT notes_json FROM public_transport_order_parts ORDER BY position_no LIMIT 1')->fetchColumn();`);assert(savedNotes.includes('Zusatzhinweis'));
  assert.equal((await page.request.get(documentUrl)).status(),404);
  await page.goto('/fixture/detail');assert.equal(await page.locator('details').count(),3);assert.equal(await page.getByRole('link').count(),6);assert((await page.locator('body').innerText()).includes('Zusatzhinweis für TEIL-1'));assert(!(await page.locator('body').innerText()).includes('{order.reference}'));
  assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Detail mobile overflow');await page.screenshot({path:path.join(artifacts,'detail-mobile.png'),fullPage:true});
  await page.setViewportSize({width:1440,height:1000});await page.screenshot({path:path.join(artifacts,'detail-desktop.png'),fullPage:true});
  console.log('Browser: desktop/mobile, three PDF pairs, editors/countries, CSRF and session isolation, replacement/removal, alignment, field errors, submit/reload and grouped detail passed.');
 }catch(e){console.error(logs.slice(-4000));throw e;}finally{await browser?.close();server.kill();php(`$p=transportPdo();$p->exec('USE ${db}');foreach($p->query('SELECT storage_path FROM lead_documents')->fetchAll(PDO::FETCH_COLUMN) as $s){$f=App\\Services\\LeadDocumentStorageService::root().'/'.$s;@unlink($f);@rmdir(dirname($f));}$p->exec('DROP DATABASE ${db}');`);}
})().catch(e=>{console.error(e);process.exit(1);});
