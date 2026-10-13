const assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,channel:'chrome'});
 const out=process.env.BULKINESS_VISUAL_DIR;if(out)fs.mkdirSync(out,{recursive:true});
 try{
  const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',route=>{
   const url=new URL(route.request().url());
   if(url.pathname==='/preview'){
    const html=execFileSync('php',[path.join(__dirname,'support/offer_freight_bulkiness_page.php'),url.searchParams.get('state')||'filled'],{encoding:'utf8'});
    assert.ok(!/Warning:|Fatal error/.test(html));return route.fulfill({contentType:'text/html; charset=utf-8',body:html});
   }
   const file=path.join(__dirname,'../public',url.pathname);
   return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  const shot=async name=>out&&page.screenshot({path:path.join(out,name+'.png'),fullPage:true});
  for(const width of [1440,800,390,320]){
   await page.setViewportSize({width,height:1000});
   await page.goto('http://bulk.test/preview?state=before-filled');await shot(`before-${width}`);
   const beforeHeight=await page.locator('#freight-bulkiness').evaluate(e=>e.getBoundingClientRect().height);
   if(out)await page.locator('#freight-bulkiness').screenshot({path:path.join(out,`section-before-${width}.png`)});
   const original=await page.locator('#customerMatrixForm').evaluate(f=>[...new FormData(f)].filter(([name])=>!name.startsWith('bulkiness_')&&name!=='_csrf'));
   for(const state of ['empty','filled','error']){
    await page.goto('http://bulk.test/preview?state='+state);await page.locator('[data-bulkiness-add]').waitFor();
    const section=page.locator('#freight-bulkiness');
    assert.equal(await page.locator('header .wc-page-header__back').count(),1);
    const matrixBox=await page.locator('#customer-matrix').boundingBox();
    assert.ok((await section.boundingBox()).y>=matrixBox.y+matrixBox.height,'Sperrigkeit is not below the complete matrix section');
    assert.ok(await section.evaluate(e=>e.tagName==='SECTION'&&e.classList.contains('wc-section')&&e.previousElementSibling.id==='customer-matrix'&&!e.parentElement.closest('#customer-matrix')),'Sperrigkeit must be a separate sibling section');
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Page overflow');
    const fields=await page.locator('#customerMatrixForm').evaluate(f=>[...new FormData(f)].filter(([name])=>!name.startsWith('bulkiness_')&&name!=='_csrf'));
    if(state!=='error')assert.deepEqual(fields,original,'Existing matrix fields changed');
    if(state==='empty'){
     assert.equal(await section.locator('[data-bulkiness-row]').count(),0);
     await section.getByRole('button',{name:'Zeile hinzufügen'}).click();
     assert.equal(await section.locator('[data-bulkiness-row]').count(),1);
     assert.equal(await section.locator('input.uk-input').evaluate(e=>e.checkValidity()),false);
     await section.locator('input.uk-input').fill('9999999,999');await section.locator('select').selectOption('cbm');
    }else if(state==='error'){
     assert.match(await section.innerText(),/Aktuell gespeichert: 1.750 kg je ldm/);
     assert.equal(await page.locator('[name="offer_line_price[1]"]').inputValue(),'88,99');
     assert.equal(await page.locator('[name=matrix_basis_description]').inputValue(),'Lange wiederhergestellte Beschreibung');
     assert.equal(await section.locator('input.uk-input').first().inputValue(),'-1');
    }
    const row=section.locator('[data-bulkiness-row]').first(),a=await row.locator('input').boundingBox(),b=await row.locator('select').boundingBox();
    if(width>=800)assert.ok(Math.abs(a.y-b.y)<1&&Math.abs(a.height-b.height)<1,'Field edges differ');else assert.ok(b.y>a.y+a.height,'Mobile not stacked');
    const remove=row.getByRole('button',{name:'Zeile entfernen',exact:true}),r=await remove.boundingBox();
    assert.ok(r.width>=44&&r.height>=44,'Remove hit target too small');
    assert.ok(Math.abs(r.y-b.y)<1&&r.x>=b.x+b.width,'Remove must align beside unit');
    assert.ok(b.width>=140,'Unit too narrow');
    assert.equal(await remove.getAttribute('title'),'Zeile entfernen');
    await remove.focus();assert.equal(await remove.evaluate(e=>e===document.activeElement),true);
    if(state==='filled')assert.ok((await section.boundingBox()).height<=beforeHeight-80,'Section should save at least 80px');
    await shot(`${state}-${width}`);
    if(out)await section.screenshot({path:path.join(out,`section-${state}-${width}.png`)});
    if(state==='error'){
     await section.locator('[data-bulkiness-add]').click();
     const names=await section.locator('input.uk-input').evaluateAll(fields=>fields.map(f=>f.name));
     assert.equal(new Set(names).size,3,'Sparse rejected rows collide with newly added row');
    }
    if(state==='filled'){
     const asset=await page.locator('script[src*="offer-freight-bulkiness.js"]').getAttribute('src');assert.match(asset,/\?v=[a-f0-9]{64}$/);
     assert.equal(await section.locator('input.uk-input').nth(1).inputValue(),'333,5');
     await section.getByRole('button',{name:'Zeile entfernen',exact:true}).first().press('Enter');
     await section.locator('[data-bulkiness-add]').click();await section.locator('input.uk-input').last().fill('2000');await section.locator('select').last().selectOption('ldm');
     const values=await page.locator('#customerMatrixForm').evaluate(f=>[...new FormData(f)].filter(([name])=>name.startsWith('bulkiness_rows')));
     assert.deepEqual(values,[['bulkiness_rows[1][kg]','333,5'],['bulkiness_rows[1][unit]','cbm'],['bulkiness_rows[2][kg]','2000'],['bulkiness_rows[2][unit]','ldm']]);
     await section.locator('[data-bulkiness-remove]').first().click();await section.locator('[data-bulkiness-remove]').first().click();
     assert.equal(await section.locator('[data-bulkiness-row]').count(),0);
     assert.equal(await page.locator('[name=bulkiness_present]').inputValue(),'1');
    }
   }
  }
  assert.deepEqual(errors,[]);console.log('Bulkiness browser: full desktop/mobile forms, baseline preservation, empty/filled/errors, aligned fields, add/remove, form payload, draft restoration and asset hash passed');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
